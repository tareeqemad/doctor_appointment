<?php

namespace Tests\Feature;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\BlockType;
use App\Enums\TaskOutcome;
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
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Instead of calling back: text the patient a few open times; they pick one and it's booked. */
class TextTimesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private Location $location;

    private Provider $provider;

    private AppointmentType $therapy;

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
        $this->therapy = AppointmentType::factory()->for($this->clinic)->create(['name' => 'Therapy session', 'code' => 'THERAPY', 'default_duration_minutes' => 50, 'allowed_visit_mode' => 'either']);
        $this->therapy->providers()->attach($this->provider->id, ['organization_id' => $this->clinic->id]);

        $week = ScheduleTemplate::factory()->create(['organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id, 'starts_on' => '2027-02-01']);
        foreach (range(1, 5) as $day) {
            $week->blocks()->create(['organization_id' => $this->clinic->id, 'day_of_week' => $day, 'start_time' => '09:00', 'end_time' => '12:00', 'block_type' => BlockType::Open]);
        }

        $this->task = $this->callbackFor($this->patient('Riley', withHistory: true));
    }

    private function patient(string $firstName, bool $withHistory = false, bool $allowsTexts = true): Patient
    {
        $patient = Patient::factory()->for($this->clinic)->create(['status' => 'active', 'first_name' => $firstName, 'preferred_name' => null]);
        $patient->phones()->update(['can_receive_sms' => $allowsTexts]);
        if ($withHistory) {   // last week's session with Dana, by video
            Appointment::factory()->create([
                'organization_id' => $this->clinic->id, 'patient_id' => $patient->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id,
                'appointment_type_id' => $this->therapy->id, 'status' => AppointmentStatus::Completed, 'completed_at' => '2027-02-22 16:50:00+00', 'visit_mode' => 'telehealth',
                'starts_at' => CarbonImmutable::parse('2027-02-22 16:00', 'UTC'), 'ends_at' => CarbonImmutable::parse('2027-02-22 16:50', 'UTC'),
            ]);
        }

        return $patient;
    }

    private function callbackFor(?Patient $patient): Task
    {
        return Task::create([
            'organization_id' => $this->clinic->id, 'work_queue_id' => WorkQueue::firstOrCreate(['organization_id' => $this->clinic->id, 'name' => 'Front desk'])->id,
            'task_type' => TaskType::AgentHandoff, 'title' => 'Wants a new session time', 'patient_id' => $patient?->id,
            'status' => TaskStatus::Claimed, 'claimed_by_user_id' => auth()->id(), 'claimed_at' => now(),
            'priority' => TaskPriority::High, 'due_at' => now()->addHour(), 'created_by_type' => Actor::Agent,
        ]);
    }

    private function preview(Task $task, array $choices = []): TestResponse
    {
        return $this->postJson("/inbox/tasks/{$task->ulid}/text-times/preview", ['appointment_type' => 'THERAPY', 'visit_mode' => 'telehealth', ...$choices]);
    }

    /** Previews, then sends exactly the times shown; returns the link's token. */
    private function send(Task $task, array $choices = []): string
    {
        $times = $this->preview($task, $choices)->json('times');
        $this->post("/inbox/tasks/{$task->ulid}/text-times", ['appointment_type' => 'THERAPY', 'visit_mode' => 'telehealth', 'times' => $times, ...$choices])->assertSessionHasNoErrors();

        return $this->tokenFor($task);
    }

    private function tokenFor(Task $task): string
    {
        preg_match('#/t/(\w+)#', PatientMessage::where('patient_id', $task->patient_id)->latest('id')->value('body'), $match);

        return $match[1];
    }

    public function test_the_usual_visit_is_preselected_and_the_preview_shows_the_times_and_the_very_text_without_sending(): void
    {
        $this->postJson("/inbox/tasks/{$this->task->ulid}")
            ->assertJsonPath('offer_defaults', ['appointment_type' => 'THERAPY', 'provider' => $this->provider->ulid, 'visit_mode' => 'telehealth']);

        $this->preview($this->task, ['provider' => $this->provider->ulid])
            ->assertOk()
            ->assertJsonPath('times.0.when', 'Mon, Mar 1 9:00 AM')
            ->assertJsonPath('times.1.when', 'Tue, Mar 2 9:00 AM')
            ->assertJsonPath('times.2.when', 'Wed, Mar 3 9:00 AM')
            ->assertJsonPath('times.0.with', 'Dana Hart')
            ->assertJsonPath('message', 'Calm Mind: we can see you Mon Mar 1 9:00 AM, Tue Mar 2 9:00 AM, Wed Mar 3 9:00 AM. Tap to pick one: [link] Reply STOP to opt out.');

        $this->assertSame(0, PatientMessage::count());
        $this->assertSame(0, SlotOffer::count());
    }

    public function test_the_times_shown_are_sent_and_the_task_waits_until_the_link_ends(): void
    {
        $this->send($this->task, ['tried_calling' => true]);

        $this->assertStringStartsWith('Calm Mind: sorry we missed you. We can see you Mon Mar 1 9:00 AM, Tue Mar 2 9:00 AM, Wed Mar 3 9:00 AM. Tap to pick one: ', PatientMessage::sole()->body);
        $this->assertSame(3, SlotOffer::count());
        $this->assertSame(TaskOutcome::NoAnswer, $this->task->attempts()->sole()->outcome);   // one text, and the try is counted

        $this->task->refresh();
        $this->assertSame(TaskStatus::Waiting, $this->task->status);
        $this->assertNull($this->task->claimed_by_user_id);
        $this->assertTrue($this->task->due_at->equalTo(now()->addDay()));
    }

    public function test_a_time_texted_to_one_patient_is_not_offered_to_the_next_and_a_stale_preview_is_refused(): void
    {
        $other = $this->callbackFor($this->patient('Sam', withHistory: true));
        $stale = $this->preview($other)->json('times');   // seen before Riley's text went out

        $this->send($this->task);

        $this->preview($other)->assertJsonPath('times.0.when', 'Mon, Mar 1 9:15 AM');   // 9:00 is held for Riley
        $this->post("/inbox/tasks/{$other->ulid}/text-times", ['appointment_type' => 'THERAPY', 'visit_mode' => 'telehealth', 'times' => $stale])
            ->assertSessionHasErrors(['times' => 'Mon Mar 1 9:00 AM was just taken. Look at the times again.']);
        $this->assertSame(1, PatientMessage::count());
    }

    public function test_a_new_offer_replaces_the_old_link_and_closing_the_task_another_way_ends_it(): void
    {
        $first = $this->send($this->task);
        $second = $this->send($this->task, ['visit_mode' => 'in_person']);

        $this->get("/t/{$first}")->assertNotFound();
        $this->get("/t/{$second}")->assertOk();

        $this->post("/inbox/tasks/{$this->task->ulid}/outcome", ['outcome' => 'booked', 'note' => 'Booked by phone']);
        $this->get("/t/{$second}")->assertNotFound();   // nobody can pick a time for a task that's closed

        $next = $this->callbackFor($this->patient('Sam', withHistory: true));
        $this->preview($next)->assertJsonPath('times.0.when', 'Mon, Mar 1 9:00 AM');   // and its times are free again
    }

    public function test_the_patient_picks_a_time_a_taken_one_is_refused_and_the_task_closes(): void
    {
        $token = $this->send($this->task);
        $offers = SlotOffer::orderBy('starts_at')->get();
        Appointment::factory()->create([
            'organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id,
            'appointment_type_id' => $this->therapy->id, 'status' => AppointmentStatus::Confirmed,
            'starts_at' => $offers[1]->starts_at, 'ends_at' => $offers[1]->starts_at->addMinutes(50),
        ]);   // Tuesday was booked by someone else meanwhile
        auth()->logout();   // the patient isn't signed in

        $this->get("/t/{$token}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('times/Show')
            ->where('first_name', 'Riley')
            ->where('times.0.is_free', true)
            ->where('times.1.is_free', false)
            ->where('times.2.where', 'Video visit'));

        $this->post("/t/{$token}/pick", ['time' => $offers[1]->ulid])->assertSessionHasErrors('starts_at');
        $this->post("/t/{$token}/pick", ['time' => $offers[2]->ulid])->assertSessionHasNoErrors();

        $visit = Appointment::findOrFail($offers[2]->refresh()->appointment_id);
        $this->assertSame(AppointmentStatus::Confirmed, $visit->status);
        $this->assertSame(Actor::PatientLink, $visit->booked_by_type);
        $this->assertSame(TaskStatus::Done, $this->task->refresh()->status);
        $this->assertSame('The patient picked a texted time: Wednesday, March 3 at 9:00 AM.', $this->task->resolution);

        $this->post("/t/{$token}/pick", ['time' => $offers[0]->ulid])->assertSessionHasErrors('time');
        $this->get("/t/{$token}")->assertOk()->assertInertia(fn (Assert $page) => $page->where('picked.when', 'Wednesday, March 3 at 9:00 AM'));   // still shows what they booked
    }

    public function test_many_at_once_each_for_their_usual_visit_with_the_reasons_for_the_ones_left_out(): void
    {
        $sam = $this->callbackFor($this->patient('Sam', withHistory: true));
        $unknown = $this->callbackFor(null);
        $newPatient = $this->callbackFor($this->patient('Ana'));

        $this->post('/inbox/tasks/text-times', ['tasks' => [$this->task->ulid, $sam->ulid, $unknown->ulid, $newPatient->ulid]])
            ->assertSessionHas('success', 'Texted times to 2. Not sent to 2: Unknown caller: not linked to a chart yet; Ana '.$newPatient->patient->last_name.': no earlier visit to go by.');

        $this->assertSame(2, PatientMessage::count());
        $this->assertSame(6, SlotOffer::count());
        $this->assertSame(6, SlotOffer::distinct()->count('starts_at'));   // nobody got someone else's times
    }

    public function test_the_list_says_how_the_texted_times_are_going(): void
    {
        $token = $this->send($this->task);
        $texted = fn () => $this->get('/inbox?tab=callbacks')->inertiaProps('items.data.0.texted');

        $this->assertSame('sent', $texted());
        $this->get("/t/{$token}");
        $this->assertSame('opened', $texted());
        $this->travel(25)->hours();
        $this->assertSame('ended', $texted());   // back in the list: they didn't pick
    }

    public function test_times_are_only_texted_to_a_patient_who_allows_texts(): void
    {
        $task = $this->callbackFor($this->patient('Kai', withHistory: true, allowsTexts: false));

        $this->postJson("/inbox/tasks/{$task->ulid}")->assertJsonPath('can_text_times', false);
        $this->preview($task)->assertStatus(422)->assertJsonValidationErrors(['times' => "the patient hasn't agreed to texts"]);
        $this->assertSame(0, SlotOffer::count());
    }

    public function test_a_times_link_opens_nothing_else(): void
    {
        $token = $this->send($this->task);

        $this->get("/v/{$token}")->assertNotFound();
    }
}
