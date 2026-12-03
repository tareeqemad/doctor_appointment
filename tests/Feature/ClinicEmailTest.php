<?php

namespace Tests\Feature;

use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\BlockType;
use App\Enums\ConnectionStatus;
use App\Enums\MessageStatus;
use App\Enums\SmtpSecurity;
use App\Enums\TaskType;
use App\Mail\PatientEmail;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationEmailAccount;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use App\Models\Task;
use App\Notifications\ConnectionNeedsAttention;
use App\Services\Mail\MailboxError;
use App\Services\Mail\MailboxProviders;
use App\Services\Mail\MailboxTransports;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Tests\TestCase;

/** Clients' emails go from the clinic's own mailbox once it's connected, tested and on; until then from Vistora. */
class ClinicEmailTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private Location $location;

    private Provider $provider;

    private Patient $client;

    /** The clinic's mail server, as these tests have it answer. */
    private object $server;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();   // what goes from Vistora
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2027-03-01 16:00', 'UTC'));   // 9 AM in Utah: within the clinic's hours
        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        $this->signInToClinic($this->clinic);
        $this->location = Location::factory()->for($this->clinic)->create(['timezone' => 'America/Denver']);
        $this->provider = Provider::factory()->for($this->clinic)->create();
        $this->provider->locations()->attach($this->location->id, ['organization_id' => $this->clinic->id]);
        $type = AppointmentType::factory()->for($this->clinic)->create(['code' => 'THERAPY', 'default_duration_minutes' => 50]);
        $type->providers()->attach($this->provider->id, ['organization_id' => $this->clinic->id]);
        $week = ScheduleTemplate::factory()->create(['organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id, 'starts_on' => '2027-02-28']);
        foreach (range(1, 5) as $day) {
            $week->blocks()->create(['organization_id' => $this->clinic->id, 'day_of_week' => $day, 'start_time' => '09:00', 'end_time' => '17:00', 'block_type' => BlockType::Open]);
        }
        (new InstallDefaultConstants)->handle($this->clinic);
        $this->client = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jordan']);
        $this->client->phones()->update(['can_receive_sms' => false]);
        $this->post("/patients/{$this->client->ulid}/email-consent", ['email' => 'jordan@example.com', 'agreed' => true])->assertSessionHas('success');

        $this->server = new class extends MailboxTransports
        {
            public ArrayTransport $outbox;

            /** @var list<array<string, mixed>> */
            public array $signIns = [];

            /** @var list<TransportExceptionInterface> what the next sign-ins get, in turn */
            public array $refusals = [];

            /** What every send and sign-in gets meanwhile; null: they go. */
            public ?TransportExceptionInterface $refusing = null;

            public function __construct()
            {
                $this->outbox = new ArrayTransport;
            }

            public function smtp(string $host, int $port, SmtpSecurity $security, string $username, string $password): TransportInterface
            {
                $this->signIns[] = compact('host', 'port', 'security', 'username', 'password');

                return $this->refusing === null ? $this->outbox : new class($this->refusing) extends AbstractTransport
                {
                    public function __construct(private TransportExceptionInterface $refusal)
                    {
                        parent::__construct();
                    }

                    protected function doSend(SentMessage $message): void
                    {
                        throw $this->refusal;
                    }

                    public function __toString(): string
                    {
                        return 'refusing://';
                    }
                };
            }

            public function check(TransportInterface $transport): void
            {
                $refusal = array_shift($this->refusals) ?? $this->refusing;
                if ($refusal !== null) {
                    throw MailboxError::from($refusal);
                }
            }
        };
        $this->app->instance(MailboxTransports::class, $this->server);
        $this->app->instance(MailboxProviders::class, new class extends MailboxProviders
        {
            protected function mailServers(string $domain): array
            {
                return $domain === 'calmmind.com' ? ['aspmx.l.google.com'] : [];
            }
        });
    }

    private function mailbox(ConnectionStatus $status = ConnectionStatus::On, array $overrides = []): OrganizationEmailAccount
    {
        return OrganizationEmailAccount::create([
            'organization_id' => $this->clinic->id, 'sign_in' => 'password', 'provider' => 'google', 'address' => 'hello@calmmind.com', 'sender_name' => 'Calm Mind',
            'smtp_host' => 'smtp.gmail.com', 'smtp_port' => 465, 'smtp_security' => 'ssl', 'username' => 'hello@calmmind.com', 'secret' => 'app-password',
            'status' => $status, 'paused_reason' => $status === ConnectionStatus::Paused ? 'The mail server didn’t accept the password.' : null,
            ...$overrides,
        ]);
    }

    private function book(): Appointment
    {
        $this->post('/appointments', [
            'patient' => $this->client->ulid, 'type' => 'THERAPY', 'provider' => $this->provider->ulid, 'location' => $this->location->ulid,
            'starts_at' => CarbonImmutable::parse('2027-03-03 10:00', 'America/Denver')->toIso8601String(), 'visit_mode' => 'in_person',
        ])->assertSessionHasNoErrors();

        return Appointment::latest('id')->first();
    }

    private static function wrongPassword(): TransportException
    {
        return new TransportException('Failed to authenticate on SMTP server with username "hello@calmmind.com" using the following authenticators: "LOGIN", "PLAIN".', 535);
    }

    public function test_the_address_finds_its_provider_and_connecting_takes_the_password_once_the_server_does(): void
    {
        $this->get('/settings/email')->assertInertia(fn (Assert $page) => $page->where('step', 'address')->where('draft.sender_name', 'Calm Mind'));

        $this->post('/settings/email/address', ['address' => ' Hello@CalmMind.com ', 'sender_name' => 'Calm Mind'])->assertSessionHasNoErrors();
        $this->get('/settings/email')->assertInertia(fn (Assert $page) => $page->where('step', 'connect')
            ->where('provider.name', 'Google Workspace')->where('provider.free', false)->where('provider.smtp.host', 'smtp.gmail.com')->where('provider.smtp.port', 465));

        $this->post('/settings/email/connect', ['password' => 'abcd efgh ijkl mnop', 'smtp_host' => 'smtp.gmail.com', 'smtp_port' => 465, 'smtp_security' => 'ssl', 'username' => 'hello@calmmind.com'])->assertSessionHasNoErrors();

        $mailbox = OrganizationEmailAccount::sole();
        $this->assertSame(['hello@calmmind.com', 'google', ConnectionStatus::Off, 'abcdefghijklmnop'], [$mailbox->address, $mailbox->provider, $mailbox->status, $mailbox->secret]);
        $this->assertNotSame('abcdefghijklmnop', $mailbox->getRawOriginal('secret'));   // encrypted
        $page = $this->get('/settings/email');
        $page->assertInertia(fn (Assert $page) => $page->where('step', 'turn_on')->where('account.from', 'Calm Mind <hello@calmmind.com>'));
        $this->assertStringNotContainsString('abcdefghijklmnop', $page->getContent());
    }

    public function test_a_password_the_server_refuses_is_said_on_the_password_and_nothing_is_kept(): void
    {
        $this->post('/settings/email/address', ['address' => 'hello@calmmind.com', 'sender_name' => 'Calm Mind']);
        $this->server->refusals = [self::wrongPassword()];

        $this->post('/settings/email/connect', ['password' => 'nope', 'smtp_host' => 'smtp.gmail.com', 'smtp_port' => 465, 'smtp_security' => 'ssl', 'username' => 'hello@calmmind.com'])
            ->assertSessionHasErrors(['password' => 'The mail server didn’t accept the password. If 2-step sign-in is on for this mailbox, use an app password.']);
        $this->assertSame(0, OrganizationEmailAccount::count());
    }

    public function test_a_server_out_of_reach_on_465_is_tried_with_starttls_on_587(): void
    {
        $this->post('/settings/email/address', ['address' => 'office@quietpractice.com', 'sender_name' => 'Quiet Practice']);
        $this->get('/settings/email')->assertInertia(fn (Assert $page) => $page->where('provider.key', null)->where('provider.smtp.host', 'mail.quietpractice.com'));
        $this->server->refusals = [new TransportException('Connection could not be established with host "ssl://mail.quietpractice.com:465": stream_socket_client(): Unable to connect')];

        $this->post('/settings/email/connect', ['password' => 'secret', 'smtp_host' => 'mail.quietpractice.com', 'smtp_port' => 465, 'smtp_security' => 'ssl', 'username' => 'office@quietpractice.com'])->assertSessionHasNoErrors();

        $this->assertSame([587, SmtpSecurity::Tls], [OrganizationEmailAccount::sole()->smtp_port, OrganizationEmailAccount::sole()->smtp_security]);
    }

    public function test_email_goes_on_after_a_test_and_the_baa_then_clients_emails_go_from_the_mailbox_with_nothing_of_vistoras(): void
    {
        $this->mailbox(ConnectionStatus::Off);

        $this->post('/settings/email/test', ['to' => 'hello@calmmind.com'])->assertSessionHasNoErrors();
        $test = $this->server->outbox->messages()->sole()->getOriginalMessage();
        $this->assertSame(['Calm Mind', 'hello@calmmind.com'], [$test->getFrom()[0]->getName(), $test->getFrom()[0]->getAddress()]);
        preg_match('/\d{6}/', $test->getSubject(), $code);

        $this->post('/settings/email/on', ['code' => $code[0]])->assertSessionHasErrors('has_baa');
        $this->post('/settings/email/on', ['code' => $code[0], 'has_baa' => true])->assertSessionHasNoErrors();
        $this->assertSame(ConnectionStatus::On, OrganizationEmailAccount::sole()->status);
        $this->assertNotNull(OrganizationEmailAccount::sole()->baa_confirmed_at);

        $this->book();

        Mail::assertNothingSent();   // nothing from Vistora
        $email = $this->server->outbox->messages()->last()->getOriginalMessage();
        $this->assertSame(['Calm Mind', 'hello@calmmind.com', 'jordan@example.com'], [$email->getFrom()[0]->getName(), $email->getFrom()[0]->getAddress(), $email->getTo()[0]->getAddress()]);
        $this->assertStringContainsString('Calm Mind: Your first appointment', $email->getSubject());
        $this->assertStringNotContainsString(config('app.name'), $email->getHtmlBody().$email->getTextBody());
        $this->assertCount(1, $email->getAttachments());   // the calendar entry
        $this->assertSame(MessageStatus::Sent, PatientMessage::sole()->status);
    }

    public function test_a_free_account_is_told_it_has_no_baa_and_goes_on_without_one(): void
    {
        $this->post('/settings/email/address', ['address' => 'calmmind.therapy@gmail.com', 'sender_name' => 'Calm Mind']);
        $this->get('/settings/email')->assertInertia(fn (Assert $page) => $page->where('provider.name', 'Gmail')->where('provider.free', true)->where('provider.baa', 'none'));
        $this->post('/settings/email/connect', ['password' => 'app-password', 'smtp_host' => 'smtp.gmail.com', 'smtp_port' => 465, 'smtp_security' => 'ssl', 'username' => 'calmmind.therapy@gmail.com']);

        $this->post('/settings/email/test', ['to' => 'calmmind.therapy@gmail.com']);
        preg_match('/\d{6}/', $this->server->outbox->messages()->sole()->getOriginalMessage()->getSubject(), $code);
        $this->post('/settings/email/on', ['code' => $code[0]])->assertSessionHasNoErrors();

        $this->assertSame([ConnectionStatus::On, null], [OrganizationEmailAccount::sole()->status, OrganizationEmailAccount::sole()->baa_confirmed_at]);
    }

    public function test_until_the_mailbox_is_on_clients_emails_go_from_vistora(): void
    {
        $this->mailbox(ConnectionStatus::Off);

        $this->book();

        Mail::assertSent(PatientEmail::class, fn (PatientEmail $mail) => $mail->hasTo('jordan@example.com'));
        $this->assertCount(0, $this->server->outbox->messages());
    }

    public function test_a_refused_password_pauses_email_tells_the_admins_and_what_must_reach_the_client_becomes_a_call(): void
    {
        $this->mailbox();
        $visit = $this->book();
        $this->server->refusing = self::wrongPassword();   // the clinic changed the mailbox's password

        $this->patch("/appointments/{$visit->ulid}/status", ['status' => 'cancelled', 'cancelled_by' => 'clinic', 'cancellation_reason' => constant_codes('cancellation_reasons')[0]])->assertSessionHasNoErrors();

        $mailbox = OrganizationEmailAccount::sole();
        $this->assertSame(ConnectionStatus::Paused, $mailbox->status);
        Notification::assertSentTo(auth()->user(), ConnectionNeedsAttention::class, fn (ConnectionNeedsAttention $mail) => $mail->route === 'settings.email');
        $this->assertSame(MessageStatus::Failed, PatientMessage::latest('id')->first()->status);
        $this->assertTrue(Task::where('task_type', TaskType::Callback)->where('patient_id', $this->client->id)->exists());
        Mail::assertNothingSent();   // never from Vistora under another name

        // every page says so to the admins, until a password that works puts it back on
        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('connectionsPaused.0.what', 'Email is paused.'));
        $this->server->refusing = null;
        $this->post('/settings/email/connect', ['password' => 'new-password', 'smtp_host' => 'smtp.gmail.com', 'smtp_port' => 465, 'smtp_security' => 'ssl', 'username' => 'hello@calmmind.com'])->assertSessionHasNoErrors();
        $this->assertSame(ConnectionStatus::On, $mailbox->fresh()->status);
    }

    public function test_a_busy_server_gets_the_email_again_a_few_times_before_it_fails(): void
    {
        $this->mailbox();
        $this->server->refusing = new UnexpectedResponseException('Expected response code "250" but got code "451", with message "451 4.3.0 Try again later".', 451);

        $this->book();
        $email = PatientMessage::sole();
        $this->assertSame([MessageStatus::Queued, 1], [$email->status, $email->send_tries]);
        $this->assertTrue($email->send_after->equalTo(now()->addMinutes(5)));

        foreach ([6, 16] as $minutes) {
            $this->travel($minutes)->minutes();
            $this->artisan('messages:send-queued')->assertSuccessful();
        }

        $this->assertSame([MessageStatus::Failed, 2], [$email->fresh()->status, $email->fresh()->send_tries]);
        $this->assertSame(ConnectionStatus::On, OrganizationEmailAccount::sole()->status);   // busy isn't broken
    }

    public function test_the_daily_check_puts_a_paused_mailbox_back_on_once_it_signs_in(): void
    {
        $this->mailbox(ConnectionStatus::Paused);

        $this->artisan('email:check')->assertSuccessful();

        $this->assertSame([ConnectionStatus::On, null], [OrganizationEmailAccount::sole()->status, OrganizationEmailAccount::sole()->paused_reason]);
    }

    public function test_one_email_its_server_rejects_fails_alone(): void
    {
        $this->mailbox();
        $this->server->refusing = new UnexpectedResponseException('Expected response code "250/251/252" but got code "550", with message "550 5.1.1 The email account that you tried to reach does not exist".', 550);

        $this->book();

        $this->assertSame(MessageStatus::Failed, PatientMessage::sole()->status);
        $this->assertSame(ConnectionStatus::On, OrganizationEmailAccount::sole()->status);
    }
}
