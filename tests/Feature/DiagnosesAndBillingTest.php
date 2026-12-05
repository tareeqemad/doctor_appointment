<?php

namespace Tests\Feature;

use App\Actions\Billing\VoidSuperbill;
use App\Actions\Patients\MergePatients;
use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\AppointmentStatus;
use App\Enums\PatientPaymentStatus;
use App\Models\Appointment;
use App\Models\AppointmentProcedure;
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
use App\Models\Superbill;
use App\Models\SuperbillLine;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

        $session = Appointment::factory()->for($this->clinic)->create([
            'patient_id' => $this->client->id, 'provider_id' => $this->provider->id, 'location_id' => Location::factory()->for($this->clinic)->create()->id,
            'starts_at' => $startsAt, 'ends_at' => $startsAt->addHour(), 'status' => $status,
            'completed_at' => $status === AppointmentStatus::Completed ? $startsAt->addHour() : null,
            'cancelled_at' => $status === AppointmentStatus::Cancelled ? $startsAt->subDay() : null,
        ]);
        AppointmentProcedure::create(['organization_id' => $this->clinic->id, 'appointment_id' => $session->id, 'position' => 1, 'procedure_code' => '90837', 'fee_cents' => $feeCents]);

        return $session;
    }

    /** @return array<int|string, ?int> what a session is billed as: code => fee */
    private function billedAs(Appointment $session): array
    {
        return $session->procedures()->pluck('fee_cents', 'procedure_code')->all();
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
        $diagnosis = $this->client->diagnoses()->whereHas('diagnosisCode', fn ($code) => $code->where('code', 'F41.1'))->sole();
        $this->get("/visits/{$session->ulid}/note")->assertInertia(fn (Assert $page) => $page
            ->where('billing', [
                'procedures' => [['procedure_code' => '90837', 'label' => 'Psychotherapy, 53 min or more', 'units' => 1, 'fee' => '150.00', 'fee_label' => '$150.00']],
                'total_label' => null,
                'is_locked' => false,
                'diagnoses' => [['id' => $diagnosis->id, 'code' => 'F41.1', 'description' => 'Generalized anxiety disorder', 'is_primary' => true]],
                'diagnosis_choices' => [['id' => $diagnosis->id, 'code' => 'F41.1', 'description' => 'Generalized anxiety disorder', 'is_primary' => true]],
            ])
            ->where('procedureCodes', fn ($codes) => collect($codes)->firstWhere('value', '90785')['is_add_on'] && ! collect($codes)->firstWhere('value', '90837')['is_add_on']));

        $this->patch("/visits/{$session->ulid}/billing", ['procedures' => [['procedure_code' => '00000', 'units' => 1]]])->assertSessionHasErrors('procedures.0.procedure_code');
        // a shorter session, and the add-on for a session that was hard to hold together
        $this->patch("/visits/{$session->ulid}/billing", ['procedures' => [
            ['procedure_code' => '90834', 'units' => 1, 'fee' => '120'],
            ['procedure_code' => '90785', 'units' => 1, 'fee' => '25.50'],
        ]])->assertSessionHas('success');
        $this->assertSame([90834 => 12000, 90785 => 2550], $this->billedAs($session));
        $this->assertSame([1, 2], $session->procedures()->pluck('position')->all());

        $colleague = $this->signInToClinic($this->clinic, 'provider');
        Provider::factory()->for($this->clinic)->create(['user_id' => $colleague->id]);
        $this->patch("/visits/{$session->ulid}/billing", ['procedures' => []])->assertForbidden();   // not their session
    }

    public function test_a_code_is_billed_once_per_session_and_a_session_holds_a_few(): void
    {
        $session = $this->heldSession(15000);
        $line = ['procedure_code' => '90837', 'units' => 1, 'fee' => '150'];

        $this->patch("/visits/{$session->ulid}/billing", ['procedures' => [$line, $line]])->assertSessionHasErrors(['procedures.1.procedure_code' => 'Each code once.']);
        $this->patch("/visits/{$session->ulid}/billing", ['procedures' => array_fill(0, 5, $line)])->assertSessionHasErrors('procedures');
        $this->patch("/visits/{$session->ulid}/billing", ['procedures' => []])->assertSessionHas('success');   // not billed at all
        $this->assertSame([], $this->billedAs($session));
    }

    public function test_a_session_takes_its_types_code_and_fee_however_it_is_booked(): void
    {
        $type = AppointmentType::factory()->for($this->clinic)->create(['procedure_code' => '90834', 'fee_cents' => 13000]);
        $free = AppointmentType::factory()->for($this->clinic)->create(['procedure_code' => null, 'fee_cents' => 0]);   // a free consultation

        $plain = Appointment::factory()->for($this->clinic)->create(['appointment_type_id' => $type->id]);   // as an import or Pulse would write it
        $consultation = Appointment::factory()->for($this->clinic)->create(['appointment_type_id' => $free->id]);

        $this->assertSame([90834 => 13000], $this->billedAs($plain));
        $this->assertSame([], $this->billedAs($consultation));
    }

    public function test_a_session_on_an_issued_superbill_keeps_what_was_billed(): void
    {
        $session = $this->heldSession(15000);
        $superbill = Superbill::factory()->for($this->clinic)->create(['patient_id' => $this->client->id, 'provider_id' => $this->provider->id]);
        SuperbillLine::factory()->for($this->clinic)->create(['superbill_id' => $superbill->id, 'appointment_id' => $session->id]);

        $this->diagnose('F41.1', ['diagnosed_on' => now()->subYear()->toDateString()]);
        $this->diagnose('Z63.0', ['diagnosed_on' => now()->subYear()->toDateString()]);
        $ids = $this->diagnosisIds();

        $this->get("/visits/{$session->ulid}/note")->assertInertia(fn (Assert $page) => $page->where('billing.is_locked', true));
        $this->patch("/visits/{$session->ulid}/billing", ['procedures' => [['procedure_code' => '90834', 'units' => 1, 'fee' => '120']]])
            ->assertSessionHasErrors('procedures');
        $this->patch("/visits/{$session->ulid}/diagnoses", ['diagnoses' => [$ids['Z63.0'], $ids['F41.1']]])->assertSessionHasErrors('diagnoses');
        $this->assertSame([90837 => 15000], $this->billedAs($session));

        app(VoidSuperbill::class)->handle($superbill, 'Wrong period');   // voiding it frees the session

        $this->patch("/visits/{$session->ulid}/diagnoses", ['diagnoses' => [$ids['Z63.0'], $ids['F41.1']]])->assertSessionHas('success');
        $this->patch("/visits/{$session->ulid}/billing", ['procedures' => [['procedure_code' => '90834', 'units' => 1, 'fee' => '120']]])->assertSessionHas('success');
        $this->assertSame([90834 => 12000], $this->billedAs($session));
    }

    public function test_an_add_on_code_goes_beside_a_main_code_and_never_first(): void
    {
        $session = $this->heldSession(15000);

        $this->patch("/visits/{$session->ulid}/billing", ['procedures' => [['procedure_code' => '90785', 'units' => 1, 'fee' => '25']]])
            ->assertSessionHasErrors(['procedures.0.procedure_code' => 'An add-on code needs a main code before it.']);
        $this->assertSame([90837 => 15000], $this->billedAs($session));   // nothing changed

        // the database refuses it too, whoever writes it: never first
        $this->assertRefused(fn () => AppointmentProcedure::query()->whereKey($session->procedures()->value('id'))->update(['procedure_code' => '90785']));
        // and never left without the main code (checked at commit)
        AppointmentProcedure::create(['organization_id' => $this->clinic->id, 'appointment_id' => $session->id, 'position' => 2, 'procedure_code' => '90785', 'fee_cents' => 2500]);
        $this->assertRefused(function () use ($session) {
            $session->procedures()->where('position', 1)->delete();
            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');   // what a commit checks
        });
    }

    private function assertRefused(callable $write): void
    {
        DB::beginTransaction();   // a savepoint: the refused write is undone and the test goes on
        try {
            $write();
            $this->fail('The database took it.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        } finally {
            DB::rollBack();
        }
    }

    public function test_the_provider_orders_a_sessions_diagnoses_and_they_show_as_letters(): void
    {
        $session = $this->heldSession(15000);
        $this->diagnose('F41.1', ['diagnosed_on' => now()->subYear()->toDateString()]);
        $this->diagnose('Z63.0', ['diagnosed_on' => now()->subYear()->toDateString()]);
        $ids = $this->diagnosisIds();

        $this->patch("/visits/{$session->ulid}/diagnoses", ['diagnoses' => [$ids['Z63.0'], $ids['F41.1']]])->assertSessionHas('success');
        $this->assertSame([$ids['Z63.0'], $ids['F41.1']], $session->diagnoses()->pluck('patient_diagnosis_id')->all());
        $this->get("/visits/{$session->ulid}/note")->assertInertia(fn (Assert $page) => $page
            ->where('billing.diagnoses.0.code', 'Z63.0')
            ->where('billing.diagnoses.1.code', 'F41.1')
            ->has('billing.diagnosis_choices', 2));

        // swapped back: the ranks, unique per session, survive a reorder
        $this->patch("/visits/{$session->ulid}/diagnoses", ['diagnoses' => [$ids['F41.1'], $ids['Z63.0']]])->assertSessionHas('success');
        $this->assertSame([$ids['F41.1'], $ids['Z63.0']], $session->diagnoses()->pluck('patient_diagnosis_id')->all());

        $someoneElses = PatientDiagnosis::factory()->for($this->clinic)->code('F41.1')->create(['patient_id' => Patient::factory()->for($this->clinic)->create()->id, 'provider_id' => $this->provider->id]);
        $this->patch("/visits/{$session->ulid}/diagnoses", ['diagnoses' => [$someoneElses->id]])->assertSessionHasErrors('diagnoses');
        $this->patch("/visits/{$session->ulid}/diagnoses", ['diagnoses' => [$ids['F41.1'], $ids['F41.1']]])->assertSessionHasErrors('diagnoses.1');

        $colleague = $this->signInToClinic($this->clinic, 'provider');
        Provider::factory()->for($this->clinic)->create(['user_id' => $colleague->id]);
        $this->patch("/visits/{$session->ulid}/diagnoses", ['diagnoses' => []])->assertForbidden();   // not their session
    }

    /** @return array<string, int> the client's diagnoses: code => id */
    private function diagnosisIds(): array
    {
        return $this->client->diagnoses()->with('diagnosisCode')->get()->mapWithKeys(fn (PatientDiagnosis $diagnosis) => [$diagnosis->diagnosisCode->code => $diagnosis->id])->all();
    }

    public function test_a_type_with_a_fee_needs_the_code_it_is_billed_as(): void
    {
        $this->expectException(QueryException::class);   // the database refuses it, whoever writes it

        AppointmentType::factory()->for($this->clinic)->create(['procedure_code' => null, 'fee_cents' => 15000]);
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
