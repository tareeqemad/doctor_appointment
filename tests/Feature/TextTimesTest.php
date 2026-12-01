<?php

namespace Tests\Feature;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\BlockType;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use App\Models\SlotOffer;
use App\Models\Task;
use App\Models\WorkQueue;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Instead of calling back: text the patient a few open times; they pick one and it's booked. */
class TextTimesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private Location $location;

    private Provider $provider;

    private Task $task;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-03-01 06:00', 'UTC'));   // Sunday night in Denver

        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        $this->signInToClinic($this->clinic);

        $this->location = Location::factory()->for($this->clinic)->create(['timezone' => 'America/Denver', 'name' => 'Main office']);
        $this->provider = Provider::factory()->for($this->clinic)->create(['first_name' => 'Dana', 'last_name' => 'Hart', 'credential_suffix' => 'LMFT']);
        $this->provider->locations()->attach($this->location->id, ['organization_id' => $this->clinic->id]);
        $therapy = AppointmentType::factory()->for($this->clinic)->create(['name' => 'Therapy session', 'code' => 'THERAPY', 'default_duration_minutes' => 50, 'allowed_visit_mode' => 'in_person']);
        $therapy->providers()->attach($this->provider->id, ['organization_id' => $this->clinic->id]);

        $week = ScheduleTemplate::factory()->create(['organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id, 'starts_on' => '2027-02-28']);
        foreach (range(1, 5) as $day) {
            $week->blocks()->create(['organization_id' => $this->clinic->id, 'day_of_week' => $day, 'start_time' => '09:00', 'end_time' => '12:00', 'block_type' => BlockType::Open]);
        }

        $patient = Patient::factory()->for($this->clinic)->create(['status' => 'active', 'first_name' => 'Riley']);
        $patient->phones()->update(['can_receive_sms' => true]);
        $this->task = Task::create([
            'organization_id' => $this->clinic->id, 'work_queue_id' => WorkQueue::create(['organization_id' => $this->clinic->id, 'name' => 'Front desk'])->id,
            'task_type' => TaskType::AgentHandoff, 'title' => 'Wants a new session time', 'patient_id' => $patient->id,
            'status' => TaskStatus::Claimed, 'claimed_by_user_id' => auth()->id(), 'claimed_at' => now(),
            'priority' => TaskPriority::High, 'due_at' => now()->addHour(), 'created_by_type' => Actor::Agent,
        ]);
    }

    /** Texts the times and returns the link's token from the text. */
    private function textTimes(): string
    {
        $this->post("/inbox/tasks/{$this->task->ulid}/text-times", ['appointment_type' => 'THERAPY', 'visit_mode' => 'in_person'])->assertSessionHasNoErrors();
        preg_match('#/t/(\w+)#', PatientMessage::sole()->body, $match);

        return $match[1];
    }

    public function test_texting_times_offers_the_first_time_on_each_of_three_days_and_waits_for_the_patient(): void
    {
        $this->textTimes();

        $this->assertSame(
            'Calm Mind: we can see you Mon Mar 1 9:00 AM, Tue Mar 2 9:00 AM, Wed Mar 3 9:00 AM. Tap to pick one: ',
            substr(PatientMessage::sole()->body, 0, 100),
        );
        $this->assertSame(3, SlotOffer::count());

        $this->task->refresh();
        $this->assertSame(TaskStatus::Waiting, $this->task->status);
        $this->assertNull($this->task->claimed_by_user_id);
        $this->assertTrue($this->task->due_at->equalTo(now()->addDay()));
    }

    public function test_the_patient_picks_a_time_a_taken_one_is_refused_and_the_task_closes(): void
    {
        $token = $this->textTimes();
        $offers = SlotOffer::orderBy('starts_at')->get();
        Appointment::factory()->create([
            'organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id,
            'appointment_type_id' => $offers[1]->appointment_type_id, 'status' => AppointmentStatus::Confirmed,
            'starts_at' => $offers[1]->starts_at, 'ends_at' => $offers[1]->starts_at->addMinutes(50),
        ]);   // Tuesday was booked by someone else meanwhile
        auth()->logout();   // the patient isn't signed in

        $this->get("/t/{$token}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('times/Show')
            ->where('first_name', 'Riley')
            ->where('times.0.is_free', true)
            ->where('times.1.is_free', false)
            ->where('times.2.when', 'Wednesday, March 3 at 9:00 AM'));

        $this->post("/t/{$token}/pick", ['time' => $offers[1]->ulid])->assertSessionHasErrors('starts_at');
        $this->post("/t/{$token}/pick", ['time' => $offers[2]->ulid])->assertSessionHasNoErrors();

        $visit = Appointment::findOrFail($offers[2]->refresh()->appointment_id);
        $this->assertSame(AppointmentStatus::Confirmed, $visit->status);
        $this->assertSame($this->task->patient_id, $visit->patient_id);
        $this->assertSame(Actor::PatientLink, $visit->booked_by_type);
        $this->assertSame(TaskStatus::Done, $this->task->refresh()->status);
        $this->assertSame('The patient picked a texted time: Wednesday, March 3 at 9:00 AM.', $this->task->resolution);
        $this->assertStringContainsString("Calm Mind: you're booked for Wed, Mar 3 at 9:00 AM", PatientMessage::latest('id')->first()->body);

        $this->post("/t/{$token}/pick", ['time' => $offers[0]->ulid])->assertSessionHasErrors('time');
        $this->get("/t/{$token}")->assertInertia(fn (Assert $page) => $page->where('picked.when', 'Wednesday, March 3 at 9:00 AM')->where('times', []));
    }

    public function test_a_times_link_opens_nothing_else_and_expires(): void
    {
        $token = $this->textTimes();

        $this->get("/v/{$token}")->assertNotFound();
        $this->travel(49)->hours();
        $this->get("/t/{$token}")->assertNotFound();
    }

    public function test_times_are_only_texted_to_a_patient_who_allows_texts(): void
    {
        $this->task->patient->phones()->update(['can_receive_sms' => false]);

        $this->post("/inbox/tasks/{$this->task->ulid}/text-times", ['appointment_type' => 'THERAPY', 'visit_mode' => 'in_person'])
            ->assertSessionHasErrors(['appointment_type' => "This patient hasn't agreed to texts. Call them instead."]);
        $this->assertSame(0, SlotOffer::count());
    }
}
