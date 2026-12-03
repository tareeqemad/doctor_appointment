<?php

namespace Tests\Feature;

use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Provider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProviderManagementTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private Location $main;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Organization::factory()->create();
        (new InstallDefaultConstants)->handle($this->clinic);
        $this->signInToClinic($this->clinic);
        $this->main = Location::factory()->for($this->clinic)->create(['name' => 'Main office']);
    }

    private function validProvider(array $overrides = []): array
    {
        return [
            'first_name' => 'Maya',
            'last_name' => 'Rivera',
            'credential_suffix' => 'MD',
            'discipline' => 'pediatrics',
            'npi' => '1234567893',
            'color' => config('ui.calendar_colors')[0],
            'new_patient_policy' => 'anyone',
            'is_bookable' => true,
            'locations' => [$this->main->ulid],
            ...$overrides,
        ];
    }

    public function test_it_lists_this_clinics_providers_with_their_locations(): void
    {
        Provider::factory()->for($this->clinic)->create(['last_name' => 'Rivera'])->locations()->attach($this->main->id, ['organization_id' => $this->clinic->id]);
        Provider::factory()->for(Organization::factory())->create(['last_name' => 'Elsewhere']);

        $this->get('/providers')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('providers/Index')
                ->has('providers.data', 1)
                ->where('providers.data.0.last_name', 'Rivera')
                ->where('providers.data.0.locations.0.name', 'Main office'));
    }

    public function test_adding_a_provider_links_the_chosen_locations(): void
    {
        $this->post('/providers', $this->validProvider())->assertSessionHasNoErrors();

        $provider = Provider::firstWhere('last_name', 'Rivera');
        $this->assertSame($this->clinic->id, $provider->organization_id);
        $this->assertEquals([$this->main->id], $provider->locations()->pluck('locations.id')->all());
    }

    public function test_a_mistyped_npi_a_location_of_another_clinic_and_no_location_are_refused(): void
    {
        $theirs = Location::factory()->for(Organization::factory())->create();

        $this->post('/providers', $this->validProvider(['npi' => '1234567890', 'locations' => [$theirs->ulid]]))
            ->assertSessionHasErrors(['npi', 'locations.0']);
        $this->post('/providers', $this->validProvider(['locations' => []]))->assertSessionHasErrors('locations');
        $this->assertSame(0, Provider::count());
    }

    public function test_editing_moves_a_provider_between_locations(): void
    {
        $westside = Location::factory()->for($this->clinic)->create();
        $this->post('/providers', $this->validProvider());
        $provider = Provider::firstWhere('last_name', 'Rivera');

        $this->put("/providers/{$provider->ulid}", $this->validProvider(['locations' => [$westside->ulid], 'new_patient_policy' => 'closed']))
            ->assertSessionHasNoErrors();

        $this->assertEquals([$westside->id], $provider->locations()->pluck('locations.id')->all());
        $this->assertSame('closed', $provider->fresh()->new_patient_policy->value);
    }

    public function test_video_room_and_state_licenses_are_saved(): void
    {
        $this->post('/providers', $this->validProvider([
            'telehealth_url' => 'https://doxy.me/dr-rivera',
            'licenses' => [['state' => 'UT', 'license_number' => '12426463-3902', 'expires_on' => '2028-06-30'], ['state' => 'CA']],
        ]))->assertSessionHasNoErrors();

        $provider = Provider::firstWhere('last_name', 'Rivera');
        $this->assertSame('https://doxy.me/dr-rivera', $provider->telehealth_url);
        $this->assertSame(['CA', 'UT'], $provider->licensedStates());

        $this->post('/providers', $this->validProvider(['npi' => null, 'telehealth_url' => 'http://insecure.test', 'licenses' => [['state' => 'UT'], ['state' => 'UT']]]))
            ->assertSessionHasErrors(['telehealth_url', 'licenses.1.state']);
    }

    public function test_a_provider_with_upcoming_visits_stays_active(): void
    {
        $provider = Provider::factory()->for($this->clinic)->create();
        Appointment::factory()->create([
            'organization_id' => $this->clinic->id,
            'provider_id' => $provider->id,
            'location_id' => $this->main->id,
            'status' => AppointmentStatus::Confirmed,
            'starts_at' => now()->addDays(3),
            'ends_at' => now()->addDays(3)->addMinutes(20),
        ]);

        $this->put("/providers/{$provider->ulid}", $this->validProvider(['is_active' => false, 'npi' => null]))
            ->assertSessionHasErrors(['is_active' => '1 upcoming visit with this provider. Move or cancel them first.']);
        $this->assertTrue($provider->fresh()->is_active);
    }

    public function test_staff_without_the_permission_cannot_open_it(): void
    {
        $this->signInToClinic($this->clinic, 'front_desk');

        $this->get('/providers')->assertForbidden();
    }
}
