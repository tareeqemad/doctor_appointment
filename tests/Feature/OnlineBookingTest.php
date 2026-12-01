<?php

namespace Tests\Feature;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\ApprovalPolicy;
use App\Enums\BlockType;
use App\Enums\ConsentType;
use App\Enums\TaskType;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The clinic's public booking page: patients book themselves, no account. */
class OnlineBookingTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private Location $location;

    private Provider $provider;

    private AppointmentType $consult;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-03-01 06:00', 'UTC'));

        $this->clinic = Organization::factory()->create(['name' => 'The Calm Mind Group']);
        $this->location = Location::factory()->for($this->clinic)->create(['timezone' => 'America/Denver']);
        $this->provider = Provider::factory()->for($this->clinic)->create(['first_name' => 'Dana', 'last_name' => 'Hart', 'credential_suffix' => 'LMFT']);
        $this->provider->locations()->attach($this->location->id, ['organization_id' => $this->clinic->id]);
        $this->consult = AppointmentType::factory()->for($this->clinic)->create(['name' => 'Free consultation', 'code' => 'CONSULT', 'default_duration_minutes' => 15, 'allowed_visit_mode' => 'either', 'can_patient_book' => true]);
        $this->consult->providers()->attach($this->provider->id, ['organization_id' => $this->clinic->id]);
        AppointmentType::factory()->for($this->clinic)->create(['name' => 'Therapy session', 'code' => 'THERAPY']); // staff only

        $week = ScheduleTemplate::factory()->create(['organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id, 'starts_on' => '2027-02-28']);
        foreach (range(1, 5) as $day) {
            $week->blocks()->create(['organization_id' => $this->clinic->id, 'day_of_week' => $day, 'start_time' => '09:00', 'end_time' => '10:00', 'block_type' => BlockType::Open, 'can_patient_book' => true]);
            $week->blocks()->create(['organization_id' => $this->clinic->id, 'day_of_week' => $day, 'start_time' => '10:00', 'end_time' => '12:00', 'block_type' => BlockType::Open]);
        }
    }

    private function url(string $path = ''): string
    {
        return "/book/{$this->clinic->ulid}{$path}";
    }

    private function booking(array $overrides = []): array
    {
        return [
            'type' => 'CONSULT',
            'location' => $this->location->ulid,
            'provider' => $this->provider->ulid,
            'starts_at' => CarbonImmutable::parse('2027-03-02 09:00', 'America/Denver')->toIso8601String(),
            'visit_mode' => 'telehealth',
            'first_name' => 'Jordan',
            'last_name' => 'Lee',
            'date_of_birth' => '1990-04-12',
            'phone' => '(801) 555-0142',
            'email' => 'Jordan@Example.com',
            'state' => 'UT',
            'sms_consent' => true,
            ...$overrides,
        ];
    }

    public function test_the_page_offers_only_the_visits_open_online(): void
    {
        $this->get($this->url())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('booking/Show')
                ->where('clinic.name', 'The Calm Mind Group')
                ->has('types', 1)
                ->where('types.0.value', 'CONSULT'));
    }

    public function test_an_unknown_or_suspended_clinic_has_no_page(): void
    {
        $this->get('/book/01JUNKNOWNCLINIC0000000000')->assertNotFound();

        $this->clinic->update(['is_active' => false]);
        $this->get($this->url())->assertNotFound();
    }

    public function test_only_the_hours_open_online_are_offered(): void
    {
        $this->postJson($this->url('/slots'), ['type' => 'CONSULT', 'location' => $this->location->ulid, 'date' => '2027-03-02'])
            ->assertOk()
            ->assertJsonCount(4) // 9:00 … 9:45, not the staff-only hours after 10
            ->assertJsonPath('0.provider_name', 'Dana Hart, LMFT');

        $this->postJson($this->url('/slots'), ['type' => 'THERAPY', 'location' => $this->location->ulid, 'date' => '2027-03-02'])
            ->assertJsonValidationErrors('type');
    }

    public function test_a_new_patient_books_and_sees_the_confirmation(): void
    {
        $this->post($this->url(), $this->booking())->assertRedirect($this->url('/booked'));

        $patient = Patient::sole();
        $this->assertSame('MRN-000001', $patient->mrn);
        $this->assertSame('+18015550142', $patient->phones->first()->number);
        $this->assertSame('jordan@example.com', $patient->emails->first()->email);
        $this->assertSame('UT', $patient->addresses->first()->state);
        $this->assertTrue($patient->consents()->where('consent_type', ConsentType::Sms)->where('is_granted', true)->exists());

        $visit = Appointment::sole();
        $this->assertSame(Actor::PatientLink, $visit->booked_by_type);
        $this->assertSame(AppointmentStatus::Confirmed, $visit->status);

        $this->get($this->url('/booked'))->assertInertia(fn (Assert $page) => $page
            ->component('booking/Booked')
            ->where('booking.when', 'Tuesday, March 2 at 9:00 AM')
            ->where('booking.with', 'Dana Hart, LMFT'));
        $this->get($this->url('/booked'))->assertRedirect($this->url()); // shown once
    }

    public function test_the_same_person_booking_again_keeps_one_chart(): void
    {
        $this->post($this->url(), $this->booking());
        $this->post($this->url(), $this->booking([
            'first_name' => 'jordan', 'phone' => '801-555-0142',
            'starts_at' => CarbonImmutable::parse('2027-03-03 09:00', 'America/Denver')->toIso8601String(),
        ]))->assertSessionHasNoErrors();

        $this->assertSame(1, Patient::count());
        $this->assertSame(2, Appointment::count());
    }

    public function test_a_visit_staff_approve_waits_as_a_request(): void
    {
        $this->consult->update(['approval_policy' => ApprovalPolicy::Always]);

        $this->post($this->url(), $this->booking());

        $this->assertSame(AppointmentStatus::Requested, Appointment::sole()->status);
        $this->assertTrue(Task::sole()->due_at->isFuture());   // the request waits in the inbox until an answer is due
        $this->assertSame(TaskType::BookingApproval, Task::sole()->task_type);
    }

    public function test_bots_and_staff_only_hours_are_turned_away(): void
    {
        $this->post($this->url(), $this->booking(['website' => 'http://spam.test']))->assertSessionHasErrors('website');
        $this->post($this->url(), $this->booking(['starts_at' => CarbonImmutable::parse('2027-03-02 10:30', 'America/Denver')->toIso8601String()]))
            ->assertSessionHasErrors('starts_at');
        $this->post($this->url(), $this->booking(['state' => null]))->assertSessionHasErrors('state'); // video visits need it

        $this->assertSame(0, Appointment::count());
        $this->assertSame(0, Patient::count()); // a failed booking leaves no chart behind
    }
}
