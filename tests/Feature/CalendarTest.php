<?php

namespace Tests\Feature;

use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Enums\BlockType;
use App\Models\Appointment;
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

        $this->patient = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jane', 'last_name' => 'Doe']);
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
                ->where('providers.0.name', 'Maya Rivera, '.$this->provider->credential_suffix)
                ->where('providers.0.blocks.0', ['start' => '08:00', 'end' => '12:00', 'type' => 'open', 'label' => null])
                ->has('appointments', 1)
                ->where('appointments.0.start', '09:00')
                ->where('appointments.0.patient', $this->patient->full_name)
                ->where('appointments.0.next.0.value', 'checked_in'));
    }

    public function test_open_times_come_from_the_schedule(): void
    {
        $this->postJson('/appointments/slots', ['type' => 'FU', 'location' => $this->location->ulid, 'date' => '2027-03-02'])
            ->assertOk()
            ->assertJsonCount(15)
            ->assertJsonPath('0.time', '8:00 AM')
            ->assertJsonPath('0.minute', 480)
            ->assertJsonPath('0.provider', $this->provider->ulid);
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
