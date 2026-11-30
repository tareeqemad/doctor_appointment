<?php

namespace Tests\Feature;

use App\Enums\PatientStatus;
use App\Filters\PatientFilter;
use App\Models\Patient;
use App\Models\PatientPhone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PatientIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_patients(): void
    {
        Patient::factory()->create(['first_name' => 'Jane', 'last_name' => 'Doe']);

        $this->get('/patients')
            ->assertOk()
            ->assertSee('Jane Doe')
            ->assertSee('Showing');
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
            ->assertSee('Jane Smith')
            ->assertDontSee('Jane Brown');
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
            ->assertSee('Jane Phone')
            ->assertSee('(555) 010-4242')
            ->assertDontSee('Other Person');
    }

    public function test_it_filters_by_status_and_date_of_birth(): void
    {
        Patient::factory()->active()->create(['first_name' => 'Ann', 'last_name' => 'Active', 'date_of_birth' => '1980-05-01']);
        Patient::factory()->inactive()->create(['first_name' => 'Ian', 'last_name' => 'Inactive', 'date_of_birth' => '1980-05-01']);
        Patient::factory()->active()->create(['first_name' => 'Bob', 'last_name' => 'Other', 'date_of_birth' => '1990-01-01']);

        $this->withSession([PatientFilter::sessionKey() => ['status' => 'active', 'date_of_birth' => '1980-05-01']])
            ->get('/patients')
            ->assertSee('Ann Active')
            ->assertDontSee('Ian Inactive')
            ->assertDontSee('Bob Other');
    }

    public function test_submitting_empty_fields_clears_the_filters(): void
    {
        Patient::factory()->create(['first_name' => 'Jane', 'last_name' => 'Doe']);

        $this->withSession([PatientFilter::sessionKey() => ['search' => 'nobody']])
            ->post('/patients/filter', ['search' => '', 'status' => '', 'date_of_birth' => '']);

        $this->get('/patients')->assertSee('Jane Doe');
    }

    public function test_invalid_filter_values_are_rejected(): void
    {
        $this->from('/patients')
            ->post('/patients/filter', ['status' => 'not-a-status'])
            ->assertRedirect('/patients')
            ->assertSessionHasErrors('status');
    }

    public function test_empty_state_offers_to_clear_filters_when_nothing_matches(): void
    {
        Patient::factory()->create();

        $this->withSession([PatientFilter::sessionKey() => ['search' => 'zzzz-no-match']])
            ->get('/patients')
            ->assertSee('No results match your filters.');
    }

    public function test_empty_state_explains_first_step_when_there_are_no_patients(): void
    {
        $this->get('/patients')
            ->assertSee('No patients yet.')
            ->assertDontSee('No results match your filters.');
    }

    public function test_index_pages_load_200_rows_by_default(): void
    {
        $this->assertSame(200, config('ui.index.per_page'));
    }

    public function test_first_page_shows_one_batch_and_a_scroll_sentinel(): void
    {
        config(['ui.index.per_page' => 2]);
        Patient::factory(5)->create();

        $this->get('/patients')
            ->assertOk()
            ->assertSee('data-load-more', false)
            ->assertSee('/patients?page=2', false)
            ->assertSeeInOrder(['Showing', '2', 'of', '5', 'patients']);
    }

    public function test_infinite_scroll_gets_the_next_rows_as_json(): void
    {
        config(['ui.index.per_page' => 2]);
        Patient::factory()->create(['first_name' => 'Amy', 'last_name' => 'Adams']);
        Patient::factory()->create(['first_name' => 'Ben', 'last_name' => 'Baker']);
        Patient::factory()->create(['first_name' => 'Cal', 'last_name' => 'Clark']);

        $this->getJson('/patients?page=2')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('next', null)
            ->assertJson(fn ($json) => $json
                ->where('html', fn ($html) => str_contains($html, 'Cal Clark') && ! str_contains($html, 'Amy Adams'))
                ->etc());
    }

    public function test_infinite_scroll_respects_the_remembered_filters(): void
    {
        config(['ui.index.per_page' => 1]);
        Patient::factory()->create(['first_name' => 'Jane', 'last_name' => 'Able']);
        Patient::factory()->create(['first_name' => 'Jane', 'last_name' => 'Baker']);
        Patient::factory()->create(['first_name' => 'Zed', 'last_name' => 'Zulu']);

        $this->withSession([PatientFilter::sessionKey() => ['search' => 'jane']])
            ->getJson('/patients?page=2')
            ->assertJsonPath('next', null)
            ->assertJson(fn ($json) => $json
                ->where('html', fn ($html) => str_contains($html, 'Jane Baker') && ! str_contains($html, 'Zed Zulu'))
                ->etc());
    }

    public function test_status_enum_drives_the_badge(): void
    {
        Patient::factory()->create(['status' => PatientStatus::Deceased]);

        $this->get('/patients')->assertSee('Deceased');
    }
}
