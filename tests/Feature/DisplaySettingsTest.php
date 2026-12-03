<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DisplaySettingsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Organization::factory()->create();
        $this->signInToClinic($this->clinic);
    }

    public function test_a_new_clinic_says_patient_and_shows_record_numbers(): void
    {
        $this->get('/patients')
            ->assertSee('All patients')
            ->assertInertia(fn (Assert $page) => $page
                ->where('display.words', ['person' => 'patient', 'people' => 'patients', 'visit' => 'visit', 'visits' => 'visits', 'a_visit' => 'a visit'])
                ->where('display.showMrn', true)
                ->where('figures.0.label', 'Total patients'));
    }

    public function test_a_therapy_practice_says_client_everywhere_and_can_hide_record_numbers(): void
    {
        $version = $this->get('/settings/display')->viewData('page')['props']['version'];
        $this->patch('/settings/display', ['people_term' => 'member', 'visit_term' => 'session', 'show_mrn' => false, 'version' => $version])->assertSessionHasErrors('people_term');
        $this->patch('/settings/display', ['people_term' => 'client', 'visit_term' => 'session', 'show_mrn' => false, 'version' => $version])->assertSessionHas('success');
        $this->assertFalse(OrganizationSettings::for($this->clinic->id)->show_mrn);

        $client = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jane', 'last_name' => 'Doe', 'status' => 'active']);

        $this->get('/patients')
            ->assertSee('All clients')
            ->assertSee('<span class="nav-label">Sessions</span>', false)   // the menu speaks the clinic's words too
            ->assertDontSee('All patients')
            ->assertInertia(fn (Assert $page) => $page
                ->where('display.words.people', 'clients')
                ->where('display.words.visits', 'sessions')
                ->where('display.showMrn', false)
                ->where('figures.0.label', 'Total clients'));
        $this->postJson('/patients/lookup', ['search' => 'jane d'])
            ->assertJsonPath('0.detail', "DOB {$client->date_of_birth->format('m/d/Y')}");   // no MRN beside the name
    }
}
