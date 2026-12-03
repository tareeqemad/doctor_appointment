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
use App\Notifications\ConnectionNeedsAttention;
use App\Services\Mail\GmailApi;
use App\Services\Mail\MailboxProviders;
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

/** A clinic on Google Workspace signs in with Google: its emails go from its Gmail, which Vistora never reads. */
class ClinicGmailTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'https://oauth2.googleapis.com/token';

    private const SEND = 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send';

    private Organization $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Notification::fake();
        config(['services.google.client_id' => 'vistora-client.apps.googleusercontent.com', 'services.google.client_secret' => 'client-secret']);
        $this->travelTo(CarbonImmutable::parse('2027-03-01 16:00', 'UTC'));
        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        $this->signInToClinic($this->clinic);
        $this->app->instance(MailboxProviders::class, new class extends MailboxProviders
        {
            protected function mailServers(string $domain): array
            {
                return ['aspmx.l.google.com'];
            }
        });
    }

    /** Google's answer to a sign-in, as its token endpoint gives it. */
    private function googleSignsIn(string $email = 'hello@calmmind.com', string $scope = 'openid https://www.googleapis.com/auth/userinfo.email '.GmailApi::SEND_SCOPE): array
    {
        $claims = rtrim(strtr(base64_encode(json_encode(['aud' => 'vistora-client.apps.googleusercontent.com', 'email' => $email, 'email_verified' => true])), '+/', '-_'), '=');

        return ['access_token' => 'ya29.first', 'expires_in' => 3599, 'refresh_token' => '1//refresh', 'scope' => $scope, 'id_token' => "header.{$claims}.signature"];
    }

    /** Through Google and back: the state Vistora sent, the code Google gives. */
    private function signIn(array $google): TestResponse
    {
        Http::fake([self::TOKEN => Http::response($google), self::SEND => Http::response(['id' => 'gmail-1'])]);
        $this->post('/settings/email/address', ['address' => 'hello@calmmind.com', 'sender_name' => 'Calm Mind']);
        $location = $this->post('/settings/email/google', [], ['X-Inertia' => 'true'])->assertStatus(409)->headers->get('X-Inertia-Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $asked);

        return $this->get('/settings/email/google/callback?'.http_build_query(['state' => $asked['state'], 'code' => '4/abc']));
    }

    private function onWithGoogle(): OrganizationEmailAccount
    {
        return OrganizationEmailAccount::create([
            'organization_id' => $this->clinic->id, 'sign_in' => 'google', 'provider' => 'google', 'address' => 'hello@calmmind.com', 'sender_name' => 'Calm Mind',
            'secret' => '1//refresh', 'access_token' => 'ya29.kept', 'access_token_expires_at' => now()->addHour(), 'status' => ConnectionStatus::On, 'baa_confirmed_at' => now(),
        ]);
    }

    private function emailTheClient(): PatientMessage
    {
        $client = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jordan']);
        $client->emails()->create(['organization_id' => $this->clinic->id, 'email' => 'jordan@example.com', 'is_primary' => true, 'can_receive_email' => true]);

        return app(EmailPatient::class)->handle($client, new PatientNotice(clinic: 'Calm Mind', subject: 'Hello', body: 'Hello.'));
    }

    public function test_google_asks_only_to_send_and_the_mailbox_it_signs_in_to_is_connected(): void
    {
        Http::fake([self::TOKEN => Http::response($this->googleSignsIn())]);
        $this->post('/settings/email/address', ['address' => 'hello@calmmind.com', 'sender_name' => 'Calm Mind']);
        $this->get('/settings/email')->assertInertia(fn (Assert $page) => $page->where('provider.sign_in_ready', true));

        $location = $this->post('/settings/email/google', [], ['X-Inertia' => 'true'])->headers->get('X-Inertia-Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $asked);
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        $this->assertSame(['openid email '.GmailApi::SEND_SCOPE, 'offline', 'hello@calmmind.com', 'S256'], [$asked['scope'], $asked['access_type'], $asked['login_hint'], $asked['code_challenge_method']]);

        $this->get('/settings/email/google/callback?'.http_build_query(['state' => $asked['state'], 'code' => '4/abc']))->assertRedirect('/settings/email')->assertSessionHas('success');

        $mailbox = OrganizationEmailAccount::sole();
        $this->assertSame([MailboxSignIn::Google, 'hello@calmmind.com', '1//refresh', ConnectionStatus::Off], [$mailbox->sign_in, $mailbox->address, $mailbox->secret, $mailbox->status]);
        Http::assertSent(fn (Request $request) => $request->url() === self::TOKEN && $request['grant_type'] === 'authorization_code' && GmailApi::challenge($request['code_verifier']) === $asked['code_challenge']);
        $this->get('/settings/email')->assertInertia(fn (Assert $page) => $page->where('step', 'turn_on')->where('account.signed_in_with', 'Google'));
    }

    public function test_a_sign_in_that_left_out_sending_or_did_not_start_here_connects_nothing(): void
    {
        $this->signIn($this->googleSignsIn(scope: 'openid email'))->assertSessionHas('warning', 'Google didn’t allow Vistora to send email. Sign in again and allow sending email on your behalf.');
        $this->assertSame(0, OrganizationEmailAccount::count());

        $this->post('/settings/email/google', [], ['X-Inertia' => 'true']);
        $this->get('/settings/email/google/callback?state=forged&code=4/abc')->assertSessionHas('warning', 'That sign-in didn’t start here. Sign in with Google again.');
        $this->assertSame(0, OrganizationEmailAccount::count());
        Http::assertSentCount(1);   // the first code only: a forged answer is never taken to Google
    }

    public function test_signing_in_as_another_account_connects_that_one_and_says_so(): void
    {
        $this->signIn($this->googleSignsIn('dana@calmmind.com'))->assertSessionHas('warning', fn (string $said) => str_contains($said, 'emails go from that address'));

        $this->assertSame('dana@calmmind.com', OrganizationEmailAccount::sole()->address);
    }

    public function test_emails_go_through_gmail_as_the_clinic_with_the_token_kept_fresh(): void
    {
        $this->onWithGoogle()->update(['access_token_expires_at' => now()->subMinute()]);   // the hour is up
        Http::fake([self::TOKEN => Http::response(['access_token' => 'ya29.new', 'expires_in' => 3599]), self::SEND => Http::response(['id' => '18c0ffee'])]);

        $email = $this->emailTheClient();

        $this->assertSame([MessageStatus::Sent, '18c0ffee'], [$email->status, $email->external_message_id]);
        Http::assertSent(function (Request $request) {
            if ($request->url() !== self::SEND) {
                return false;
            }
            $mime = base64_decode(strtr($request['raw'], '-_', '+/'));

            return $request->hasHeader('Authorization', 'Bearer ya29.new') && str_contains($mime, 'From: Calm Mind <hello@calmmind.com>') && str_contains($mime, 'To: jordan@example.com');
        });
        $this->assertSame('ya29.new', OrganizationEmailAccount::sole()->access_token);
        Mail::assertNothingSent();
    }

    public function test_a_sign_in_google_took_back_pauses_email_and_tells_the_admins(): void
    {
        $this->onWithGoogle()->update(['access_token_expires_at' => now()->subMinute()]);
        Http::fake([self::TOKEN => Http::response(['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.'], 400)]);

        $email = $this->emailTheClient();

        $this->assertSame(MessageStatus::Failed, $email->fresh()->status);
        $this->assertSame(ConnectionStatus::Paused, OrganizationEmailAccount::sole()->status);
        $this->assertStringContainsString('Sign in with Google again', OrganizationEmailAccount::sole()->paused_reason);
        Notification::assertSentTo(auth()->user(), ConnectionNeedsAttention::class);
    }

    public function test_gmails_sending_limit_is_for_later_not_a_broken_mailbox(): void
    {
        $this->onWithGoogle();
        Http::fake([self::SEND => Http::response(['error' => ['code' => 403, 'message' => 'User-rate limit exceeded.', 'errors' => [['reason' => 'userRateLimitExceeded']]]], 403)]);

        $email = $this->emailTheClient();

        $this->assertSame([MessageStatus::Queued, 1], [$email->fresh()->status, $email->fresh()->send_tries]);
        $this->assertSame(ConnectionStatus::On, OrganizationEmailAccount::sole()->status);
    }

    public function test_disconnecting_takes_back_the_sign_in_at_google(): void
    {
        $this->onWithGoogle();
        Http::fake();

        $this->delete('/settings/email')->assertSessionHas('success');

        $this->assertSame(0, OrganizationEmailAccount::count());
        Http::assertSent(fn (Request $request) => $request->url() === 'https://oauth2.googleapis.com/revoke' && $request['token'] === '1//refresh');
    }
}
