<?php

namespace Tests\Feature;

use App\Actions\Messages\EmailPatient;
use App\Enums\ConnectionStatus;
use App\Enums\MailboxSignIn;
use App\Enums\MessageStatus;
use App\Models\Organization;
use App\Models\OrganizationEmailAccount;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Services\Mail\MailboxProviders;
use App\Services\Mail\MicrosoftMailApi;
use App\Support\Messaging\PatientNotice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** A clinic on Microsoft 365 signs in with Microsoft, the only way Microsoft lets its mail be sent now: through Graph, from its own mailbox. */
class ClinicMicrosoftMailTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'https://login.microsoftonline.com/common/oauth2/v2.0/token';

    private const ME = 'https://graph.microsoft.com/v1.0/me*';

    private const SEND = 'https://graph.microsoft.com/v1.0/me/sendMail';

    private Organization $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Notification::fake();
        config(['services.microsoft.client_id' => 'vistora-app-id', 'services.microsoft.client_secret' => 'client-secret']);
        $this->travelTo(CarbonImmutable::parse('2027-03-01 16:00', 'UTC'));
        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        $this->signInToClinic($this->clinic);
        $this->app->instance(MailboxProviders::class, new class extends MailboxProviders
        {
            protected function mailServers(string $domain): array
            {
                return ['calmmind-com.mail.protection.outlook.com'];
            }
        });
    }

    /** Off to Microsoft and back: the state Vistora sent, and what Microsoft answers. */
    private function signIn(array $query): TestResponse
    {
        $this->post('/settings/email/address', ['address' => 'hello@calmmind.com', 'sender_name' => 'Calm Mind']);
        $location = $this->post('/settings/email/microsoft', [], ['X-Inertia' => 'true'])->assertStatus(409)->headers->get('X-Inertia-Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $asked);

        return $this->get('/settings/email/microsoft/callback?'.http_build_query(['state' => $asked['state'], ...$query]));
    }

    private function onWithMicrosoft(array $overrides = []): OrganizationEmailAccount
    {
        return OrganizationEmailAccount::create([
            'organization_id' => $this->clinic->id, 'sign_in' => 'microsoft', 'provider' => 'microsoft', 'address' => 'hello@calmmind.com', 'sender_name' => 'Calm Mind',
            'secret' => 'M.refresh-1', 'access_token' => 'eyJ.kept', 'access_token_expires_at' => now()->addHour(), 'status' => ConnectionStatus::On, 'baa_confirmed_at' => now(),
            ...$overrides,
        ]);
    }

    private function emailTheClient(): PatientMessage
    {
        $client = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jordan']);
        $client->emails()->create(['organization_id' => $this->clinic->id, 'email' => 'jordan@example.com', 'is_primary' => true, 'can_receive_email' => true]);

        return app(EmailPatient::class)->handle($client, new PatientNotice(clinic: 'Calm Mind', subject: 'Hello', body: 'Hello.'));
    }

    public function test_microsoft_365_is_found_and_signing_in_connects_the_mailbox_graph_names(): void
    {
        Http::fake([
            self::TOKEN => Http::response(['access_token' => 'eyJ.first', 'refresh_token' => 'M.refresh-1', 'expires_in' => 3600, 'scope' => 'https://graph.microsoft.com/Mail.Send https://graph.microsoft.com/User.Read openid']),
            self::ME => Http::response(['mail' => 'Hello@CalmMind.com', 'userPrincipalName' => 'dana@calmmind.onmicrosoft.com']),
        ]);
        $this->post('/settings/email/address', ['address' => 'hello@calmmind.com', 'sender_name' => 'Calm Mind']);
        $this->get('/settings/email')->assertInertia(fn (Assert $page) => $page->where('provider.name', 'Microsoft 365')->where('provider.sign_in', 'microsoft')->where('provider.sign_in_ready', true)->where('provider.smtp', null));

        $location = $this->post('/settings/email/microsoft', [], ['X-Inertia' => 'true'])->headers->get('X-Inertia-Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $asked);
        $this->assertStringStartsWith('https://login.microsoftonline.com/common/oauth2/v2.0/authorize?', $location);
        $this->assertStringContainsString(MicrosoftMailApi::SEND_SCOPE, $asked['scope']);
        $this->assertStringContainsString('offline_access', $asked['scope']);

        $this->get('/settings/email/microsoft/callback?'.http_build_query(['state' => $asked['state'], 'code' => 'M.code']))->assertSessionHas('success');

        $mailbox = OrganizationEmailAccount::sole();
        $this->assertSame([MailboxSignIn::Microsoft, 'hello@calmmind.com', 'M.refresh-1'], [$mailbox->sign_in, $mailbox->address, $mailbox->secret]);   // the mailbox's own address, not its sign-in name
    }

    public function test_an_organization_that_keeps_approval_to_its_admin_gets_the_link_for_them(): void
    {
        Http::fake();

        $this->signIn(['error' => 'access_denied', 'error_description' => 'AADSTS65001: The user or administrator has not consented to use the application.'])
            ->assertSessionMissing('warning');   // said once, on the page, with the link

        $this->get('/settings/email')->assertInertia(fn (Assert $page) => $page->where('step', 'connect')
            ->where('adminConsentUrl', fn (string $url) => str_starts_with($url, 'https://login.microsoftonline.com/common/adminconsent?') && str_contains($url, 'client_id=vistora-app-id')));
        $this->assertSame(0, OrganizationEmailAccount::count());
    }

    public function test_emails_go_through_graph_as_the_whole_message_and_the_new_refresh_token_is_kept(): void
    {
        $this->onWithMicrosoft(['access_token_expires_at' => now()->subMinute()]);
        Http::fake([
            self::TOKEN => Http::response(['access_token' => 'eyJ.new', 'refresh_token' => 'M.refresh-2', 'expires_in' => 3600]),
            self::SEND => Http::response(null, 202),
        ]);

        $email = $this->emailTheClient();

        $this->assertSame(MessageStatus::Sent, $email->status);
        Http::assertSent(fn (Request $request) => $request->url() === self::SEND && $request->hasHeader('Authorization', 'Bearer eyJ.new') && $request->hasHeader('Content-Type', 'text/plain')
            && str_contains(base64_decode($request->body()), 'From: Calm Mind <hello@calmmind.com>'));
        Http::assertSent(fn (Request $request) => $request->url() === self::TOKEN && $request['grant_type'] === 'refresh_token' && str_contains($request['scope'], 'Mail.Send'));
        $this->assertSame('M.refresh-2', OrganizationEmailAccount::sole()->secret);   // Microsoft hands out a new one each time
        Mail::assertNothingSent();
    }

    public function test_a_mailbox_that_may_not_send_pauses_with_why(): void
    {
        $this->onWithMicrosoft();
        Http::fake([self::SEND => Http::response(['error' => ['code' => 'ErrorAccessDenied', 'message' => 'Access is denied. Check credentials and try again.']], 403)]);

        $email = $this->emailTheClient();

        $this->assertSame(MessageStatus::Failed, $email->fresh()->status);
        $this->assertSame(ConnectionStatus::Paused, OrganizationEmailAccount::sole()->status);
        $this->assertStringContainsString('Access is denied', OrganizationEmailAccount::sole()->paused_reason);
    }

    public function test_graph_throttling_is_for_later(): void
    {
        $this->onWithMicrosoft();
        Http::fake([self::SEND => Http::response(['error' => ['code' => 'ApplicationThrottled', 'message' => 'Too many requests.']], 429)]);

        $email = $this->emailTheClient();

        $this->assertSame([MessageStatus::Queued, 1], [$email->fresh()->status, $email->fresh()->send_tries]);
        $this->assertSame(ConnectionStatus::On, OrganizationEmailAccount::sole()->status);
    }

    public function test_a_wrong_recipient_fails_alone(): void
    {
        $this->onWithMicrosoft();
        Http::fake([self::SEND => Http::response(['error' => ['code' => 'ErrorInvalidRecipients', 'message' => 'At least one recipient is not valid.']], 400)]);

        $this->assertSame(MessageStatus::Failed, $this->emailTheClient()->fresh()->status);
        $this->assertSame(ConnectionStatus::On, OrganizationEmailAccount::sole()->status);
    }
}
