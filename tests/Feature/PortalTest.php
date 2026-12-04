<?php

namespace Tests\Feature;

use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\AuditAction;
use App\Enums\ConsentSource;
use App\Enums\GrantStatus;
use App\Enums\PatientFormStatus;
use App\Enums\TaskType;
use App\Mail\PortalEmail;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\FormTemplate;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAccessGrant;
use App\Models\PatientAccount;
use App\Models\PatientConsent;
use App\Models\PatientForm;
use App\Models\Task;
use App\Models\User;
use App\Support\Tenancy\RowLevelSecurity;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The client portal: a clinic adds a client with only a name and an email and invites them; the client sets
 * up an account, fills in their details (straight to the chart) and forms, sees their sessions, and signs in
 * with a password or an emailed code. Only their own chart, at the clinics that invited them.
 */
class PortalTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Calm-Waters-2027';

    private Organization $clinic;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-03-01 14:00', 'UTC'));
        Mail::fake();
        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        (new InstallDefaultConstants)->handle($this->clinic);
        $this->staff = $this->signInToClinic($this->clinic);
    }

    /** The clinic's quick add: a name and an email, invited. */
    private function addAndInvite(string $first = 'Maya', string $email = 'maya@example.com'): Patient
    {
        $this->post('/patients', ['first_name' => $first, 'last_name' => 'Lopez', 'email' => $email, 'invite' => true, 'phones' => [], 'main' => null])
            ->assertSessionHasNoErrors();

        return Patient::where('first_name', $first)->latest('id')->firstOrFail();
    }

    /** The link in the last invitation to this address. */
    private function invitationTo(string $email): string
    {
        $mail = Mail::sent(PortalEmail::class, fn (PortalEmail $mail) => $mail->hasTo($email) && $mail->actionUrl !== null)->last();
        $this->assertNotNull($mail, "No invitation to {$email}.");

        return parse_url($mail->actionUrl, PHP_URL_PATH);
    }

    /** As a visitor with nobody signed in to the clinic (a client on their own phone). */
    private function asVisitor(): void
    {
        Auth::guard('web')->logout();
        Auth::forgetGuards();
    }

    /**
     * Back to a staff member in the same browser. A portal request leaves the portal guard the default for the
     * rest of a test (auth:portal), so the clinic's guard is named.
     */
    private function asStaff(User $staff): void
    {
        Auth::shouldUse('web');
        $this->actingAs($staff, 'web');
    }

    /** Invited, then set up: signed in to the portal. */
    private function clientWithAccount(string $first = 'Maya', string $email = 'maya@example.com'): Patient
    {
        $client = $this->addAndInvite($first, $email);
        $this->asVisitor();
        $this->post($this->invitationTo($email), ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'agreed' => true])
            ->assertSessionHasNoErrors()->assertRedirect(route('portal.home'));

        return $client;
    }

    /** @return array<string, mixed> what a client types on Your details */
    private function details(array $overrides = []): array
    {
        return [
            'first_name' => 'Maya', 'middle_name' => '', 'last_name' => 'Lopez', 'preferred_name' => 'May', 'pronouns' => 'she/her',
            'date_of_birth' => '1994-06-02', 'sex_at_birth' => 'female', 'gender_identity' => '', 'preferred_language' => 'en',
            'phones' => [['number' => '(212) 555-0199', 'type' => 'mobile', 'texts' => true]], 'main' => 0,
            'address' => ['line1' => '12 River St', 'line2' => '', 'city' => 'Albany', 'state' => 'NY', 'postal_code' => '12207'],
            'emergency' => ['name' => 'Ana Lopez', 'relationship' => 'parent', 'phone' => '(212) 555-0142'],
            'emails' => true,
            ...$overrides,
        ];
    }

    /** A one-question form sent to this client (no signature). */
    private function formFor(Patient $patient): PatientForm
    {
        $template = FormTemplate::firstOrCreate(['organization_id' => $patient->organization_id, 'name' => 'Client intake']);
        $version = $template->versions()->firstOrCreate(['organization_id' => $patient->organization_id, 'version' => 1], ['needs_signature' => false, 'fields' => [
            ['key' => 'whynow01', 'type' => 'long', 'label' => 'What brings you here?', 'required' => true],
        ]]);

        return PatientForm::create([
            'organization_id' => $patient->organization_id, 'patient_id' => $patient->id, 'form_template_id' => $template->id,
            'form_template_version_id' => $version->id, 'status' => PatientFormStatus::Sent,
        ]);
    }

    public function test_a_client_added_with_a_name_and_an_email_is_invited_and_sets_up_their_account(): void
    {
        // without the invitation, a new chart still needs who they are
        $this->post('/patients', ['first_name' => 'Sam', 'last_name' => 'Ng', 'email' => 'sam@example.com', 'phones' => []])
            ->assertSessionHasErrors(['date_of_birth', 'sex_at_birth', 'phones']);
        $this->post('/patients', ['first_name' => 'Sam', 'last_name' => 'Ng', 'invite' => true, 'phones' => []])->assertSessionHasErrors('email');

        $maya = $this->addAndInvite();
        $this->assertNull($maya->date_of_birth);
        $grant = PatientAccessGrant::sole();
        $this->assertSame(GrantStatus::Invited, $grant->status);
        Mail::assertSent(PortalEmail::class, fn (PortalEmail $mail) => $mail->hasTo('maya@example.com') && $mail->hasSubject('Calm Mind: You\'re invited to our client portal'));
        $link = $this->invitationTo('maya@example.com');
        $this->assertStringNotContainsString('maya', strtolower($link));   // nothing about the client in the address

        // the chart says what's missing, and that the invitation went
        $this->get("/patients/{$maya->ulid}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('patient.born', null)
            ->where('portal.status.value', 'invited')
            ->where('portal.needs_details', true));

        $this->asVisitor();
        $this->get($link)->assertInertia(fn (Assert $page) => $page->component('portal/Invitation')->where('step', 'new')->where('email', 'maya@example.com')->where('clinic', 'Calm Mind'));
        $this->post($link, ['password' => 'short', 'password_confirmation' => 'short', 'agreed' => false])->assertSessionHasErrors(['password', 'agreed']);
        $this->post($link, ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'agreed' => true])->assertRedirect(route('portal.home'));

        $account = PatientAccount::sole();
        $this->assertAuthenticatedAs($account, 'portal');
        $this->assertSame('maya@example.com', $account->email);
        $this->assertSame(GrantStatus::Active, $grant->fresh()->status);
        $this->assertSame($account->id, $grant->fresh()->patient_account_id);
        $this->assertTrue(PatientConsent::where('patient_id', $maya->id)->where('source', ConsentSource::Portal)->exists(), 'They agreed to the terms.');
        $this->assertTrue(AuditLog::where('action', AuditAction::Login)->where('patient_account_id', $account->id)->whereNull('user_id')->exists());

        // the link works once
        Auth::guard('portal')->logout();
        $this->get($link)->assertNotFound();
    }

    public function test_the_client_fills_in_their_details_and_the_clinic_gets_one_intake_task(): void
    {
        $maya = $this->clientWithAccount();

        $this->get('/portal')->assertInertia(fn (Assert $page) => $page->component('portal/Home')->where('needs_details', true)->where('first_name', 'Maya'));
        $this->get('/portal/details')->assertInertia(fn (Assert $page) => $page->component('portal/Details')->where('is_first_time', true)->missing('providers')->missing('values.guardians'));

        $this->put('/portal/details', $this->details(['address' => ['line1' => '', 'city' => '', 'state' => '', 'postal_code' => '1'], 'phones' => []]))
            ->assertSessionHasErrors(['address.line1', 'address.city', 'address.state', 'address.postal_code', 'phones']);
        $this->put('/portal/details', $this->details())->assertSessionHasNoErrors()->assertRedirect(route('portal.home'));

        $maya->refresh();
        $this->assertSame('1994-06-02', $maya->date_of_birth->toDateString());
        $this->assertSame('May', $maya->preferred_name);
        $this->assertSame('+12125550199', $maya->phones->sole()->number);
        $this->assertTrue($maya->phones->sole()->can_receive_sms);
        $this->assertTrue($maya->emails->sole()->can_receive_email);
        $this->assertSame(3, PatientConsent::where('patient_id', $maya->id)->where('source', ConsentSource::Portal)->count(), 'Terms, texts and emails, each from the portal.');

        $task = Task::where('task_type', TaskType::PortalIntake)->sole();
        $this->assertSame($maya->id, $task->patient_id);

        // a change later: the same open task, not a second one
        $this->put('/portal/details', $this->details(['preferred_name' => 'Mae']))->assertSessionHasNoErrors();
        $this->assertSame(1, Task::where('task_type', TaskType::PortalIntake)->count());
        $this->get('/portal')->assertInertia(fn (Assert $page) => $page->where('needs_details', false));
    }

    public function test_a_client_signs_in_with_their_password_or_an_emailed_code(): void
    {
        $this->clientWithAccount();
        $account = PatientAccount::sole();
        $this->post('/portal/logout')->assertRedirect(route('portal.login'));
        $this->assertGuest('portal');
        $this->get('/portal')->assertRedirect(route('portal.login'));

        $this->post('/portal/login', ['email' => 'maya@example.com', 'password' => 'wrong-password'])->assertSessionHasErrors('email');
        $this->assertTrue(AuditLog::where('action', AuditAction::LoginFailed)->where('patient_account_id', $account->id)->exists());
        $this->post('/portal/login', ['email' => 'MAYA@example.com', 'password' => self::PASSWORD])->assertRedirect(route('portal.home'));
        $this->assertAuthenticatedAs($account, 'portal');
        $this->post('/portal/logout');

        // an address with no account gets the same answer, and no email
        $this->post('/portal/code', ['email' => 'nobody@example.com'])->assertRedirect(route('portal.code'));
        Mail::assertNotSent(PortalEmail::class, fn (PortalEmail $mail) => $mail->hasTo('nobody@example.com'));

        $this->post('/portal/code', ['email' => 'maya@example.com'])->assertRedirect(route('portal.code'));
        $code = Mail::sent(PortalEmail::class, fn (PortalEmail $mail) => $mail->code !== null)->last()->code;
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $wrong = $code === '000000' ? '111111' : '000000';
        $this->post('/portal/code/check', ['code' => $wrong])->assertSessionHasErrors('code');
        $this->post('/portal/code/check', ['code' => $code])->assertRedirect(route('portal.home'));
        $this->assertAuthenticatedAs($account, 'portal');

        // a code works once
        $this->post('/portal/logout');
        $this->post('/portal/code', ['email' => 'maya@example.com']);
        $this->post('/portal/code/check', ['code' => $code === Mail::sent(PortalEmail::class, fn (PortalEmail $mail) => $mail->code !== null)->last()->code ? $wrong : $code])
            ->assertSessionHasErrors('code');
    }

    public function test_a_code_stops_working_after_five_wrong_tries(): void
    {
        $this->clientWithAccount();
        $this->post('/portal/logout');
        $this->post('/portal/code', ['email' => 'maya@example.com']);
        $code = Mail::sent(PortalEmail::class, fn (PortalEmail $mail) => $mail->code !== null)->last()->code;
        $wrong = $code === '000000' ? '111111' : '000000';

        foreach (range(1, 5) as $try) {
            $this->post('/portal/code/check', ['code' => $wrong])->assertSessionHasErrors('code');
        }
        $this->post('/portal/code/check', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest('portal');
    }

    public function test_the_client_sees_their_own_sessions_and_fills_in_a_form_from_the_portal(): void
    {
        $maya = $this->clientWithAccount();
        $other = Patient::factory()->for($this->clinic)->active()->create();
        Appointment::factory()->create(['organization_id' => $this->clinic->id, 'patient_id' => $maya->id]);
        Appointment::factory()->create(['organization_id' => $this->clinic->id, 'patient_id' => $other->id]);

        $form = $this->formFor($maya);
        $theirs = $this->formFor($other);

        $this->get('/portal')->assertInertia(fn (Assert $page) => $page->has('sessions', 1)->has('to_do', 1)->where('to_do.0.ulid', $form->ulid));
        $this->get("/portal/forms/{$theirs->ulid}")->assertNotFound();
        $this->post("/portal/forms/{$theirs->ulid}/submit", ['answers' => ['whynow01' => 'x']])->assertNotFound();

        $this->get("/portal/forms/{$form->ulid}")->assertInertia(fn (Assert $page) => $page->component('forms/Fill')->where('urls.submit', route('portal.forms.submit', $form->ulid)));
        $this->post("/portal/forms/{$form->ulid}/submit", ['answers' => ['whynow01' => 'Stress at work']])->assertRedirect(route('portal.home'));
        $this->assertSame(PatientFormStatus::Completed, $form->fresh()->status);
        $this->get('/portal')->assertInertia(fn (Assert $page) => $page->has('to_do', 0)->has('done', 1));
    }

    public function test_turning_off_access_locks_the_client_out_and_inviting_again_lets_them_back(): void
    {
        $maya = $this->clientWithAccount();
        $this->get('/portal')->assertOk();

        $this->asStaff($this->staff);
        $this->post("/patients/{$maya->ulid}/portal")->assertSessionHasErrors('portal');   // they already use it
        $this->delete("/patients/{$maya->ulid}/portal")->assertSessionHas('success');
        $this->assertSame(GrantStatus::Revoked, PatientAccessGrant::sole()->status);

        $this->get('/portal')->assertRedirect(route('portal.none'));
        $this->get('/portal/details')->assertRedirect(route('portal.none'));

        // invited again: a new grant; the account they have signs in to it
        $this->asStaff($this->staff);
        $this->post("/patients/{$maya->ulid}/portal")->assertSessionHas('success');
        $link = $this->invitationTo('maya@example.com');
        $this->get($link)->assertInertia(fn (Assert $page) => $page->where('step', 'add'));
        $this->post($link, ['agreed' => true])->assertRedirect(route('portal.home'));
        $this->get('/portal')->assertOk();
    }

    public function test_one_account_opens_two_clinics_and_never_another_clients_chart(): void
    {
        $maya = $this->clientWithAccount();
        $this->post('/portal/logout');

        $second = Organization::factory()->create(['name' => 'River Clinic']);
        (new InstallDefaultConstants)->handle($second);
        Auth::shouldUse('web');
        $this->signInToClinic($second);
        $this->post('/patients', ['first_name' => 'Maya', 'last_name' => 'Lopez', 'email' => 'maya@example.com', 'invite' => true, 'phones' => []])->assertSessionHasNoErrors();
        $link = $this->invitationTo('maya@example.com');
        $this->asVisitor();

        // the email has an account: sign in first, and come back to add the clinic
        $this->get($link)->assertInertia(fn (Assert $page) => $page->where('step', 'sign_in'));
        $this->post('/portal/login', ['email' => 'maya@example.com', 'password' => self::PASSWORD])->assertRedirect($link);
        $this->post($link, ['agreed' => true])->assertRedirect(route('portal.home'));
        $this->assertSame(1, PatientAccount::count());
        $this->get('/portal')->assertInertia(fn (Assert $page) => $page->where('clinic', 'River Clinic')->where('clinics', 2));

        // a new session picks the clinic first
        $this->post('/portal/logout');
        $this->post('/portal/login', ['email' => 'maya@example.com', 'password' => self::PASSWORD]);
        $this->get('/portal')->assertRedirect(route('portal.clinics'));
        $clinics = $this->get('/portal/clinics')->assertInertia(fn (Assert $page) => $page->has('clinics', 2))->viewData('page')['props']['clinics'];
        $calm = collect($clinics)->firstWhere('name', 'Calm Mind');
        $this->post("/portal/clinics/{$calm['ulid']}")->assertRedirect(route('portal.home'));

        // as the runtime login (row-level security on): their own chart at the clinic chosen, nothing of anyone else's
        $stranger = Patient::factory()->for(Organization::factory())->create();
        $strangersForm = $this->formFor($stranger);
        $strangersClinic = $stranger->organization->ulid;
        config(['database.connections.platform_own' => config('database.connections.migrator'), 'database.platform' => 'platform_own']);
        DB::statement('SET LOCAL ROLE '.RowLevelSecurity::RUNTIME_ROLE);

        $this->get('/portal')->assertOk()->assertInertia(fn (Assert $page) => $page->where('clinic', 'Calm Mind')->where('first_name', 'Maya'));
        $this->get("/portal/forms/{$strangersForm->ulid}")->assertNotFound();
        $this->post('/portal/clinics/'.$strangersClinic)->assertNotFound();
        $this->get('/portal/details')->assertInertia(fn (Assert $page) => $page->where('values.first_name', $maya->first_name)->where('clinic', 'Calm Mind'));
    }

    public function test_a_chart_without_a_date_of_birth_opens_on_every_screen_that_reads_it(): void
    {
        $maya = $this->addAndInvite();
        Patient::factory()->for($this->clinic)->active()->create(['first_name' => 'Maya', 'last_name' => 'Lopez']);

        $this->get('/patients?search=Lopez')->assertOk();
        $this->get("/patients/{$maya->ulid}")->assertOk()->assertInertia(fn (Assert $page) => $page->where('patient.age', null));
        $this->get('/patients/duplicates')->assertOk();
        $this->get('/patients/journey')->assertOk();
        $location = Location::factory()->for($this->clinic)->create();
        $this->postJson('/patients/lookup', ['search' => 'maya lo'])->assertOk()->assertJsonCount(2);
        $this->get("/appointments/calendar?view=week&location={$location->ulid}&book={$maya->ulid}")->assertInertia(fn (Assert $page) => $page->where('bookFor.ulid', $maya->ulid));
    }

    public function test_a_portal_page_carries_nothing_of_the_clinics_staff_screens(): void
    {
        $this->clientWithAccount();
        $this->asStaff($this->staff);   // the same browser, also signed in to the clinic

        $this->get('/portal')->assertOk()->assertInertia(fn (Assert $page) => $page->component('portal/Home')
            ->where('waiting', null)->where('display', null)->where('screenLock', null));
    }
}
