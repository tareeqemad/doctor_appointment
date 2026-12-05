<?php

namespace Tests\Feature;

use App\Actions\Agent\AlertClinician;
use App\Actions\Messages\TextPatient;
use App\Enums\ConnectionStatus;
use App\Enums\MessageStatus;
use App\Enums\NumberRegistration;
use App\Enums\TaskType;
use App\Models\Organization;
use App\Models\OrganizationMessagingAccount;
use App\Models\OrganizationPhoneNumber;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Models\Task;
use App\Notifications\ConnectionNeedsAttention;
use App\Notifications\CrisisAlert;
use App\Services\Sms\TwilioWebhooks;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Each clinic texts from its own Twilio account: set up in Settings → Texting, paused when Twilio stops, and nothing else changes for clients. */
class ClinicTextingTest extends TestCase
{
    use RefreshDatabase;

    /** Made-up ids in Twilio's shape (split so they never read as real ones). */
    private const SID = 'AC'.'0123456789abcdef'.'0123456789abcdef';

    private const TOKEN = '0123456789abcdef0123456789abcdef';

    private const NUMBER_SID = 'PN'.'0123456789abcdef'.'0123456789abcdef';

    private const SERVICE_SID = 'MG'.'0123456789abcdef'.'0123456789abcdef';

    private const API = 'https://api.twilio.com/2010-04-01/Accounts/'.self::SID;

    private const MESSAGING = 'https://messaging.twilio.com/v1';

    private Organization $clinic;

    private Patient $client;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.sms.driver' => 'clinic', 'app.url' => 'https://app.vistora.test']);
        $this->travelTo(CarbonImmutable::parse('2027-03-01 18:00', 'UTC'));
        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        $this->signInToClinic($this->clinic);
        $this->client = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jordan']);
        $this->client->phones()->sole()->update(['number' => '+18015550142', 'can_receive_sms' => true]);
    }

    /** Twilio answering as a healthy account would, unless told otherwise. */
    private function twilio(array $overrides = []): void
    {
        Http::fake(array_replace([
            self::API.'/Balance.json' => Http::response(['balance' => '42.18', 'currency' => 'USD']),
            self::API.'/IncomingPhoneNumbers.json*' => Http::response(['incoming_phone_numbers' => [
                ['sid' => self::NUMBER_SID, 'phone_number' => '+18015550100', 'capabilities' => ['sms' => true, 'voice' => true]],
            ]]),
            self::API.'/IncomingPhoneNumbers/*' => Http::response(['sid' => self::NUMBER_SID]),
            self::API.'/Messages.json' => Http::response(['sid' => 'SM'.str_repeat('a', 32)], 201),
            self::API.'.json' => Http::response(['friendly_name' => 'Calm Mind LLC', 'status' => 'active']),
            self::MESSAGING.'/Services?*' => Http::response(['services' => [['sid' => self::SERVICE_SID, 'friendly_name' => 'Calm Mind texts', 'use_inbound_webhook_on_number' => true]]]),
            self::MESSAGING.'/Services/'.self::SERVICE_SID.'/PhoneNumbers*' => Http::response(['phone_numbers' => [['sid' => self::NUMBER_SID, 'phone_number' => '+18015550100']]]),
            self::MESSAGING.'/Services/'.self::SERVICE_SID.'/Compliance/Usa2p' => Http::response(['compliance' => [['campaign_status' => 'VERIFIED']]]),
        ], $overrides));
    }

    private function connected(ConnectionStatus $status = ConnectionStatus::On): OrganizationMessagingAccount
    {
        $number = OrganizationPhoneNumber::create(['organization_id' => $this->clinic->id, 'number' => '+18015550100', 'provider_sid' => self::NUMBER_SID]);

        return OrganizationMessagingAccount::create(['organization_id' => $this->clinic->id, 'account_sid' => self::SID, 'auth_token' => self::TOKEN, 'organization_phone_number_id' => $number->id, 'status' => $status, 'paused_reason' => $status === ConnectionStatus::Paused ? 'Balance' : null, 'baa_confirmed_at' => now()]);
    }

    public function test_until_texting_is_on_no_one_is_texted_and_what_must_reach_them_becomes_a_call(): void
    {
        $this->assertNull($this->client->reachablePhone());

        $this->assertNull(app(TextPatient::class)->handle($this->client, 'Calm Mind: we need to cancel.', mustReach: true));
        $this->assertTrue(Task::where('task_type', TaskType::Callback)->where('patient_id', $this->client->id)->exists());
        $this->get('/settings/texting')->assertInertia(fn (Assert $page) => $page->where('step', 'connect')->where('account', null));
    }

    public function test_a_clinic_connects_chooses_its_number_and_turns_texting_on_after_a_test_reaches_a_phone(): void
    {
        $this->twilio([self::API.'.json' => Http::sequence()->push(['code' => 20003, 'message' => 'Authenticate'], 401)->push(['friendly_name' => 'Calm Mind LLC', 'status' => 'active'])->push(['friendly_name' => 'Calm Mind LLC', 'status' => 'active'])]);

        $this->post('/settings/texting/connect', ['account_sid' => self::SID, 'auth_token' => self::TOKEN])->assertSessionHasErrors(['auth_token' => "Twilio didn't accept these. Check both in Twilio Console → Account info."]);
        $this->post('/settings/texting/connect', ['account_sid' => self::SID, 'auth_token' => self::TOKEN])->assertSessionHas('success', 'Connected to Calm Mind LLC.');
        $this->assertSame(self::TOKEN, OrganizationMessagingAccount::sole()->auth_token);

        $this->get('/settings/texting')->assertInertia(fn (Assert $page) => $page->where('step', 'number')->where('account.sid', 'AC…cdef')->missing('account.auth_token')
            ->where('numbers.numbers.0.label', '(801) 555-0100'));
        $this->post('/settings/texting/number', ['number_sid' => self::NUMBER_SID])->assertSessionHas('success');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/IncomingPhoneNumbers/'.self::NUMBER_SID.'.json') && $request['SmsUrl'] === 'https://app.vistora.test/api/sms/twilio/inbound');

        $this->post('/settings/texting/test', ['phone' => '(801) 555-0199'])->assertSessionHas('success');
        $sent = Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/Messages.json'))->sole()[0];
        $this->assertSame(['+18015550100', '+18015550199'], [$sent['From'], $sent['To']]);
        preg_match('/(\d{6})/', $sent['Body'], $code);

        $this->post('/settings/texting/on', ['code' => $code[1]])->assertSessionHasErrors('has_baa');
        $this->post('/settings/texting/on', ['code' => '000000', 'has_baa' => true])->assertSessionHasErrors('code');
        $this->post('/settings/texting/on', ['code' => $code[1], 'has_baa' => true])->assertSessionHas('success');
        $this->assertSame(ConnectionStatus::On, OrganizationMessagingAccount::sole()->status);
        $this->assertNotNull($this->client->reachablePhone());
    }

    public function test_texts_go_from_the_clinics_number_and_a_refused_account_pauses_texting_until_twilio_sends_again(): void
    {
        $this->connected();
        $this->twilio([
            self::API.'/Messages.json' => Http::sequence()->push(['sid' => 'SM'.str_repeat('a', 32)], 201)->push(['code' => 20003, 'message' => 'Authenticate'], 401),
            self::API.'.json' => Http::sequence()->push(['code' => 20003, 'message' => 'Authenticate'], 401)->whenEmpty(Http::response(['friendly_name' => 'Calm Mind LLC', 'status' => 'active'])),
        ]);
        Notification::fake();

        $message = app(TextPatient::class)->handle($this->client, 'Calm Mind: a reminder.');
        $this->assertSame([MessageStatus::Sent, 'SM'.str_repeat('a', 32)], [$message->status, $message->external_message_id]);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/Messages.json') && $request['From'] === '+18015550100' && $request['StatusCallback'] === 'https://app.vistora.test/api/sms/twilio/status');

        $this->assertSame(MessageStatus::Failed, app(TextPatient::class)->handle($this->client, 'Calm Mind: another.')->status);
        $this->assertSame([ConnectionStatus::Paused, "Twilio didn't accept the Account SID and Auth Token."], [OrganizationMessagingAccount::sole()->status, OrganizationMessagingAccount::sole()->paused_reason]);
        $this->assertNull($this->client->reachablePhone());   // email or a call meanwhile
        Notification::assertSentTo(auth()->user(), ConnectionNeedsAttention::class, fn (ConnectionNeedsAttention $mail) => $mail->headline === 'texting is paused');

        $this->post('/settings/texting/check')->assertSessionHas('success');
        $this->assertSame(ConnectionStatus::On, OrganizationMessagingAccount::sole()->status);
        $this->assertSame(4218, OrganizationMessagingAccount::sole()->balance_cents);
        $this->assertSame(NumberRegistration::Registered, OrganizationPhoneNumber::sole()->registration);
    }

    public function test_the_admins_hear_once_when_the_balance_runs_low(): void
    {
        $this->connected()->update(['balance_cents' => 4218]);
        $this->twilio([self::API.'/Balance.json' => Http::response(['balance' => '7.50', 'currency' => 'USD'])]);
        Notification::fake();

        $this->artisan('texting:check')->assertSuccessful();
        $this->artisan('texting:check')->assertSuccessful();   // still low: not told again

        Notification::assertSentToTimes(auth()->user(), ConnectionNeedsAttention::class, 1);
        $this->assertSame(ConnectionStatus::On, OrganizationMessagingAccount::sole()->status);
    }

    public function test_a_number_not_registered_for_business_texting_says_so(): void
    {
        $this->connected();
        $this->twilio([self::MESSAGING.'/Services?*' => Http::response(['services' => []])]);

        $this->post('/settings/texting/check');

        $this->get('/settings/texting')->assertInertia(fn (Assert $page) => $page->where('account.registration.label', 'Not registered')
            ->where('account.registration_advice', fn ($advice) => str_contains($advice, 'A2P 10DLC')));
    }

    public function test_a_crisis_reaches_the_admins_by_email_when_it_cant_be_texted(): void
    {
        $this->setOrganizationSettings($this->clinic, ['urgent_alert_phone' => '+18015550111']);
        Notification::fake();
        Http::fake();

        $this->assertTrue(app(AlertClinician::class)->handle($this->clinic, null, '+18015550142', 'America/Denver'));   // texting isn't on

        Notification::assertSentTo(auth()->user(), CrisisAlert::class, fn (CrisisAlert $mail) => in_array('Call back: (801) 555-0142.', $mail->lines, true) && str_contains($mail->whyNotTexted, "texting isn't on"));
        Http::assertNothingSent();
    }

    public function test_a_check_pauses_texting_when_the_balance_ran_out(): void
    {
        $this->connected();
        $this->twilio([self::API.'/Balance.json' => Http::response(['balance' => '0.00', 'currency' => 'USD'])]);

        $this->post('/settings/texting/check')->assertSessionHas('warning', 'The Twilio balance ran out: add funds in Twilio.');
        $this->assertSame(ConnectionStatus::Paused, OrganizationMessagingAccount::sole()->status);
    }

    public function test_twilio_posts_are_signed_with_the_clinics_own_token(): void
    {
        $this->connected();
        $message = PatientMessage::create(['organization_id' => $this->clinic->id, 'patient_id' => $this->client->id, 'direction' => 'outbound', 'channel' => 'sms', 'author_type' => 'system', 'body' => 'Hi', 'status' => MessageStatus::Sent, 'external_message_id' => 'SM1', 'must_reach' => true]);
        $post = function (string $kind, array $fields, string $token = self::TOKEN) {
            return $this->withHeaders(['X-Twilio-Signature' => TwilioWebhooks::sign($token, TwilioWebhooks::url($kind), $fields)])->post("/api/sms/twilio/{$kind}", $fields);
        };

        $report = ['MessageSid' => 'SM1', 'MessageStatus' => 'undelivered', 'ErrorCode' => '30034'];
        $post('status', $report, str_repeat('f', 32))->assertForbidden();
        $post('status', $report)->assertNoContent();
        $this->assertSame(MessageStatus::Failed, $message->fresh()->status);
        $this->assertStringContainsString("isn't registered for business texting", Task::where('task_type', TaskType::Callback)->sole()->title);   // a person calls, knowing why

        $post('inbound', ['MessageSid' => 'SM2', 'From' => '+18015550142', 'To' => '+18015550100', 'Body' => 'Can I move my appointment?'])->assertNoContent();
        $this->assertTrue(PatientMessage::where('external_message_id', 'SM2')->exists());
    }

    public function test_a_number_whose_messaging_service_keeps_its_texts_is_refused_with_the_setting_to_change(): void
    {
        OrganizationMessagingAccount::create(['organization_id' => $this->clinic->id, 'account_sid' => self::SID, 'auth_token' => self::TOKEN]);
        $this->twilio([self::MESSAGING.'/Services?*' => Http::response(['services' => [['sid' => self::SERVICE_SID, 'friendly_name' => 'Calm Mind texts', 'use_inbound_webhook_on_number' => false]]])]);

        $this->post('/settings/texting/number', ['number_sid' => self::NUMBER_SID])
            ->assertSessionHasErrors(['number_sid' => 'This number is in the Messaging Service "Calm Mind texts", which keeps incoming texts to itself. In Twilio → Messaging → Services → Calm Mind texts → Integration, choose "Defer to sender\'s webhook", then choose the number here again.']);
        $this->assertNull(OrganizationMessagingAccount::sole()->organization_phone_number_id);
    }

    public function test_twilio_answers_stop_itself_and_a_number_it_stopped_is_stopped_here_too(): void
    {
        $account = $this->connected();
        $this->twilio([self::API.'/Messages.json' => Http::response(['code' => 21610, 'message' => 'Attempt to send to unsubscribed recipient'], 400)]);
        $stop = ['MessageSid' => 'SM9', 'From' => '+18015550142', 'To' => '+18015550100', 'Body' => 'STOP'];

        $this->withHeaders(['X-Twilio-Signature' => TwilioWebhooks::sign(self::TOKEN, TwilioWebhooks::url('inbound'), $stop)])->post('/api/sms/twilio/inbound', $stop)->assertNoContent();
        $this->assertFalse($this->client->phones()->sole()->can_receive_sms);
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/Messages.json'));   // Twilio sent the confirmation

        $this->client->phones()->sole()->update(['can_receive_sms' => true]);   // a STOP Twilio heard and we didn't
        $this->assertSame(MessageStatus::Failed, app(TextPatient::class)->handle($this->client, 'Calm Mind: a reminder.')->status);
        $this->assertFalse($this->client->phones()->sole()->fresh()->can_receive_sms);   // never tried again
        $this->assertSame(ConnectionStatus::On, $account->fresh()->status);   // one person's choice, not the account
    }

    public function test_a_number_another_clinic_uses_cant_be_chosen(): void
    {
        $other = Organization::factory()->create();
        OrganizationPhoneNumber::create(['organization_id' => $other->id, 'number' => '+18015550100']);
        OrganizationMessagingAccount::create(['organization_id' => $this->clinic->id, 'account_sid' => self::SID, 'auth_token' => self::TOKEN]);
        $this->twilio();

        $this->post('/settings/texting/number', ['number_sid' => self::NUMBER_SID])->assertSessionHasErrors(['number_sid' => 'Another clinic on Vistora uses this number.']);
    }
}
