<?php

namespace Tests\Feature;

use App\Enums\Actor;
use App\Enums\AppointmentCategory;
use App\Enums\BlockType;
use App\Enums\NewPatientPolicy;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\LocationClosure;
use App\Models\Organization;
use App\Models\Provider;
use App\Models\ProviderAbsence;
use App\Models\ScheduleTemplate;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/** When a visit type can be booked (AvailabilityService), for clinics in any US time zone. */
class AvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private Provider $provider;

    private AppointmentType $followUp;

    protected function setUp(): void
    {
        parent::setUp();

        // Monday, March 1, 2027, 6:00 UTC: early morning in every US zone.
        $this->travelTo(CarbonImmutable::parse('2027-03-01 06:00', 'UTC'));

        $this->clinic = Organization::factory()->create();
        $this->signInToClinic($this->clinic);
        $this->provider = Provider::factory()->for($this->clinic)->create();
        $this->followUp = $this->type(AppointmentCategory::FollowUp);
    }

    private function type(AppointmentCategory $category, array $attributes = []): AppointmentType
    {
        $type = AppointmentType::factory()->for($this->clinic)->create(['category' => $category, 'default_duration_minutes' => 30, ...$attributes]);
        $type->providers()->attach($this->provider->id, ['organization_id' => $this->clinic->id]);

        return $type->fresh(); // with the database's defaults (booking window, active)
    }

    /** A location in this zone where the provider works Monday to Friday with the given blocks. */
    private function workAt(string $timezone, array $blocks = [['08:00', '12:00', BlockType::Open]], array $template = []): Location
    {
        $location = Location::factory()->for($this->clinic)->create(['timezone' => $timezone]);
        $this->provider->locations()->attach($location->id, ['organization_id' => $this->clinic->id]);

        $week = ScheduleTemplate::factory()->create([
            'organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $location->id,
            'starts_on' => '2027-02-28', ...$template,
        ]);
        foreach (range(1, 5) as $day) {
            foreach ($blocks as $block) {
                [$start, $end, $type, $extra] = $block + [3 => []];
                $week->blocks()->create(['organization_id' => $this->clinic->id, 'day_of_week' => $day, 'start_time' => $start, 'end_time' => $end, 'block_type' => $type, ...$extra]);
            }
        }

        return $location;
    }

    /** @return list<string> slot starts as local "Y-m-d H:i" in the zone */
    private function starts(Collection $slots, string $timezone): array
    {
        return $slots->map(fn (array $slot) => $slot['starts_at']->setTimezone($timezone)->format('Y-m-d H:i'))->all();
    }

    private function slotsOn(string $date, string $timezone, Actor $bookedBy = Actor::Staff, ?AppointmentType $type = null): Collection
    {
        $day = CarbonImmutable::parse($date, $timezone);

        return app(AvailabilityService::class)->slots($type ?? $this->followUp, $day->startOfDay(), $day->endOfDay(), $bookedBy);
    }

    public function test_the_morning_is_offered_in_15_minute_steps_in_local_time(): void
    {
        $this->workAt('America/Chicago');

        $starts = $this->starts($this->slotsOn('2027-03-02', 'America/Chicago'), 'America/Chicago');

        $this->assertCount(15, $starts); // 8:00 … 11:30
        $this->assertSame('2027-03-02 08:00', $starts[0]);
        $this->assertSame('2027-03-02 11:30', end($starts));
    }

    public function test_daylight_saving_moves_utc_but_not_the_clinics_hours(): void
    {
        $this->workAt('America/New_York');

        // Before (EST, UTC-5) and after (EDT, UTC-4) the change on Sunday, March 14, 2027.
        $this->assertSame('13:00', $this->slotsOn('2027-03-12', 'America/New_York')->first()['starts_at']->format('H:i'));
        $this->assertSame('12:00', $this->slotsOn('2027-03-15', 'America/New_York')->first()['starts_at']->format('H:i'));
    }

    public function test_arizona_has_no_daylight_saving_and_hawaii_is_ten_hours_behind(): void
    {
        $this->workAt('America/Phoenix');
        $this->assertSame('15:00', $this->slotsOn('2027-03-12', 'America/Phoenix')->first()['starts_at']->format('H:i'));
        $this->assertSame('15:00', $this->slotsOn('2027-03-15', 'America/Phoenix')->first()['starts_at']->format('H:i'));

        $this->provider->locations()->detach();
        ScheduleTemplate::query()->delete();
        $this->workAt('Pacific/Honolulu');
        $this->assertSame('18:00', $this->slotsOn('2027-03-15', 'Pacific/Honolulu')->first()['starts_at']->format('H:i'));
    }

    public function test_a_booked_visit_and_its_buffers_take_the_time(): void
    {
        $location = $this->workAt('America/Denver');
        Appointment::factory()->create([
            'organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $location->id,
            'appointment_type_id' => $this->followUp->id,
            'starts_at' => CarbonImmutable::parse('2027-03-02 09:00', 'America/Denver')->utc(),
            'ends_at' => CarbonImmutable::parse('2027-03-02 09:30', 'America/Denver')->utc(),
            'buffer_after_minutes' => 10,
        ]);

        $starts = $this->starts($this->slotsOn('2027-03-02', 'America/Denver'), 'America/Denver');

        $this->assertContains('2027-03-02 08:30', $starts);   // ends as the visit starts
        $this->assertNotContains('2027-03-02 08:45', $starts);
        $this->assertNotContains('2027-03-02 09:30', $starts); // inside the 10-minute buffer
        $this->assertContains('2027-03-02 09:45', $starts);
    }

    public function test_a_second_seat_stays_open_when_the_block_takes_two_at_once(): void
    {
        $location = $this->workAt('America/Denver', [['08:00', '12:00', BlockType::Open, ['max_concurrent' => 2]]]);
        Appointment::factory()->create([
            'organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $location->id,
            'appointment_type_id' => $this->followUp->id,
            'starts_at' => CarbonImmutable::parse('2027-03-02 09:00', 'America/Denver')->utc(),
            'ends_at' => CarbonImmutable::parse('2027-03-02 09:30', 'America/Denver')->utc(),
        ]);

        $nine = $this->slotsOn('2027-03-02', 'America/Denver')->first(fn ($slot) => $slot['starts_at']->setTimezone('America/Denver')->format('H:i') === '09:00');

        $this->assertSame(2, $nine['concurrency_slot']);
    }

    public function test_lunch_is_never_offered_and_reserved_time_only_to_its_categories(): void
    {
        $this->workAt('America/Los_Angeles', [
            ['08:00', '09:00', BlockType::Reserved, ['appointment_categories' => [AppointmentCategory::NewPatient]]],
            ['12:00', '13:00', BlockType::NonBookable, ['label' => 'Lunch']],
        ]);
        $newPatient = $this->type(AppointmentCategory::NewPatient);

        $this->assertCount(0, $this->slotsOn('2027-03-02', 'America/Los_Angeles'));
        $this->assertSame(['2027-03-02 08:00', '2027-03-02 08:15', '2027-03-02 08:30'], $this->starts($this->slotsOn('2027-03-02', 'America/Los_Angeles', type: $newPatient), 'America/Los_Angeles'));

        $this->provider->update(['new_patient_policy' => NewPatientPolicy::Closed]);
        $this->assertCount(0, $this->slotsOn('2027-03-02', 'America/Los_Angeles', type: $newPatient));
    }

    public function test_pulse_needs_the_types_notice_and_blocks_it_may_book(): void
    {
        $this->workAt('America/New_York', [
            ['08:00', '10:00', BlockType::Open],
            ['10:00', '12:00', BlockType::Open, ['can_agent_book' => false]],
        ]);
        $this->followUp->update(['min_notice_minutes' => 24 * 60]);

        // Now is 1:00 AM in New York on Monday: Tuesday is under 24 hours away until its 1:00 AM.
        $this->assertCount(14, $this->slotsOn('2027-03-02', 'America/New_York')); // a visit never straddles two blocks
        $this->assertCount(7, $this->slotsOn('2027-03-02', 'America/New_York', Actor::Agent));
        $this->assertCount(0, $this->slotsOn('2027-03-01', 'America/New_York', Actor::Agent));
        $this->assertCount(0, $this->slotsOn('2027-03-02', 'America/New_York', Actor::PatientLink)); // online booking is off by default
    }

    public function test_time_off_and_clinic_closures_remove_the_time(): void
    {
        $location = $this->workAt('America/Chicago');
        ProviderAbsence::create([
            'organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id,
            'starts_at' => CarbonImmutable::parse('2027-03-02 10:00', 'America/Chicago')->utc(),
            'ends_at' => CarbonImmutable::parse('2027-03-02 12:00', 'America/Chicago')->utc(),
        ]);
        LocationClosure::create(['organization_id' => $this->clinic->id, 'location_id' => $location->id, 'name' => 'Staff training', 'starts_on' => '2027-03-03', 'ends_on' => '2027-03-03']);

        $this->assertSame('2027-03-02 09:30', last($this->starts($this->slotsOn('2027-03-02', 'America/Chicago'), 'America/Chicago')));
        $this->assertCount(0, $this->slotsOn('2027-03-03', 'America/Chicago'));
    }

    public function test_an_every_other_week_schedule_skips_the_off_weeks(): void
    {
        $this->workAt('America/Chicago', template: ['repeat_every_weeks' => 2]);

        $this->assertNotEmpty($this->slotsOn('2027-03-02', 'America/Chicago'));
        $this->assertEmpty($this->slotsOn('2027-03-09', 'America/Chicago'));
        $this->assertNotEmpty($this->slotsOn('2027-03-16', 'America/Chicago')); // across the DST change
    }

    public function test_a_retired_type_or_inactive_provider_has_no_times(): void
    {
        $this->workAt('America/Chicago');

        $this->provider->update(['is_active' => false]);
        $this->assertEmpty($this->slotsOn('2027-03-02', 'America/Chicago'));

        $this->provider->update(['is_active' => true]);
        $this->followUp->update(['is_active' => false]);
        $this->assertEmpty($this->slotsOn('2027-03-02', 'America/Chicago'));
    }
}
