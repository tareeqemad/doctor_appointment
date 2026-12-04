<?php

namespace Tests\Feature;

use App\Actions\Patients\MergePatients;
use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\AppointmentStatus;
use App\Enums\PatientPaymentStatus;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\DiagnosisCode;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationPaymentAccount;
use App\Models\Patient;
use App\Models\PatientDiagnosis;
use App\Models\PatientPayment;
use App\Models\PaymentCustomer;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** A client's diagnoses on their chart (ICD-10-CM, clinicians only), and what a session is billed as and owes. */
class DiagnosesAndBillingTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private User $therapist;

    private Provider $provider;

    private Patient $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Organization::factory()->create();
        (new InstallDefaultConstants)->handle($this->clinic);
        $this->therapist = $this->signInToClinic($this->clinic, 'provider');
        $this->provider = Provider::factory()->for($this->clinic)->create(['user_id' => $this->therapist->id]);
        $this->client = Patient::factory()->for($this->clinic)->create(['status' => 'active']);
    }

    private function diagnose(string $code, array $more = []): void
    {
        $this->post("/patients/{$this->client->ulid}/diagnoses", ['code' => $code, 'diagnosed_on' => now()->subWeek()->toDateString(), ...$more])->assertSessionHasNoErrors();
    }

    private function heldSession(int $feeCents, AppointmentStatus $status = AppointmentStatus::Completed): Appointment
    {
        static $day = 0;
        $startsAt = now()->toImmutable()->subDays(++$day)->startOfHour();

        return Appointment::factory()->for($this->clinic)->create([
            'patient_id' => $this->client->id, 'provider_id' => $this->provider->id, 'location_id' => Location::factory()->for($this->clinic)->create()->id,
            'starts_at' => $startsAt, 'ends_at' => $startsAt->addHour(), 'status' => $status, 'procedure_code' => '90837', 'fee_cents' => $feeCents,
            'completed_at' => $status === AppointmentStatus::Completed ? $startsAt->addHour() : null,
            'cancelled_at' => $status === AppointmentStatus::Cancelled ? $startsAt->subDay() : null,
        ]);
    }

    public function test_a_clinician_finds_a_code_by_its_start_its_words_or_an_abbreviation(): void
    {
        $this->postJson('/diagnosis-codes/search', ['search' => 'f411'])->assertJsonPath('0', ['code' => 'F41.1', 'description' => 'Generalized anxiety disorder']);
        $this->postJson('/diagnosis-codes/search', ['search' => 'spouse partner'])->assertJsonFragment(['code' => 'Z63.0']);
        $this->postJson('/diagnosis-codes/search', ['search' => 'PTSD'])->assertJsonFragment(['code' => 'F43.10']);   // as clinicians write it
    }

    public function test_before_typing_a_clinician_is_offered_what_they_gave_most_lately_then_the_common_codes(): void
    {
        $this->postJson('/diagnosis-codes/search')->assertJsonPath('0.code', DiagnosisCode::COMMON[0]);   // no habits yet

        $this->diagnose('Z63.0');
        PatientDiagnosis::factory()->for($this->clinic)->code('F40.10')->create(['provider_id' => $this->provider->id, 'diagnosed_on' => now()->subYears(2)->toDateString(), 'resolved_on' => now()->subYear()->toDateString()]);   // long ago: not a habit now

        $offered = collect($this->postJson('/diagnosis-codes/search')->json())->pluck('code');
        $this->assertSame('Z63.0', $offered->first());
        $this->assertNotContains('F40.10', $offered);
    }

    public function test_the_first_diagnosis_is_primary_until_another_is_made_primary_and_a_resolved_one_stays_in_the_history(): void
    {
        $this->diagnose('F41.1');
        $this->diagnose('Z63.0');
        $this->post("/patients/{$this->client->ulid}/diagnoses", ['code' => 'F41.1', 'diagnosed_on' => now()->toDateString()])->assertSessionHasErrors('code');   // on the chart already
        $this->post("/patients/{$this->client->ulid}/diagnoses", ['code' => 'Z63.0', 'diagnosed_on' => now()->addDay()->toDateString()])->assertSessionHasErrors('diagnosed_on');

        $partner = PatientDiagnosis::query()->whereHas('diagnosisCode', fn ($q) => $q->where('code', 'Z63.0'))->sole();
        $this->patch("/patients/{$this->client->ulid}/diagnoses/{$partner->ulid}", ['change' => 'primary'])->assertSessionHas('success', 'Z63.0 is the primary diagnosis now.');
        $anxiety = PatientDiagnosis::query()->whereHas('diagnosisCode', fn ($q) => $q->where('code', 'F41.1'))->sole();
        $this->patch("/patients/{$this->client->ulid}/diagnoses/{$anxiety->ulid}", ['change' => 'resolve', 'resolved_on' => now()->subWeeks(2)->toDateString()])->assertSessionHasErrors('resolved_on');   // before it was diagnosed
        $this->patch("/patients/{$this->client->ulid}/diagnoses/{$anxiety->ulid}", ['change' => 'resolve', 'resolved_on' => now()->toDateString()])->assertSessionHasNoErrors();

        $this->get("/patients/{$this->client->ulid}")->assertInertia(fn (Assert $page) => $page
            ->has('diagnoses.current', 1)
            ->where('diagnoses.current.0.code', 'Z63.0')
            ->where('diagnoses.current.0.is_primary', true)
            ->where('diagnoses.current.0.by', $this->provider->display_name)
            ->has('diagnoses.resolved', 1)
            ->where('diagnoses.resolved.0.code', 'F41.1')
            ->where('diagnoses.can_add', true));
        $this->diagnose('F41.1');   // current again: a new line, the resolved one stays
        $this->assertSame(3, PatientDiagnosis::count());
    }

    public function test_the_front_desk_sees_no_diagnoses_and_cannot_add_one(): void
    {
        $this->diagnose('F41.1');
        $this->signInToClinic($this->clinic, 'front_desk');

        $this->get("/patients/{$this->client->ulid}")->assertInertia(fn (Assert $page) => $page->where('diagnoses', null));
        $this->post("/patients/{$this->client->ulid}/diagnoses", ['code' => 'Z63.0', 'diagnosed_on' => now()->toDateString()])->assertForbidden();
        $this->postJson('/diagnosis-codes/search', ['search' => 'f41'])->assertForbidden();
    }

    public function test_a_merged_charts_diagnoses_move_and_the_kept_charts_primary_wins(): void
    {
        $duplicate = Patient::factory()->for($this->clinic)->create();
        $this->diagnose('F41.1');
        PatientDiagnosis::factory()->for($this->clinic)->code('F41.1')->primary()->create(['patient_id' => $duplicate->id, 'provider_id' => $this->provider->id]);
        PatientDiagnosis::factory()->for($this->clinic)->code('Z63.0')->create(['patient_id' => $duplicate->id, 'provider_id' => $this->provider->id]);

        app(MergePatients::class)->handle($this->client, $duplicate);

        $this->assertEqualsCanonicalizing(['F41.1', 'Z63.0'], $this->client->diagnoses()->with('diagnosisCode')->get()->pluck('diagnosisCode.code')->all());
        $this->assertSame(1, $this->client->diagnoses()->where('is_primary', true)->count());
    }

    public function test_the_provider_says_what_a_session_is_billed_as_beside_its_note(): void
    {
        $session = $this->heldSession(15000);
        $this->diagnose('F41.1');   // a week ago, before the session: billed for it
        PatientDiagnosis::factory()->for($this->clinic)->code('Z63.0')->create(['provider_id' => $this->provider->id, 'diagnosed_on' => now()->toDateString()]);   // given after: not this session's
        $this->get("/visits/{$session->ulid}/note")->assertInertia(fn (Assert $page) => $page
            ->where('billing', [
                'procedure_code' => '90837', 'procedure_label' => 'Psychotherapy, 53 min or more', 'fee' => '150.00', 'fee_label' => '$150.00',
                'diagnoses' => [['code' => 'F41.1', 'description' => 'Generalized anxiety disorder', 'is_primary' => true]],
            ]));

        $this->patch("/visits/{$session->ulid}/billing", ['procedure_code' => '00000'])->assertSessionHasErrors('procedure_code');
        $this->patch("/visits/{$session->ulid}/billing", ['procedure_code' => '90834', 'fee' => '120'])->assertSessionHas('success');
        $this->assertSame(['90834', 12000], [$session->fresh()->procedure_code, $session->fresh()->fee_cents]);

        $colleague = $this->signInToClinic($this->clinic, 'provider');
        Provider::factory()->for($this->clinic)->create(['user_id' => $colleague->id]);
        $this->patch("/visits/{$session->ulid}/billing", ['procedure_code' => '90832'])->assertForbidden();   // not their session
    }

    public function test_a_session_takes_its_types_code_and_fee_however_it_is_booked(): void
    {
        $type = AppointmentType::factory()->for($this->clinic)->create(['procedure_code' => '90834', 'fee_cents' => 13000]);

        $plain = Appointment::factory()->for($this->clinic)->create(['appointment_type_id' => $type->id]);   // as an import or Pulse would write it
        $shorter = Appointment::factory()->for($this->clinic)->create(['appointment_type_id' => $type->id, 'procedure_code' => '90832']);

        $this->assertSame(['90834', 13000], [$plain->fresh()->procedure_code, $plain->fresh()->fee_cents]);
        $this->assertSame(['90832', 13000], [$shorter->fresh()->procedure_code, $shorter->fresh()->fee_cents]);
    }

    public function test_the_charge_starts_at_what_the_session_still_owes_and_the_chart_says_the_balance(): void
    {
        OrganizationPaymentAccount::create(['organization_id' => $this->clinic->id, 'secret_key' => 'rk_'.'live_'.'0123456789abcdef', 'is_live' => true]);
        $partlyPaid = $this->heldSession(15000);
        $this->heldSession(15000);
        $this->heldSession(15000, AppointmentStatus::Cancelled);   // not held: owes nothing
        $card = PaymentCustomer::create(['organization_id' => $this->clinic->id, 'external_customer_id' => 'cus_1', 'patient_id' => $this->client->id, 'external_payment_method_id' => 'pm_1', 'card_brand' => 'visa', 'card_last4' => '4242', 'card_exp_month' => 8, 'card_exp_year' => 2030, 'synced_at' => now()]);
        PatientPayment::create(['organization_id' => $this->clinic->id, 'patient_id' => $this->client->id, 'appointment_id' => $partlyPaid->id, 'payment_customer_id' => $card->id, 'amount_cents' => 5000, 'status' => PatientPaymentStatus::Succeeded]);
        $this->signInToClinic($this->clinic);   // an admin sees payments

        $this->get("/patients/{$this->client->ulid}")->assertInertia(fn (Assert $page) => $page
            ->where('payments.balance_cents', 25000)
            ->where('payments.sessions.0.due_cents', 10000)
            ->where('payments.sessions.0.label', fn (string $label) => str_ends_with($label, '· $100.00 due')));
    }
}
