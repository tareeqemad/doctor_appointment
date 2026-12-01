<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\TaskType;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\LocationClosure;
use App\Models\LocationHour;
use App\Models\Organization;
use App\Models\Provider;
use App\Models\ProviderAbsence;
use App\Models\Task;
use App\Services\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Office hours, the clinic's closures and providers' time off, and the visits booked on them. */
class TimeOffTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-11-19 20:00', 'UTC'));   // Friday 3 PM in New York
        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind', 'timezone' => 'America/New_York']);
        $this->signInToClinic($this->clinic);
        $this->location = Location::factory()->for($this->clinic)->create(['timezone' => 'America/New_York', 'name' => 'Main office']);   // Mon–Fri 9 to 5
    }

    private function at(string $local): CarbonImmutable
    {
        return CarbonImmutable::parse($local, 'America/New_York');
    }

    public function test_working_hours_skip_evenings_weekends_and_closures(): void
    {
        $clock = app(BusinessClock::class);

        $this->assertTrue($clock->addWorkingHours(now(), 8, $this->location)->equalTo($this->at('2027-11-22 15:00')));   // Friday 3 PM + a working day: Monday 3 PM
        $this->assertTrue($clock->addWorkingHours($this->at('2027-11-20 11:00'), 8, $this->location)->equalTo($this->at('2027-11-22 17:00')));   // asked on Saturday: all of Monday

        LocationClosure::create(['organization_id' => $this->clinic->id, 'name' => 'Staff training', 'starts_on' => '2027-11-22', 'ends_on' => '2027-11-22']);
        $this->assertTrue($clock->addWorkingHours(now(), 8, $this->location)->equalTo($this->at('2027-11-23 15:00')));   // Monday closed: Tuesday
        $this->assertFalse($clock->isOpen($this->at('2027-11-22 10:00'), $this->location));
        $this->assertTrue($clock->isOpen($this->at('2027-11-23 10:00'), $this->location));
    }

    public function test_each_location_keeps_its_own_office_hours(): void
    {
        $week = collect(range(0, 6))->map(fn (int $day) => ['day' => $day, 'open' => in_array($day, [2, 3, 4, 6], true), 'opens' => '10:00', 'closes' => $day === 6 ? '14:00' : '19:00']);

        $this->put("/settings/locations/{$this->location->ulid}", [...$this->location->only('name', 'timezone'), 'is_active' => true, 'hours' => $week->all()])->assertSessionHasNoErrors();

        $this->assertSame([2, 3, 4, 6], LocationHour::where('location_id', $this->location->id)->orderBy('day_of_week')->pluck('day_of_week')->all());
        $this->get('/settings/locations')->assertInertia(fn (Assert $page) => $page->where('locations.data.0.hours_label', 'Tue–Thu 10 AM–7 PM, Sat 10 AM–2 PM'));

        $closesFirst = $week->replace([2 => ['day' => 2, 'open' => true, 'opens' => '18:00', 'closes' => '09:00']]);
        $this->put("/settings/locations/{$this->location->ulid}", [...$this->location->only('name', 'timezone'), 'is_active' => true, 'hours' => $closesFirst->all()])->assertSessionHasErrors('hours.2.closes');
    }

    public function test_a_clinic_picks_the_holidays_it_closes(): void
    {
        $this->get('/time-off')->assertInertia(fn (Assert $page) => $page
            ->component('time-off/Index')
            ->where('holidays.2027', fn ($days) => collect($days)->contains(fn ($day) => $day['key'] === 'thanksgiving' && $day['date'] === '2027-11-25' && ! $day['added'])));

        $this->post('/time-off/holidays', ['year' => 2027, 'holidays' => ['thanksgiving', 'after_thanksgiving']])->assertSessionHas('success', '2 holidays added.');
        $this->post('/time-off/holidays', ['year' => 2027, 'holidays' => ['thanksgiving']])->assertSessionHas('success', '0 holidays added.');   // already closed

        $this->assertSame(['2027-11-25', '2027-11-26'], LocationClosure::orderBy('starts_on')->get()->map(fn ($closure) => $closure->starts_on->toDateString())->all());
        $this->post('/time-off/holidays', ['year' => 2027, 'holidays' => ['not_a_holiday']])->assertSessionHasErrors('holidays.0');
    }

    public function test_from_october_next_years_holidays_are_offered_as_this_years(): void
    {
        $this->post('/time-off/holidays', ['year' => 2027, 'holidays' => ['thanksgiving', 'christmas']]);
        $this->get('/time-off')->assertInertia(fn (Assert $page) => $page->where('rollover', ['year' => 2028, 'holidays' => ['thanksgiving', 'christmas']]));

        $this->post('/time-off/holidays', ['year' => 2028, 'holidays' => ['thanksgiving']]);   // next year started
        $this->get('/time-off')->assertInertia(fn (Assert $page) => $page->where('rollover', null));
    }

    public function test_part_of_a_day_off_is_kept_in_the_clinics_time(): void
    {
        $provider = Provider::factory()->for($this->clinic)->create();

        $this->post('/time-off/absences', ['provider' => $provider->ulid, 'starts_on' => '2027-11-23', 'ends_on' => '2027-11-23', 'all_day' => false, 'from' => '13:00', 'until' => '12:00'])->assertSessionHasErrors('until');
        $this->post('/time-off/absences', ['provider' => $provider->ulid, 'starts_on' => '2027-11-23', 'ends_on' => '2027-11-23', 'all_day' => false, 'from' => '13:00', 'until' => '17:00'])->assertSessionHasNoErrors();

        $absence = ProviderAbsence::sole();
        $this->assertTrue($absence->starts_at->equalTo($this->at('2027-11-23 13:00')));
        $this->assertTrue($absence->ends_at->equalTo($this->at('2027-11-23 17:00')));
        $this->get('/time-off')->assertInertia(fn (Assert $page) => $page->where('absences.0.when', 'Tue, Nov 23 1:00 PM – 5:00 PM')->where('absences.0.all_day', false));
    }

    public function test_a_providers_time_off_is_in_the_time_where_they_work(): void
    {
        $denver = Location::factory()->for($this->clinic)->create(['timezone' => 'America/Denver']);
        $provider = Provider::factory()->for($this->clinic)->create();
        $provider->locations()->attach($denver->id, ['organization_id' => $this->clinic->id]);   // the clinic is in New York

        $this->post('/time-off/absences', ['provider' => $provider->ulid, 'starts_on' => '2027-11-23', 'ends_on' => '2027-11-23', 'all_day' => false, 'from' => '13:00', 'until' => '17:00'])->assertSessionHasNoErrors();

        $this->assertTrue(ProviderAbsence::sole()->starts_at->equalTo(CarbonImmutable::parse('2027-11-23 13:00', 'America/Denver')));
        $this->get('/time-off')->assertInertia(fn (Assert $page) => $page->where('absences.0.when', 'Tue, Nov 23 1:00 PM – 5:00 PM'));
    }

    public function test_visits_booked_on_time_off_are_listed_and_handed_to_the_front_desk_to_move(): void
    {
        $provider = Provider::factory()->for($this->clinic)->create(['first_name' => 'Dana', 'last_name' => 'Hart']);
        $visit = Appointment::factory()->create([
            'organization_id' => $this->clinic->id, 'provider_id' => $provider->id, 'location_id' => $this->location->id, 'status' => AppointmentStatus::Confirmed,
            'starts_at' => $this->at('2027-11-24 10:00')->utc(), 'ends_at' => $this->at('2027-11-24 10:50')->utc(),
        ]);

        $this->post('/time-off/absences', ['provider' => $provider->ulid, 'starts_on' => '2027-11-24', 'ends_on' => '2027-11-26', 'all_day' => true, 'reason' => 'Vacation'])->assertSessionHasNoErrors();
        $this->assertSame(AppointmentStatus::Confirmed, $visit->fresh()->status);   // time off never cancels a visit

        $this->get('/time-off')->assertInertia(fn (Assert $page) => $page
            ->has('visits', 1)
            ->where('visits.0.ulid', $visit->ulid)
            ->where('visits.0.why', 'Dana Hart is off')
            ->where('visits.0.asked', false));

        $this->post('/time-off/move-visits')->assertSessionHas('success', 'One visit is in the inbox to move.');
        $task = Task::where('task_type', TaskType::Callback)->sole();
        $this->assertSame($visit->id, $task->appointment_id);
        $this->assertStringStartsWith('Move their visit Wed, Nov 24 10:00 AM: Dana Hart is off', $task->title);

        $this->get('/time-off')->assertInertia(fn (Assert $page) => $page->where('visits.0.asked', true));
        $this->post('/time-off/move-visits')->assertSessionHas('success', '0 visits are in the inbox to move (Call back).');   // never twice
    }
}
