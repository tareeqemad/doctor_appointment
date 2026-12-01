<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Organization;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ScheduleTemplateTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private Provider $provider;

    private Location $main;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Organization::factory()->create();
        $this->signInToClinic($this->clinic);
        $this->main = Location::factory()->for($this->clinic)->create(['name' => 'Main office']);
        $this->provider = Provider::factory()->for($this->clinic)->create(['first_name' => 'Maya', 'last_name' => 'Rivera']);
        $this->provider->locations()->attach($this->main->id, ['organization_id' => $this->clinic->id]);
    }

    private function block(int $day, string $start, string $end, string $type = 'open', array $extra = []): array
    {
        return ['day_of_week' => $day, 'start_time' => $start, 'end_time' => $end, 'block_type' => $type, 'can_agent_book' => true, ...$extra];
    }

    private function validWeek(array $overrides = []): array
    {
        return [
            'provider' => $this->provider->ulid,
            'location' => $this->main->ulid,
            'name' => 'Regular week',
            'starts_on' => '2027-01-04',
            'ends_on' => null,
            'repeat_every_weeks' => 1,
            'blocks' => [
                $this->block(1, '08:00', '12:00'),
                $this->block(1, '12:00', '13:00', 'non_bookable', ['label' => 'Lunch']),
                $this->block(1, '13:00', '17:00', 'reserved', ['appointment_categories' => ['new_patient']]),
            ],
            ...$overrides,
        ];
    }

    public function test_adding_a_week_saves_its_blocks_and_lists_the_bookable_hours(): void
    {
        $this->post('/schedules', $this->validWeek())->assertSessionHasNoErrors();

        $template = ScheduleTemplate::sole();
        $this->assertCount(3, $template->blocks);
        $this->assertSame(['new_patient'], $template->blocks->last()->appointment_categories->map->value->all());

        $this->get('/schedules')->assertInertia(fn (Assert $page) => $page
            ->component('schedules/Index')
            ->has('templates.data', 1)
            ->where('templates.data.0.bookable_hours', 8)
            ->where('templates.data.0.working_days', [1])
            ->where('templates.data.0.provider.name', 'Maya Rivera, '.$this->provider->credential_suffix));
    }

    public function test_hours_that_overlap_or_run_backwards_are_refused(): void
    {
        $this->post('/schedules', $this->validWeek(['blocks' => [$this->block(2, '09:00', '12:00'), $this->block(2, '11:00', '14:00')]]))
            ->assertSessionHasErrors(['blocks.0.start_time', 'blocks.1.start_time']);
        $this->post('/schedules', $this->validWeek(['blocks' => [$this->block(2, '12:00', '09:00')]]))
            ->assertSessionHasErrors('blocks.0.end_time');
        $this->post('/schedules', $this->validWeek(['blocks' => [$this->block(2, '09:00', '12:00', 'reserved')]]))
            ->assertSessionHasErrors('blocks.0.appointment_categories');

        $this->assertSame(0, ScheduleTemplate::count());
    }

    public function test_a_provider_cannot_be_in_two_places_at_once(): void
    {
        $westside = Location::factory()->for($this->clinic)->create(['name' => 'Westside']);
        $this->provider->locations()->attach($westside->id, ['organization_id' => $this->clinic->id]);
        $this->post('/schedules', $this->validWeek());

        $this->post('/schedules', $this->validWeek(['location' => $westside->ulid, 'blocks' => [$this->block(1, '16:00', '18:00')]]))
            ->assertSessionHasErrors(['blocks.0.start_time' => 'Overlaps Regular week at Main office.']);

        $this->post('/schedules', $this->validWeek(['location' => $westside->ulid, 'blocks' => [$this->block(2, '08:00', '17:00')]]))
            ->assertSessionHasNoErrors();
    }

    public function test_the_location_must_be_one_the_provider_works_at(): void
    {
        $elsewhere = Location::factory()->for($this->clinic)->create();

        $this->post('/schedules', $this->validWeek(['location' => $elsewhere->ulid]))->assertSessionHasErrors('location');
    }

    public function test_editing_replaces_the_week(): void
    {
        $this->post('/schedules', $this->validWeek());
        $template = ScheduleTemplate::sole();

        $this->put("/schedules/{$template->ulid}", $this->validWeek(['blocks' => [$this->block(3, '07:00', '15:00')], 'ends_on' => '2027-06-30']))
            ->assertSessionHasNoErrors();

        $template->refresh();
        $this->assertSame('2027-06-30', $template->ends_on->toDateString());
        $this->assertSame([3], $template->blocks->pluck('day_of_week')->all());
    }

    public function test_another_clinics_schedule_cannot_be_edited(): void
    {
        $theirs = ScheduleTemplate::factory()->create(['organization_id' => Organization::factory()->create()->id]);

        $this->put("/schedules/{$theirs->ulid}", $this->validWeek())->assertNotFound();
    }
}
