<?php

namespace Tests\Feature;

use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Enums\BlockType;
use App\Models\Appointment;
use App\Models\AppointmentSeries;
use App\Models\AppointmentType;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Appointments → Calendar: the day grid, booking into open times, and moving a visit along. */
class CalendarTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private Location $location;

    private Provider $provider;

    private AppointmentType $type;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-03-01 06:00', 'UTC')); // Monday, 1:00 AM in New York

        $this->clinic = Organization::factory()->create();
        (new InstallDefaultConstants)->handle($this->clinic);
        $this->signInToClinic($this->clinic);

        $this->location = Location::factory()->for($this->clinic)->create(['timezone' => 'America/New_York']);
        $this->provider = Provider::factory()->for($this->clinic)->create(['first_name' => 'Maya', 'last_name' => 'Rivera']);
        $this->provider->locations()->attach($this->location->id, ['organization_id' => $this->clinic->id]);
        $this->type = AppointmentType::factory()->for($this->clinic)->create(['code' => 'FU', 'default_duration_minutes' => 30, 'buffer_after_minutes' => 0]);
        $this->type->providers()->attach($this->provider->id, ['organization_id' => $this->clinic->id]);

        $week = ScheduleTemplate::factory()->create(['organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id, 'starts_on' => '2027-02-28']);
        foreach (range(1, 5) as $day) {
            $week->blocks()->create(['organization_id' => $this->clinic->id, 'day_of_week' => $day, 'start_time' => '08:00', 'end_time' => '12:00', 'block_type' => BlockType::Open]);
        }

        $this->patient = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jane', 'last_name' => 'Doe', 'status' => 'active']); // the factory's status is random; deceased patients are never offered
    }

    private function nyTime(string $local): string
    {
        return CarbonImmutable::parse($local, 'America/New_York')->toIso8601String();
    }

    private function booking(array $overrides = []): array
    {
        return [
            'patient' => $this->patient->ulid,
            'type' => 'FU',
            'provider' => $this->provider->ulid,
            'location' => $this->location->ulid,
            'starts_at' => $this->nyTime('2027-03-02 09:00'),
            'visit_mode' => 'in_person',
            ...$overrides,
        ];
    }

    public function test_the_day_shows_each_providers_hours_and_visits_in_local_time(): void
    {
        $this->post('/appointments', $this->booking());

        $this->get("/appointments/calendar?date=2027-03-02&location={$this->location->ulid}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('appointments/Calendar')
                ->where('day.label', 'Tuesday, March 2, 2027')
                ->where('view', 'day')
                ->where('columns.0.title', 'Maya Rivera, '.$this->provider->credential_suffix)
                ->where('columns.0.blocks.0', ['start' => '08:00', 'end' => '12:00', 'type' => 'open', 'label' => null])
                ->has('appointments', 1)
                ->where('appointments.0.column', $this->provider->ulid)
                ->where('appointments.0.start', '09:00')
                ->where('appointments.0.initials', 'JD')
                ->where('appointments.0.patient', $this->patient->full_name)
                ->where('appointments.0.next.0.value', 'checked_in'));
    }

    public function test_a_session_is_billed_as_its_type_said_when_it_was_booked(): void
    {
        $this->type->update(['procedure_code' => '90837', 'fee_cents' => 15000]);
        $this->post('/appointments', $this->booking())->assertSessionHasNoErrors();
        $this->type->update(['fee_cents' => 17500]);   // a new fee later: the session keeps the one it was booked at

        $this->assertSame([90837 => 15000], Appointment::sole()->procedures()->pluck('fee_cents', 'procedure_code')->all());
    }

    public function test_a_providers_week_has_a_column_per_working_day(): void
    {
        $this->post('/appointments', $this->booking(['starts_at' => $this->nyTime('2027-03-04 10:00')]));

        $this->get("/appointments/calendar?view=week&date=2027-03-03&location={$this->location->ulid}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('view', 'week')
                ->where('day.label', 'Feb 28 – Mar 6, 2027')
                ->where('day.previous', '2027-02-24')
                ->where('provider', $this->provider->ulid)
                // Monday to Friday: the weekend has no hours and nothing booked
                ->where('columns', fn ($columns) => collect($columns)->pluck('key')->all() === ['2027-03-01', '2027-03-02', '2027-03-03', '2027-03-04', '2027-03-05'])
                ->where('columns.0.is_today', true)
                ->has('appointments', 1)
                ->where('appointments.0.column', '2027-03-04')
                ->where('appointments.0.date_label', 'Thursday, March 4'));
    }

    public function test_booking_from_a_chart_opens_with_the_client_and_their_provider(): void
    {
        $this->patient->update(['primary_provider_id' => $this->provider->id]);
        $this->postJson('/patients/lookup', ['search' => 'jane d'])->assertJsonPath('0.is_new', true);   // never booked: a new client's first session
        $this->post('/appointments', $this->booking());   // their usual visit: the type of their latest

        $this->postJson('/patients/lookup', ['search' => 'jane d'])->assertJsonPath('0.type', 'FU')->assertJsonPath('0.provider', $this->provider->ulid);
        $this->get("/appointments/calendar?view=week&location={$this->location->ulid}&book={$this->patient->ulid}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('bookFor.ulid', $this->patient->ulid)
                ->where('bookFor.name', 'Jane Doe')
                ->where('bookFor.provider', $this->provider->ulid)
                ->where('bookFor.type', 'FU')
                ->where('bookFor.is_new', false));
        $this->get('/appointments/calendar?book=01h00000000000000000000000')->assertInertia(fn (Assert $page) => $page->where('bookFor', null));
    }

    public function test_open_times_come_from_the_schedule(): void
    {
        $this->postJson('/appointments/slots', ['type' => 'FU', 'location' => $this->location->ulid, 'date' => '2027-03-02'])
            ->assertOk()
            ->assertJsonCount(15, 'slots')
            ->assertJsonPath('slots.0.time', '8:00 AM')
            ->assertJsonPath('slots.0.minute', 480)
            ->assertJsonPath('slots.0.provider', $this->provider->ulid);
    }

    public function test_showing_a_visit_in_its_locations_time_never_changes_the_visit(): void
    {
        $this->post('/appointments', $this->booking());
        $visit = Appointment::with('location')->latest('id')->first();

        $this->assertSame('9:00 AM', $visit->localStart()->format('g:i A'));   // New York
        $this->assertSame(0, $visit->starts_at->utcOffset());                  // the visit's own time is untouched
        $this->assertSame('14:00', $visit->starts_at->format('H:i'));
    }

    public function test_a_day_without_open_time_offers_the_next_one(): void
    {
        $this->postJson('/appointments/slots', ['type' => 'FU', 'location' => $this->location->ulid, 'date' => '2027-03-06', 'provider' => $this->provider->ulid])
            ->assertJsonPath('next_open', ['date' => '2027-03-08', 'label' => 'Monday, Mar 8']);

        $this->postJson('/appointments/slots', ['type' => 'FU', 'location' => $this->location->ulid, 'date' => '2027-03-01', 'provider' => $this->provider->ulid])
            ->assertJsonPath('next_open', null);   // open that day: nothing to suggest
    }

    public function test_the_booking_knows_who_offers_each_type_and_who_is_booking(): void
    {
        $user = $this->signInToClinic($this->clinic);
        $this->provider->update(['user_id' => $user->id]);

        $this->get('/appointments/calendar')->assertInertia(fn (Assert $page) => $page
            ->where('me', $this->provider->ulid)
            ->where('types.0.providers', [$this->provider->ulid])
            ->has('types.0.category'));
    }

    public function test_a_day_without_open_time_says_why(): void
    {
        $this->postJson('/appointments/slots', ['type' => 'FU', 'location' => $this->location->ulid, 'date' => '2027-03-06', 'provider' => $this->provider->ulid])
            ->assertJsonCount(0, 'slots')
            ->assertJsonPath('why_none', "{$this->provider->full_name} doesn't work on Saturdays here. Try another day or provider.");
        $this->travelTo(CarbonImmutable::parse('2027-03-03 09:00', 'America/New_York'));
        $this->postJson('/appointments/slots', ['type' => 'FU', 'location' => $this->location->ulid, 'date' => '2027-03-02'])
            ->assertJsonPath('why_none', 'That day has passed. Pick today or a later day.');
    }

    public function test_staff_are_never_offered_a_time_that_has_passed(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-03-02 10:05', 'America/New_York'));

        $this->postJson('/appointments/slots', ['type' => 'FU', 'location' => $this->location->ulid, 'date' => '2027-03-02'])
            ->assertOk()
            ->assertJsonPath('slots.0.time', '10:15 AM');   // the day's 8:00 to 10:00 are gone
    }

    public function test_a_booked_time_is_confirmed_and_cannot_be_taken_twice(): void
    {
        $this->post('/appointments', $this->booking())->assertSessionHasNoErrors();

        $visit = Appointment::sole();
        $this->assertSame(AppointmentStatus::Confirmed, $visit->status);
        $this->assertTrue($visit->is_new_patient);
        $this->assertSame('2027-03-02 14:00', $visit->starts_at->utc()->format('Y-m-d H:i'));

        $second = Patient::factory()->for($this->clinic)->create();
        $this->post('/appointments', $this->booking(['patient' => $second->ulid]))->assertSessionHasErrors('starts_at');
        $this->post('/appointments', $this->booking(['starts_at' => $this->nyTime('2027-03-02 13:00')]))->assertSessionHasErrors('starts_at');
        $this->assertSame(1, Appointment::count());
    }

    public function test_a_visit_moves_through_check_in_to_completed_and_skipping_is_refused(): void
    {
        $this->post('/appointments', $this->booking());
        $visit = Appointment::sole();

        $this->patch("/appointments/{$visit->ulid}/status", ['status' => 'completed'])->assertSessionHasErrors('status');
        $this->patch("/appointments/{$visit->ulid}/status", ['status' => 'checked_in'])->assertSessionHasNoErrors();
        $this->patch("/appointments/{$visit->ulid}/status", ['status' => 'completed'])->assertSessionHasNoErrors();

        $visit->refresh();
        $this->assertSame(AppointmentStatus::Completed, $visit->status);
        $this->assertNotNull($visit->checked_in_at);
        $this->assertNotNull($visit->completed_at);
    }

    public function test_cancelling_needs_a_reason_and_frees_the_time(): void
    {
        $this->post('/appointments', $this->booking());
        $visit = Appointment::sole();

        $this->patch("/appointments/{$visit->ulid}/status", ['status' => 'cancelled'])->assertSessionHasErrors('cancellation_reason');
        $this->patch("/appointments/{$visit->ulid}/status", ['status' => 'cancelled', 'cancellation_reason' => 'patient_sick', 'cancelled_by' => 'patient'])
            ->assertSessionHasNoErrors();

        $this->assertSame('patient_sick', $visit->fresh()->cancellation_reason);
        $this->post('/appointments', $this->booking())->assertSessionHasNoErrors();
    }

    public function test_weekly_visits_keep_their_local_time_across_daylight_saving_and_skip_a_taken_week(): void
    {
        $other = Patient::factory()->for($this->clinic)->create();
        $this->post('/appointments', $this->booking(['patient' => $other->ulid, 'starts_at' => $this->nyTime('2027-03-23 09:00')]));

        $this->post('/appointments', $this->booking(['starts_at' => $this->nyTime('2027-03-09 09:00'), 'repeat_every_weeks' => 1, 'visits' => 4]))
            ->assertSessionHas('warning', 'Booked 3 of 4 visits. Not free: Mar 23. Place those by hand.');

        $series = AppointmentSeries::sole();
        $this->assertSame(4, $series->planned_visits);
        $this->assertSame(
            ['2027-03-09 14:00', '2027-03-16 13:00', '2027-03-30 13:00'], // 9:00 in New York before and after March 14
            $series->appointments->map(fn (Appointment $visit) => $visit->starts_at->utc()->format('Y-m-d H:i'))->all(),
        );
    }

    public function test_cancelling_with_the_rest_of_the_series_stops_it(): void
    {
        $this->post('/appointments', $this->booking(['repeat_every_weeks' => 2, 'visits' => 3]));
        [$first, $second, $third] = AppointmentSeries::sole()->appointments->all();

        $this->patch("/appointments/{$second->ulid}/status", ['status' => 'cancelled', 'cancellation_reason' => 'patient_request', 'cancelled_by' => 'patient', 'whole_series' => true])
            ->assertSessionHasNoErrors();

        $this->assertSame(AppointmentStatus::Confirmed, $first->fresh()->status);
        $this->assertSame(AppointmentStatus::Cancelled, $second->fresh()->status);
        $this->assertSame(AppointmentStatus::Cancelled, $third->fresh()->status);
        $this->assertNotNull(AppointmentSeries::sole()->ended_at);
    }

    public function test_telehealth_needs_a_license_in_the_patients_state(): void
    {
        $this->type->update(['allowed_visit_mode' => 'either']);
        $this->provider->licenses()->create(['organization_id' => $this->clinic->id, 'state' => 'UT']);
        $this->patient->addresses()->create(['organization_id' => $this->clinic->id, 'address_type' => 'home', 'state' => 'TX', 'is_primary' => true]);

        $this->post('/appointments', $this->booking(['visit_mode' => 'telehealth']))
            ->assertSessionHasErrors(['visit_mode' => 'Maya Rivera isn\'t licensed in TX, where the patient lives. Book in person, or with a provider licensed there.']);
        $this->post('/appointments', $this->booking(['visit_mode' => 'in_person']))->assertSessionHasNoErrors();
    }

    public function test_a_patient_cancelling_inside_the_window_is_told_the_policy(): void
    {
        $this->setOrganizationSettings($this->clinic, ['slot_step_minutes' => 15, 'late_cancel_hours' => 48, 'late_cancel_policy' => '$75 fee', 'reminder_hours' => 24]);
        $this->post('/appointments', $this->booking());

        $this->patch('/appointments/'.Appointment::sole()->ulid.'/status', ['status' => 'cancelled', 'cancellation_reason' => 'patient_sick', 'cancelled_by' => 'patient'])
            ->assertSessionHas('warning', 'Marked Cancelled. Late cancellation: $75 fee');
    }

    public function test_the_clinics_booking_step_sets_the_times_offered(): void
    {
        $this->setOrganizationSettings($this->clinic, ['slot_step_minutes' => 60, 'late_cancel_hours' => 0, 'reminder_hours' => 24]);

        $this->postJson('/appointments/slots', ['type' => 'FU', 'location' => $this->location->ulid, 'date' => '2027-03-02'])
            ->assertJsonCount(4, 'slots'); // 8, 9, 10 and 11 o'clock
    }

    public function test_the_patient_lookup_finds_by_name_and_is_audited(): void
    {
        $this->postJson('/patients/lookup', ['search' => 'jane d'])
            ->assertOk()
            ->assertJsonPath('0.ulid', $this->patient->ulid);

        $this->assertSame(1, AuditLog::where('action', AuditAction::Search)->count());
    }

    public function test_staff_who_can_only_view_appointments_cannot_book(): void
    {
        $this->signInToClinic($this->clinic, 'billing');

        $this->post('/appointments', $this->booking())->assertForbidden();
    }
}
