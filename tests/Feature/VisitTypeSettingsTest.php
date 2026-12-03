<?php

namespace Tests\Feature;

use App\Enums\ApprovalPolicy;
use App\Enums\TypeAudience;
use App\Models\Appointment;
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

    public function test_codes_are_unique_in_a_clinic_and_providers_must_be_its_own(): void
    {
        AppointmentType::factory()->for($this->clinic)->create(['code' => 'NP-60']);
        $theirs = Provider::factory()->for(Organization::factory())->create();

        $this->post('/settings/visit-types', $this->validType(['providers' => [$theirs->ulid], 'default_duration_minutes' => 0]))
            ->assertSessionHasErrors(['code', 'providers.0', 'default_duration_minutes']);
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
