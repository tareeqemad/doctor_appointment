<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LocationSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Organization::factory()->create();
        $this->signInToClinic($this->clinic);
    }

    private function validLocation(array $overrides = []): array
    {
        return [
            'name' => 'Northside',
            'phone' => '(555) 010-1234',
            'address_line1' => '12 Main St',
            'city' => 'Springfield',
            'state' => 'IL',
            'postal_code' => '62701',
            'timezone' => 'America/Chicago',
            ...$overrides,
        ];
    }

    public function test_it_lists_only_this_clinics_locations(): void
    {
        Location::factory()->for($this->clinic)->create(['name' => 'Main office']);
        Location::factory()->for(Organization::factory())->create(['name' => 'Elsewhere']);

        $this->get('/settings/locations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Locations')
                ->has('locations.data', 1)
                ->where('locations.data.0.name', 'Main office'));
    }

    public function test_adding_a_location_stores_the_phone_in_e164(): void
    {
        $this->post('/settings/locations', $this->validLocation())->assertSessionHasNoErrors();

        $location = Location::firstWhere('name', 'Northside');
        $this->assertSame($this->clinic->id, $location->organization_id);
        $this->assertSame('+15550101234', $location->phone);
        $this->assertTrue($location->is_active);
    }

    public function test_names_are_unique_within_a_clinic_and_fields_are_checked(): void
    {
        Location::factory()->for($this->clinic)->create(['name' => 'Northside']);

        $this->post('/settings/locations', $this->validLocation(['phone' => '123', 'postal_code' => 'abc', 'state' => 'ZZ']))
            ->assertSessionHasErrors(['name', 'phone', 'postal_code', 'state']);
    }

    public function test_the_only_open_location_cannot_be_closed(): void
    {
        $only = Location::factory()->for($this->clinic)->create();

        $this->put("/settings/locations/{$only->ulid}", $this->validLocation(['is_active' => false]))
            ->assertSessionHasErrors('is_active');
        $this->assertTrue($only->fresh()->is_active);

        Location::factory()->for($this->clinic)->create();
        $this->put("/settings/locations/{$only->ulid}", $this->validLocation(['is_active' => false]))
            ->assertSessionHasNoErrors();
        $this->assertFalse($only->fresh()->is_active);
    }

    public function test_another_clinics_location_cannot_be_edited(): void
    {
        $theirs = Location::factory()->for(Organization::factory())->create();

        $this->put("/settings/locations/{$theirs->ulid}", $this->validLocation())->assertNotFound();
    }

    public function test_staff_without_settings_permission_cannot_open_it(): void
    {
        $this->signInToClinic($this->clinic, 'front_desk');

        $this->get('/settings/locations')->assertForbidden();
    }

    public function test_the_filter_finds_a_location_by_city(): void
    {
        Location::factory()->for($this->clinic)->create(['name' => 'A', 'city' => 'Springfield']);
        Location::factory()->for($this->clinic)->create(['name' => 'B', 'city' => 'Shelbyville']);

        $this->post('/settings/locations/filter', ['search' => 'spring'])->assertRedirect('/settings/locations');
        $this->get('/settings/locations')->assertInertia(fn (Assert $page) => $page->has('locations.data', 1)->where('locations.data.0.name', 'A'));
    }
}
