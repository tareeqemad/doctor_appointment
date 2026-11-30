<?php

namespace Tests\Feature;

use App\Actions\Settings\InstallDefaultConstants;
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
        $this->withSession(['organization_id' => $this->clinic->id]);
    }

    public function test_it_shows_the_lists_and_the_values_of_the_chosen_list(): void
    {
        $this->get('/settings/constants?list=languages')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Constants')
                ->has('lists', count(InstallDefaultConstants::DEFAULTS))
                ->where('selected.code', 'languages')
                ->where('values.0', ['code' => 'en', 'name' => 'English', 'is_active' => true]));
    }

    public function test_it_opens_the_first_list_when_none_is_chosen(): void
    {
        $this->get('/settings/constants')->assertInertia(fn (Assert $page) => $page
            ->where('selected.code', 'address_types'));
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
