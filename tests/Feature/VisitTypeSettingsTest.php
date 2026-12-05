<?php

namespace Tests\Feature;

use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\ApprovalPolicy;
use App\Enums\TypeAudience;
use App\Models\Appointment;
use App\Models\AppointmentProcedure;
use App\Models\AppointmentType;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientGroup;
use App\Models\Provider;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class VisitTypeSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Organization::factory()->create();
        $this->signInToClinic($this->clinic);
    }

    private function validType(array $overrides = []): array
    {
        return [
            'name' => 'New patient visit',
            'code' => 'np-60',
            'category' => 'new_patient',
            'audience' => 'individual',
            'allowed_visit_mode' => 'in_person',
            'default_duration_minutes' => 60,
            'buffer_before_minutes' => 0,
            'buffer_after_minutes' => 10,
            'color' => config('ui.calendar_colors')[1],
            'min_notice_hours' => 24,
            'max_days_ahead' => 90,
            'can_agent_book' => true,
            'approval_policy' => 'always',
            'providers' => [],
            ...$overrides,
        ];
    }

    public function test_it_lists_only_this_clinics_visit_types(): void
    {
        AppointmentType::factory()->for($this->clinic)->create(['name' => 'Follow-up']);
        AppointmentType::factory()->for(Organization::factory())->create(['name' => 'Elsewhere']);

        $this->get('/settings/visit-types')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/VisitTypes')
                ->has('types.data', 1)
                ->where('types.data.0.name', 'Follow-up'));
    }

    public function test_adding_a_type_stores_the_notice_in_minutes_and_links_its_providers(): void
    {
        $provider = Provider::factory()->for($this->clinic)->create();

        $this->post('/settings/visit-types', $this->validType(['providers' => [$provider->ulid]]))->assertSessionHasNoErrors();

        $type = AppointmentType::firstWhere('code', 'NP-60');
        $this->assertSame(1440, $type->min_notice_minutes);
        $this->assertSame(ApprovalPolicy::Always, $type->approval_policy);
        $this->assertFalse($type->is_referral_required);
        $this->assertTrue($type->has_new_patient_forms);   // left out of the form: on, new clients get the forms
        $this->assertEquals([$provider->id], $type->providers()->pluck('providers.id')->all());
    }

    public function test_a_type_is_billed_as_a_code_from_the_clinics_list_at_its_fee(): void
    {
        (new InstallDefaultConstants)->handle($this->clinic);

        $this->post('/settings/visit-types', $this->validType(['procedure_code' => '99999', 'fee' => -5]))->assertSessionHasErrors(['procedure_code', 'fee']);
        $this->post('/settings/visit-types', $this->validType(['procedure_code' => '90791', 'fee' => '180.50']))->assertSessionHasNoErrors();

        $type = AppointmentType::firstWhere('code', 'NP-60');
        $this->assertSame(['90791', 18050], [$type->procedure_code, $type->fee_cents]);
        $this->get('/settings/visit-types')->assertInertia(fn (Assert $page) => $page
            ->where('types.data.0.fee_label', '$180.50')
            ->where('procedureCodes.0', ['value' => '90791', 'label' => 'Diagnostic evaluation (intake)']));
    }

    public function test_codes_are_unique_in_a_clinic_and_providers_must_be_its_own(): void
    {
        AppointmentType::factory()->for($this->clinic)->create(['code' => 'NP-60']);
        $theirs = Provider::factory()->for(Organization::factory())->create();

        $this->post('/settings/visit-types', $this->validType(['providers' => [$theirs->ulid], 'default_duration_minutes' => 0]))
            ->assertSessionHasErrors(['code', 'providers.0', 'default_duration_minutes']);
    }

    public function test_a_fee_set_later_reaches_the_sessions_that_have_none_yet(): void
    {
        (new InstallDefaultConstants)->handle($this->clinic);
        $type = AppointmentType::factory()->for($this->clinic)->create(['code' => 'FU']);
        $before = Appointment::factory()->for($this->clinic)->create(['appointment_type_id' => $type->id]);
        $changed = Appointment::factory()->for($this->clinic)->create(['appointment_type_id' => $type->id]);
        AppointmentProcedure::create(['organization_id' => $this->clinic->id, 'appointment_id' => $changed->id, 'position' => 1, 'procedure_code' => '90834', 'fee_cents' => 12000]);   // its provider said so

        $this->put('/settings/visit-types/FU', $this->validType(['code' => 'FU', 'procedure_code' => '90837', 'fee' => 150]))->assertSessionHasNoErrors();

        $this->assertSame([90837 => 15000], $before->procedures()->pluck('fee_cents', 'procedure_code')->all());
        $this->assertSame([90834 => 12000], $changed->procedures()->pluck('fee_cents', 'procedure_code')->all());
    }

    public function test_a_fee_needs_the_code_it_is_billed_as_and_a_free_one_needs_none(): void
    {
        (new InstallDefaultConstants)->handle($this->clinic);

        $this->post('/settings/visit-types', $this->validType(['procedure_code' => null, 'fee' => 150]))
            ->assertSessionHasErrors(['procedure_code' => 'A fee needs the code it is billed as.']);
        $this->post('/settings/visit-types', $this->validType(['procedure_code' => null, 'fee' => 0]))->assertSessionHasNoErrors();
        // an add-on is billed beside a main code, never as a type's own
        $this->post('/settings/visit-types', $this->validType(['code' => 'NP-61', 'procedure_code' => '90785', 'fee' => 25]))
            ->assertSessionHasErrors(['procedure_code' => 'An add-on code is billed beside a main code: choose the main one.']);
    }

    public function test_editing_retires_a_type_and_changes_who_offers_it(): void
    {
        $type = AppointmentType::factory()->for($this->clinic)->create(['code' => 'FU']);
        $provider = Provider::factory()->for($this->clinic)->create();
        $type->providers()->attach($provider->id, ['organization_id' => $this->clinic->id]);

        $this->put('/settings/visit-types/FU', $this->validType(['code' => 'FU', 'is_active' => false, 'has_new_patient_forms' => false, 'providers' => []]))
            ->assertSessionHasNoErrors();

        $this->assertFalse($type->fresh()->is_active);
        $this->assertFalse($type->fresh()->has_new_patient_forms);
        $this->assertSame(0, $type->providers()->count());
    }

    public function test_a_type_for_couples_is_never_booked_online_and_keeps_who_its_for_once_booked(): void
    {
        $this->post('/settings/visit-types', $this->validType(['code' => 'CPL', 'audience' => 'couple', 'can_patient_book' => true]))
            ->assertSessionHasErrors('can_patient_book');
        $this->post('/settings/visit-types', $this->validType(['code' => 'CPL', 'audience' => 'couple']))->assertSessionHasNoErrors();
        $type = AppointmentType::firstWhere('code', 'CPL');
        $this->assertSame(TypeAudience::Couple, $type->audience);

        $couple = PatientGroup::factory()->of(Patient::factory()->for($this->clinic)->create(), Patient::factory()->for($this->clinic)->create())->create();
        Appointment::factory()->for($this->clinic)->create(['appointment_type_id' => $type->id, 'patient_id' => $couple->primary_patient_id, 'patient_group_id' => $couple->id]);

        $this->put('/settings/visit-types/CPL', $this->validType(['code' => 'CPL', 'audience' => 'individual']))->assertSessionHasErrors('audience');
        $this->expectException(QueryException::class);   // and the database holds it, whoever writes
        $type->update(['audience' => TypeAudience::Individual]);
    }

    public function test_another_clinics_type_cannot_be_edited(): void
    {
        AppointmentType::factory()->for(Organization::factory())->create(['code' => 'THEIRS']);

        $this->put('/settings/visit-types/THEIRS', $this->validType(['code' => 'THEIRS']))->assertNotFound();
    }
}
