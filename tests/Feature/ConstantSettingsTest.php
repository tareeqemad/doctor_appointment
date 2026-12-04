<?php

namespace Tests\Feature;

use App\Actions\Settings\InstallDefaultConstants;
use App\Filters\ConstantFilter;
use App\Models\ConstantDetail;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ConstantSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Organization::factory()->create();
        (new InstallDefaultConstants)->handle($this->clinic);
        $this->signInToClinic($this->clinic);
    }

    public function test_it_shows_every_list_with_this_clinics_values_in_order(): void
    {
        $this->get('/settings/constants')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Constants')
                ->has('lists.data', count(InstallDefaultConstants::DEFAULTS))
                ->where('total', count(InstallDefaultConstants::DEFAULTS))
                ->where('lists.data.5.code', 'languages')
                ->has('lists.data.5.values', 9)
                ->where('lists.data.5.values.0', ['code' => 'en', 'name' => 'English', 'is_active' => true]));
    }

    public function test_values_of_another_clinic_are_not_shown(): void
    {
        $otherClinic = Organization::factory()->create();
        (new InstallDefaultConstants)->handle($otherClinic);

        $this->get('/settings/constants')->assertInertia(fn (Assert $page) => $page
            ->has('lists.data.0.values', 3));
    }

    public function test_search_finds_a_list_by_the_name_of_one_of_its_values(): void
    {
        $this->post('/settings/constants/filter', ['search' => 'spanish'])
            ->assertRedirect('/settings/constants');

        $this->get('/settings/constants')->assertInertia(fn (Assert $page) => $page
            ->has('lists.data', 1)
            ->where('lists.data.0.code', 'languages')
            ->where('filters.search', 'spanish'));
    }

    public function test_the_values_filter_shows_lists_with_turned_off_values(): void
    {
        ConstantDetail::where('code', 'weather')->update(['is_active' => false]);

        $this->withSession([ConstantFilter::sessionKey() => ['state' => 'turned_off']])
            ->get('/settings/constants')
            ->assertInertia(fn (Assert $page) => $page
                ->has('lists.data', 1)
                ->where('lists.data.0.code', 'cancellation_reasons'));
    }

    public function test_an_unknown_values_filter_is_rejected(): void
    {
        $this->from('/settings/constants')
            ->post('/settings/constants/filter', ['state' => 'nope'])
            ->assertSessionHasErrors('state');
    }

    public function test_adding_a_value_makes_its_code_from_the_name_and_puts_it_last(): void
    {
        $this->post('/settings/constants/cancellation_reasons/values', ['name' => 'Car broke down'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('constant_details', [
            'organization_id' => $this->clinic->id,
            'code' => 'car_broke_down',
            'name' => 'Car broke down',
            'sort_order' => 90,
        ]);
    }

    public function test_a_clinic_adds_a_cpt_code_as_typed(): void
    {
        $this->post('/settings/constants/procedure_codes/values', ['code' => ' h0004 ', 'name' => 'Behavioral health counseling, 15 min'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('constant_details', ['organization_id' => $this->clinic->id, 'code' => 'H0004', 'name' => 'Behavioral health counseling, 15 min']);
    }

    public function test_a_cpt_code_must_look_like_one_and_be_new_to_the_list(): void
    {
        $this->post('/settings/constants/procedure_codes/values', ['code' => 'interactive', 'name' => 'Interactive complexity'])
            ->assertSessionHasErrors(['code' => "This isn't a CPT or HCPCS code, e.g. 90785."]);
        $this->post('/settings/constants/procedure_codes/values', ['code' => '90837', 'name' => 'Long session'])
            ->assertSessionHasErrors(['code' => 'This list already has this code.']);
        $this->post('/settings/constants/procedure_codes/values', ['name' => 'No code'])
            ->assertSessionHasErrors('code');
        $this->post('/settings/constants/cancellation_reasons/values', ['code' => 'X1234', 'name' => 'Flat tire'])
            ->assertSessionHasErrors('code');

        $this->assertSame(17, ConstantDetail::of('procedure_codes')->count());
    }

    public function test_a_list_cannot_have_two_values_with_the_same_name(): void
    {
        $this->post('/settings/constants/cancellation_reasons/values', ['name' => 'Weather'])
            ->assertSessionHasErrors(['name' => 'This list already has a value with this name.']);
    }

    public function test_renaming_keeps_the_code_and_retiring_keeps_the_value(): void
    {
        $this->patch('/settings/constants/cancellation_reasons/values/weather', ['name' => 'Snow storm'])->assertRedirect();
        $this->patch('/settings/constants/cancellation_reasons/values/weather', ['is_active' => false])->assertRedirect();

        $this->assertDatabaseHas('constant_details', ['code' => 'weather', 'name' => 'Snow storm', 'is_active' => false]);
    }

    public function test_moving_a_value_up_swaps_it_with_the_one_above(): void
    {
        $this->post('/settings/constants/phone_types/values/home/move', ['direction' => 'up'])->assertRedirect();

        $this->assertSame(
            ['home', 'mobile', 'work'],
            ConstantDetail::where('organization_id', $this->clinic->id)
                ->whereRelation('constant', 'code', 'phone_types')
                ->orderBy('sort_order')
                ->pluck('code')
                ->all(),
        );
    }

    public function test_another_organizations_values_cannot_be_changed(): void
    {
        $otherClinic = Organization::factory()->create();
        ConstantDetail::factory()->create([
            'organization_id' => $otherClinic->id,
            'constant_id' => ConstantDetail::first()->constant_id,
            'code' => 'only_theirs',
        ]);

        $this->patch('/settings/constants/'.ConstantDetail::first()->constant->code.'/values/only_theirs', ['name' => 'Hacked'])
            ->assertNotFound();
    }
}
