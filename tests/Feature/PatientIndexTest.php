<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Filters\PatientFilter;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientPhone;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PatientIndexTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->signInToClinic(Organization::factory()->create());
    }

    public function test_it_lists_patients(): void
    {
        Patient::factory()->create(['first_name' => 'Jane', 'last_name' => 'Doe']);

        $this->get('/patients')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('patients/Index')
                ->has('patients.data', 1)
                ->where('patients.data.0.full_name', 'Jane Doe')
                ->where('total', 1));
    }

    public function test_search_redirects_without_putting_phi_in_the_url(): void
    {
        $this->post('/patients/filter', ['search' => 'Jane'])
            ->assertRedirect('/patients')             // exact URL: no ?search=Jane
            ->assertSessionHas(PatientFilter::sessionKey(), ['search' => 'Jane']);
    }

    public function test_search_matches_every_word_across_name_fields(): void
    {
        Patient::factory()->create(['first_name' => 'Jane', 'last_name' => 'Smith']);
        Patient::factory()->create(['first_name' => 'Jane', 'last_name' => 'Brown']);

        $this->withSession([PatientFilter::sessionKey() => ['search' => 'jane smi']])
            ->get('/patients')
            ->assertInertia(fn (Assert $page) => $page
                ->has('patients.data', 1)
                ->where('patients.data.0.full_name', 'Jane Smith')
                ->where('filters.search', 'jane smi'));
    }

    public function test_search_finds_a_patient_by_full_phone_number_in_any_format(): void
    {
        $jane = Patient::factory()->create(['first_name' => 'Jane', 'last_name' => 'Phone']);
        $jane->phones()->update(['is_primary' => false]);
        PatientPhone::factory()->for($jane)->create([
            'organization_id' => $jane->organization_id,
            'number' => '+1 (555) 010-4242',
        ]);
        Patient::factory()->create(['first_name' => 'Other', 'last_name' => 'Person']);

        $this->withSession([PatientFilter::sessionKey() => ['search' => '555-010-4242']])
            ->get('/patients')
            ->assertInertia(fn (Assert $page) => $page
                ->has('patients.data', 1)
                ->where('patients.data.0.full_name', 'Jane Phone')
                ->where('patients.data.0.phone', '(555) 010-4242'));
    }

    public function test_it_filters_by_status_and_date_of_birth(): void
    {
        Patient::factory()->active()->create(['first_name' => 'Ann', 'last_name' => 'Active', 'date_of_birth' => '1980-05-01']);
        Patient::factory()->inactive()->create(['first_name' => 'Ian', 'last_name' => 'Inactive', 'date_of_birth' => '1980-05-01']);
        Patient::factory()->active()->create(['first_name' => 'Bob', 'last_name' => 'Other', 'date_of_birth' => '1990-01-01']);

        $this->withSession([PatientFilter::sessionKey() => ['status' => 'active', 'date_of_birth' => '1980-05-01']])
            ->get('/patients')
            ->assertInertia(fn (Assert $page) => $page
                ->has('patients.data', 1)
                ->where('patients.data.0.full_name', 'Ann Active'));
    }

    public function test_submitting_empty_fields_clears_the_filters(): void
    {
        Patient::factory()->create(['first_name' => 'Jane', 'last_name' => 'Doe']);

        $this->withSession([PatientFilter::sessionKey() => ['search' => 'nobody']])
            ->post('/patients/filter', ['search' => '', 'status' => '', 'date_of_birth' => '']);

        $this->get('/patients')->assertInertia(fn (Assert $page) => $page
            ->where('filters', [])
            ->has('patients.data', 1));
    }

    public function test_invalid_filter_values_are_rejected(): void
    {
        $this->from('/patients')
            ->post('/patients/filter', ['status' => 'not-a-status'])
            ->assertRedirect('/patients')
            ->assertSessionHasErrors('status');
    }

    public function test_no_rows_with_active_filters_is_reported_as_filtered(): void
    {
        Patient::factory()->create();

        $this->withSession([PatientFilter::sessionKey() => ['search' => 'zzzz-no-match']])
            ->get('/patients')
            ->assertInertia(fn (Assert $page) => $page
                ->has('patients.data', 0)
                ->where('filters.search', 'zzzz-no-match'));
    }

    public function test_index_pages_load_200_rows_by_default(): void
    {
        $this->assertSame(200, config('ui.index.per_page'));
    }

    public function test_first_page_shows_one_batch_and_points_to_the_next(): void
    {
        config(['ui.index.per_page' => 2]);
        Patient::factory(5)->create();

        $response = $this->get('/patients')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('patients.data', 2)
                ->where('total', 5));

        $this->assertSame(2, $response->viewData('page')['scrollProps']['patients']['nextPage']);
    }

    public function test_infinite_scroll_loads_only_the_next_rows(): void
    {
        config(['ui.index.per_page' => 2]);
        Patient::factory()->create(['first_name' => 'Amy', 'last_name' => 'Adams']);
        Patient::factory()->create(['first_name' => 'Ben', 'last_name' => 'Baker']);
        Patient::factory()->create(['first_name' => 'Cal', 'last_name' => 'Clark']);

        $this->get('/patients?page=2')->assertInertia(fn (Assert $page) => $page
            ->reloadOnly('patients', fn (Assert $reload) => $reload
                ->has('patients.data', 1)
                ->where('patients.data.0.full_name', 'Cal Clark')
                ->missing('total')));
    }

    public function test_infinite_scroll_respects_the_remembered_filters(): void
    {
        config(['ui.index.per_page' => 1]);
        Patient::factory()->create(['first_name' => 'Jane', 'last_name' => 'Able']);
        Patient::factory()->create(['first_name' => 'Jane', 'last_name' => 'Baker']);
        Patient::factory()->create(['first_name' => 'Zed', 'last_name' => 'Zulu']);

        $response = $this->withSession([PatientFilter::sessionKey() => ['search' => 'jane']])
            ->get('/patients?page=2')
            ->assertInertia(fn (Assert $page) => $page
                ->has('patients.data', 1)
                ->where('patients.data.0.full_name', 'Jane Baker'));

        $this->assertNull($response->viewData('page')['scrollProps']['patients']['nextPage']);
    }

    public function test_rows_carry_only_the_fields_the_table_shows(): void
    {
        Patient::factory()->create();

        $this->get('/patients')->assertInertia(fn (Assert $page) => $page
            ->has('patients.data.0', fn (Assert $row) => $row
                ->hasAll(['ulid', 'full_name', 'initials', 'mrn', 'date_of_birth', 'age', 'phone', 'status', 'last_session', 'next_session', 'together'])
                ->missing('id')
                ->missing('organization_id')));
    }

    public function test_each_row_shows_the_last_session_held_and_the_next_one_booked(): void
    {
        $patient = Patient::factory()->create();
        $at = fn (string $when, AppointmentStatus $status) => Appointment::factory()->create([
            'organization_id' => $patient->organization_id, 'patient_id' => $patient->id, 'status' => $status,
            'starts_at' => CarbonImmutable::parse($when), 'ends_at' => CarbonImmutable::parse($when)->addHour(),
            'completed_at' => $status === AppointmentStatus::Completed ? CarbonImmutable::parse($when)->addHour() : null,
            'cancelled_at' => $status === AppointmentStatus::Cancelled ? now() : null,
        ]);
        $at('-20 days', AppointmentStatus::Completed);
        $at('-6 days', AppointmentStatus::Completed);
        $at('-3 days', AppointmentStatus::NoShow);          // not held: not their last session
        $at('+9 days', AppointmentStatus::Confirmed);
        $at('+2 days', AppointmentStatus::Cancelled);       // not coming: not their next

        $this->get('/patients')->assertInertia(fn (Assert $page) => $page
            ->where('patients.data.0.last_session.ago', '6 days ago')
            ->where('patients.data.0.next_session.ago', fn ($ago) => str_starts_with($ago, '1 week from now') || str_starts_with($ago, '8 days')));
    }

    public function test_status_enum_drives_the_badge(): void
    {
        Patient::factory()->deceased()->create();

        $this->get('/patients')->assertInertia(fn (Assert $page) => $page
            ->where('patients.data.0.status', ['value' => 'deceased', 'label' => 'Deceased', 'color' => 'secondary']));
    }
}
