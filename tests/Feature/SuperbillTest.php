<?php

namespace Tests\Feature;

use App\Actions\Billing\IssueMonthlySuperbills;
use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Enums\PatientPaymentStatus;
use App\Enums\SuperbillStatus;
use App\Enums\VisitMode;
use App\Mail\PortalEmail;
use App\Models\Appointment;
use App\Models\AppointmentDiagnosis;
use App\Models\AppointmentProcedure;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAddress;
use App\Models\PatientDiagnosis;
use App\Models\PatientPayment;
use App\Models\PaymentCustomer;
use App\Models\Provider;
use App\Models\ProviderLicense;
use App\Models\Superbill;
use App\Models\SuperbillLine;
use App\Models\User;
use App\Support\Tenancy\RowLevelSecurity;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Superbills: a client's held, coded sessions with one provider, billed as an insurer reads them (place of
 * service, modifier 95 for video, diagnosis letters from that day's diagnoses), issued only when nothing is
 * missing, frozen once issued, voided rather than changed, shared to the client's portal, and made each
 * month for the clients who get one.
 */
class SuperbillTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Calm-Waters-2027';

    private Organization $clinic;

    private User $admin;

    private Provider $provider;

    private Location $office;

    private Patient $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-03-10 15:00', 'UTC'));
        Mail::fake();
        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind', 'legal_name' => null, 'ein' => '12-3456789', 'timezone' => 'America/New_York']);
        (new InstallDefaultConstants)->handle($this->clinic);
        $this->admin = $this->signInToClinic($this->clinic);
        $this->provider = Provider::factory()->for($this->clinic)->create(['user_id' => $this->admin->id]);
        ProviderLicense::create(['organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'state' => 'NY', 'license_number' => 'LMFT-001234']);
        $this->office = Location::factory()->for($this->clinic)->create(['state' => 'NY', 'postal_code' => '12207']);
        $this->client = $this->completeClient(Patient::factory()->for($this->clinic)->create(['status' => 'active']));
    }

    /** What an insurer needs of the client: a date of birth and a home address, and an anxiety diagnosis from January. */
    private function completeClient(Patient $client): Patient
    {
        $client->update(['date_of_birth' => '1990-04-12']);
        PatientAddress::create([
            'organization_id' => $this->clinic->id, 'patient_id' => $client->id, 'address_type' => 'home', 'is_primary' => true,
            'address_line1' => '12 River St', 'city' => 'Albany', 'state' => 'NY', 'postal_code' => '12207',
        ]);
        $this->diagnosis($client, 'F41.1', '2027-01-05');

        return $client;
    }

    private function diagnosis(Patient $client, string $code, string $on): PatientDiagnosis
    {
        return PatientDiagnosis::factory()->for($this->clinic)->code($code)->create(['patient_id' => $client->id, 'provider_id' => $this->provider->id, 'diagnosed_on' => $on]);
    }

    /** A session at 10 AM New York time on that day. */
    private function heldSession(string $day, VisitMode $mode = VisitMode::InPerson, AppointmentStatus $status = AppointmentStatus::Completed, ?string $code = '90837', ?Patient $client = null): Appointment
    {
        $startsAt = CarbonImmutable::parse("{$day} 10:00", 'America/New_York')->utc();

        $session = Appointment::factory()->for($this->clinic)->create([
            'patient_id' => ($client ?? $this->client)->id, 'provider_id' => $this->provider->id, 'location_id' => $this->office->id, 'visit_mode' => $mode,
            'starts_at' => $startsAt, 'ends_at' => $startsAt->addMinutes(53), 'status' => $status,
            'completed_at' => $status === AppointmentStatus::Completed ? $startsAt->addHour() : null,
            'cancelled_at' => $status === AppointmentStatus::Cancelled ? $startsAt->subDay() : null,
        ]);
        if ($code !== null) {
            $this->bill($session, $code, 15000);
        }

        return $session;
    }

    private function bill(Appointment $session, string $code, ?int $feeCents, int $position = 1): void
    {
        AppointmentProcedure::create(['organization_id' => $this->clinic->id, 'appointment_id' => $session->id, 'position' => $position, 'procedure_code' => $code, 'fee_cents' => $feeCents]);
    }

    private function preview(array $query = []): array
    {
        return $this->postJson("/patients/{$this->client->ulid}/superbills/preview", ['from' => '2027-02-01', 'to' => '2027-02-28', ...$query])->assertOk()->json();
    }

    /** @param  list<Appointment>  $sessions */
    private function issue(array $sessions, array $changes = []): Superbill
    {
        $this->post("/patients/{$this->client->ulid}/superbills", ['provider' => $this->provider->ulid, 'sessions' => array_map(fn (Appointment $s) => $s->ulid, $sessions), 'changes' => $changes])
            ->assertSessionHasNoErrors();

        return Superbill::query()->latest('id')->firstOrFail();
    }

    public function test_a_superbill_bills_each_session_as_an_insurer_reads_it(): void
    {
        $office = $this->heldSession('2027-02-03');
        $video = $this->heldSession('2027-02-17', VisitMode::Telehealth);
        $this->heldSession('2027-02-10', status: AppointmentStatus::Cancelled);   // not held
        $this->heldSession('2027-02-24', code: null);   // held, never coded
        $this->heldSession('2027-03-02');   // another month
        $this->diagnosis($this->client, 'Z63.0', '2027-02-10');   // after the first session: only the second names it

        $draft = $this->preview();
        $this->assertSame([$office->ulid, $video->ulid], array_column($draft['sessions'], 'ulid'));
        $this->assertSame([], $draft['missing']);
        $this->assertSame(['11', '10'], array_column($draft['lines'], 'place_of_service'));
        $this->assertSame([null, '95'], array_column($draft['lines'], 'modifiers'));
        $this->assertSame(['A', 'AB'], array_column($draft['lines'], 'pointers'));
        $this->assertSame(['A', 'AB'], array_column($draft['orders'], 'pointers'));   // each session's order, one per session
        $this->assertSame(['F41.1', 'Z63.0'], array_column($draft['diagnoses'], 'code'));

        $superbill = $this->issue([$office, $video], ["{$video->ulid}-90837" => ['place_of_service' => '02', 'modifiers' => '95', 'paid' => '150.00']]);

        $this->assertSame('SB-0001', $superbill->number());
        $this->assertSame(SuperbillStatus::Issued, $superbill->status);
        $this->assertSame(['2027-02-03', '2027-02-17'], [$superbill->starts_on->toDateString(), $superbill->ends_on->toDateString()]);
        $this->assertSame([30000, 15000], [$superbill->total_fee_cents, $superbill->total_paid_cents]);
        $this->assertSame([['11', null, 'A'], ['02', '95', 'AB']], $superbill->lines()->with('modifiers', 'pointers.diagnosis')->orderBy('service_on')->get()->map(fn (SuperbillLine $line) => [$line->place_of_service, $line->modifierList(), $line->pointerLetters()])->all());
        $this->assertSame('12-3456789', $superbill->snapshot['practice']['ein'] ?? null);
        $this->assertSame(2, AppointmentDiagnosis::query()->where('appointment_id', $video->id)->count());   // the letters it pointed at, kept with the session

        $this->assertSame([], $this->preview()['sessions']);   // on a superbill now
        $this->get("/patients/{$this->client->ulid}")->assertInertia(fn (Assert $page) => $page->where('superbills.list.0.number', 'SB-0001')->where('superbills.can_issue', true));
    }

    public function test_an_add_on_code_is_its_own_line_and_what_was_paid_goes_to_the_main_code_first(): void
    {
        $couples = $this->heldSession('2027-02-03', VisitMode::Telehealth);
        $this->bill($couples, '90785', 2500, position: 2);   // interactive complexity, beside the main code
        $card = PaymentCustomer::create(['organization_id' => $this->clinic->id, 'external_customer_id' => 'cus_1', 'patient_id' => $this->client->id, 'external_payment_method_id' => 'pm_1', 'card_brand' => 'visa', 'card_last4' => '4242', 'card_exp_month' => 8, 'card_exp_year' => 2030, 'synced_at' => now()]);
        PatientPayment::create(['organization_id' => $this->clinic->id, 'patient_id' => $this->client->id, 'appointment_id' => $couples->id, 'payment_customer_id' => $card->id, 'amount_cents' => 16000, 'status' => PatientPaymentStatus::Succeeded]);

        $lines = $this->preview()['lines'];
        $this->assertSame(['90837', '90785'], array_column($lines, 'procedure_code'));
        $this->assertSame([$couples->ulid, $couples->ulid], array_column($lines, 'session'));
        $this->assertSame(['95', '95'], array_column($lines, 'modifiers'));
        $this->assertSame([53, null], array_column($lines, 'minutes'));   // the session's length goes with its main code
        $this->assertSame(['150.00', '10.00'], array_column($lines, 'paid'));
        $this->assertSame(['A', 'A'], array_column($lines, 'pointers'));

        $superbill = $this->issue([$couples]);
        $this->assertSame([17500, 16000], [$superbill->total_fee_cents, $superbill->total_paid_cents]);
        $this->assertSame(['90837', '90785'], $superbill->lines()->orderBy('id')->pluck('procedure_code')->all());
    }

    public function test_a_session_with_a_code_still_without_a_fee_waits(): void
    {
        $session = $this->heldSession('2027-02-03');
        $this->bill($session, '90785', null, position: 2);   // the add-on's fee not said yet

        $this->assertSame([], $this->preview()['sessions']);
    }

    public function test_nothing_incomplete_is_issued(): void
    {
        $this->clinic->update(['ein' => null]);
        $this->provider->update(['npi' => null]);
        $session = $this->heldSession('2027-02-03');

        $missing = $this->preview()['missing'];
        $this->assertContains('The clinic\'s tax id (EIN): Settings, Clinic profile.', $missing);
        $this->assertContains("{$this->provider->full_name}'s NPI: Providers.", $missing);

        $this->post("/patients/{$this->client->ulid}/superbills", ['provider' => $this->provider->ulid, 'sessions' => [$session->ulid]])->assertSessionHasErrors('sessions');
        $this->assertSame(0, Superbill::count());
    }

    public function test_an_issued_superbill_never_changes_a_session_is_on_one_at_a_time_and_voiding_frees_it(): void
    {
        $session = $this->heldSession('2027-02-03');
        $superbill = $this->issue([$session]);
        $this->clinic->update(['name' => 'Calm Mind Therapy']);
        $this->assertSame('Calm Mind', $superbill->fresh()->snapshot['practice']['name'] ?? null);   // printed as it was

        $other = Superbill::factory()->for($this->clinic)->create(['patient_id' => $this->client->id, 'provider_id' => $this->provider->id]);
        // each refusal in a savepoint of its own, so the test's transaction goes on
        try {
            DB::transaction(fn () => SuperbillLine::factory()->create(['organization_id' => $this->clinic->id, 'superbill_id' => $other->id, 'appointment_id' => $session->id]));
            $this->fail('A session went on two issued superbills.');
        } catch (QueryException $refused) {
            $this->assertStringContainsString('already on a superbill', $refused->getMessage());
        }

        try {
            DB::transaction(function () use ($superbill) {
                DB::statement('SET LOCAL ROLE '.RowLevelSecurity::RUNTIME_ROLE);   // as the app connects
                DB::table('superbills')->where('id', $superbill->id)->update(['total_fee_cents' => 1]);
            });
            $this->fail('An issued superbill was changed.');
        } catch (QueryException $refused) {
            $this->assertStringContainsString('permission denied', $refused->getMessage());
        }

        $this->post("/patients/{$this->client->ulid}/superbills/{$superbill->ulid}/void", ['reason' => 'Wrong session dates'])->assertSessionHasNoErrors();
        $this->assertSame(SuperbillStatus::Voided, $superbill->fresh()->status);
        $this->assertSame([$session->ulid], array_column($this->preview()['sessions'], 'ulid'));
        $this->assertSame('SB-0003', $this->issue([$session])->number());   // numbers are never reused (SB-0002 is the one refused a line)
    }

    public function test_staff_download_the_pdf_and_each_download_is_in_the_audit_trail(): void
    {
        $superbill = $this->issue([$this->heldSession('2027-02-03')]);

        $response = $this->get("/patients/{$this->client->ulid}/superbills/{$superbill->ulid}/pdf")->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::Export)->where('subject_id', $superbill->id)->count());

        $stranger = Patient::factory()->for($this->clinic)->create();
        $this->get("/patients/{$stranger->ulid}/superbills/{$superbill->ulid}/pdf")->assertNotFound();   // another client's chart
    }

    public function test_the_front_desk_may_not_issue_superbills(): void
    {
        $this->signInToClinic($this->clinic, 'front_desk');

        $this->postJson("/patients/{$this->client->ulid}/superbills/preview")->assertForbidden();
        $this->get("/patients/{$this->client->ulid}")->assertInertia(fn (Assert $page) => $page->where('superbills', null));
    }

    public function test_a_shared_superbill_is_in_the_clients_portal_and_no_one_elses(): void
    {
        $this->post('/patients', ['first_name' => 'Maya', 'last_name' => 'Lopez', 'email' => 'maya@example.com', 'invite' => true, 'phones' => [], 'main' => null])->assertSessionHasNoErrors();
        $this->client = $this->completeClient(Patient::where('first_name', 'Maya')->latest('id')->firstOrFail());
        $shared = $this->issue([$this->heldSession('2027-02-03')]);
        $staffOnly = $this->issue([$this->heldSession('2027-02-10')]);

        $this->post("/patients/{$this->client->ulid}/superbills/{$shared->ulid}/share")->assertSessionHasNoErrors();
        $this->assertNotNull($shared->fresh()->shared_at);
        $notice = Mail::sent(PortalEmail::class, fn (PortalEmail $mail) => $mail->actionUrl === route('portal.documents'))->sole();
        $this->assertStringNotContainsString('F41', $notice->body);   // no health information by email

        $invitation = Mail::sent(PortalEmail::class, fn (PortalEmail $mail) => $mail->hasTo('maya@example.com') && $mail->actionUrl !== route('portal.documents'))->last();
        Auth::guard('web')->logout();
        Auth::forgetGuards();
        $this->post(parse_url($invitation->actionUrl, PHP_URL_PATH), ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'agreed' => true])->assertRedirect(route('portal.home'));

        $this->get('/portal')->assertInertia(fn (Assert $page) => $page->where('documents', 1));
        $this->get('/portal/documents')->assertInertia(fn (Assert $page) => $page->component('portal/Documents')->has('documents', 1)->where('documents.0.ulid', $shared->ulid));
        $this->get("/portal/documents/{$shared->ulid}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/portal/documents/{$staffOnly->ulid}/pdf")->assertNotFound();   // not shared

        $stranger = Superbill::factory()->for($this->clinic)->create(['shared_at' => now()]);
        $this->get("/portal/documents/{$stranger->ulid}/pdf")->assertNotFound();   // another client's
    }

    public function test_a_superbill_for_a_pre_licensed_clinician_names_their_supervisor(): void
    {
        $supervisor = Provider::factory()->for($this->clinic)->create(['first_name' => 'Rosa', 'last_name' => 'Park', 'npi' => null]);
        $this->provider->update(['supervising_provider_id' => $supervisor->id, 'superbill_shows' => 'both']);
        $session = $this->heldSession('2027-02-03');

        $this->assertContains('The supervisor Rosa Park\'s NPI: Providers.', $this->preview()['missing']);

        $supervisor->update(['npi' => Provider::factory()->make()->npi]);
        ProviderLicense::create(['organization_id' => $this->clinic->id, 'provider_id' => $supervisor->id, 'state' => 'NY', 'license_number' => 'LMFT-000999']);
        $superbill = $this->issue([$session]);

        $this->assertSame(['Rendering provider', 'Supervising provider'], array_column($superbill->snapshot['providers'] ?? [], 'role'));
    }

    public function test_clients_who_get_one_monthly_get_last_months_superbill_once(): void
    {
        $this->setOrganizationSettings($this->clinic, ['superbill_monthly_day' => 5]);
        $this->client->update(['has_monthly_superbill' => true]);
        $february = [$this->heldSession('2027-02-03'), $this->heldSession('2027-02-17', VisitMode::Telehealth)];
        $this->heldSession('2027-03-02');   // this month: next month's
        $notMonthly = $this->completeClient(Patient::factory()->for($this->clinic)->create(['status' => 'active']));
        $this->heldSession('2027-02-05', client: $notMonthly);

        $run = function (): int {
            app(TenantContext::class)->enter($this->clinic->id);

            return app(IssueMonthlySuperbills::class)->handle();
        };

        $this->assertSame(1, $run());
        $superbill = Superbill::query()->sole();
        $this->assertSame([$this->client->id, 'system'], [$superbill->patient_id, $superbill->issued_by_type]);
        $this->assertEqualsCanonicalizing(array_map(fn (Appointment $s) => $s->id, $february), $superbill->lines()->pluck('appointment_id')->all());
        $this->assertNull($superbill->shared_at);   // the clinic shares by hand

        $this->post("/patients/{$this->client->ulid}/superbills/{$superbill->ulid}/void", ['reason' => 'Client asked for none'])->assertSessionHasNoErrors();
        $this->assertSame(0, $run());   // made once a month: a voided one isn't made again
    }

    public function test_monthly_superbills_wait_for_the_clinics_day(): void
    {
        $this->setOrganizationSettings($this->clinic, ['superbill_monthly_day' => 15]);
        $this->client->update(['has_monthly_superbill' => true]);
        $this->heldSession('2027-02-03');
        app(TenantContext::class)->enter($this->clinic->id);

        $this->assertSame(0, app(IssueMonthlySuperbills::class)->handle());

        $this->travelTo(CarbonImmutable::parse('2027-03-15 12:00', 'UTC'));
        $this->assertSame(1, app(IssueMonthlySuperbills::class)->handle());
    }

    public function test_billing_settings_and_the_clients_monthly_switch_are_saved(): void
    {
        $version = $this->get('/settings/billing')->assertInertia(fn (Assert $page) => $page->component('settings/Billing')->where('values.superbill_pay_to', 'practice'))
            ->viewData('page')['props']['version'];

        $this->patch('/settings/billing', [
            'version' => $version, 'billing_address_line1' => '400 Broadway', 'billing_city' => '', 'billing_state' => 'NY', 'billing_postal_code' => '12207',
            'superbill_pay_to' => 'provider', 'superbill_signature' => true, 'telehealth_place_of_service' => '02', 'superbill_monthly_day' => 31, 'superbill_share_after_hours' => 24,
        ])->assertSessionHasErrors('billing_city');

        $this->patch('/settings/billing', [
            'version' => $version, 'billing_address_line1' => '400 Broadway', 'billing_city' => 'Albany', 'billing_state' => 'NY', 'billing_postal_code' => '12207',
            'superbill_pay_to' => 'provider', 'superbill_signature' => true, 'telehealth_place_of_service' => '02', 'superbill_monthly_day' => 31, 'superbill_share_after_hours' => 24,
        ])->assertSessionHasNoErrors();
        $this->heldSession('2027-02-17', VisitMode::Telehealth);
        $this->assertSame('02', $this->preview()['lines'][0]['place_of_service']);

        $this->put("/patients/{$this->client->ulid}/superbills/monthly", ['monthly' => true])->assertSessionHasNoErrors();
        $this->assertTrue($this->client->fresh()->has_monthly_superbill);
    }
}
