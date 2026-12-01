<?php

namespace Tests\Feature;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Enums\CancellationParty;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\AgentConversation;
use App\Models\AgentHandoff;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkQueue;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The inbox of a small practice: what Pulse handed over, and visits waiting for approval. */
class InboxTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind', 'timezone' => 'America/Denver']);
        $this->signInToClinic($this->clinic);
    }

    private function task(TaskPriority $priority, string $title, array $attributes = []): Task
    {
        return Task::create([
            'organization_id' => $this->clinic->id, 'work_queue_id' => WorkQueue::create(['organization_id' => $this->clinic->id, 'name' => $title])->id,
            'task_type' => TaskType::AgentHandoff, 'title' => $title, 'status' => TaskStatus::Open, 'priority' => $priority,
            'due_at' => now()->addHour(), 'created_by_type' => Actor::Agent, ...$attributes,
        ]);
    }

    private function requested(): Appointment
    {
        $location = Location::factory()->for($this->clinic)->create(['timezone' => 'America/Denver']);
        $visit = Appointment::factory()->create([
            'organization_id' => $this->clinic->id, 'location_id' => $location->id,
            'status' => AppointmentStatus::Requested, 'hold_expires_at' => now()->addDay(), 'booked_by_type' => Actor::System,
            'starts_at' => CarbonImmutable::now()->addDays(3)->setTime(16, 0), 'ends_at' => CarbonImmutable::now()->addDays(3)->setTime(16, 50),
        ]);
        $visit->patient->phones()->update(['can_receive_sms' => true]);

        return $visit;
    }

    private function textablePatient(): Patient
    {
        $patient = Patient::factory()->for($this->clinic)->create(['status' => 'active']);
        $patient->phones()->update(['can_receive_sms' => true]);

        return $patient;
    }

    public function test_a_crisis_is_pinned_above_every_tab_and_each_tab_counts_its_items(): void
    {
        $this->task(TaskPriority::High, 'About fees');
        $this->task(TaskPriority::Stat, 'Crisis script read');
        $this->requested();

        $this->get('/inbox?tab=callbacks')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('inbox/Index')
            ->where('tab', 'callbacks')
            ->has('items.data', 1)
            ->where('items.data.0.priority', 'high')
            ->where('crisis.count', 1)
            ->where('counts.0', ['key' => 'urgent', 'label' => 'Urgent', 'count' => 1])
            ->where('counts.1.count', 1)
            ->where('counts.2.count', 1));

        $this->get('/inbox?tab=approvals')->assertInertia(fn (Assert $page) => $page->has('items.data', 1)->where('items.data.0.kind', 'request'));
    }

    public function test_a_claimed_task_is_kept_off_others_until_it_is_given_back(): void
    {
        $task = $this->task(TaskPriority::High, 'About fees');

        $this->post("/inbox/tasks/{$task->ulid}/claim")->assertSessionHas('success');
        $this->assertSame(auth()->id(), $task->refresh()->claimed_by_user_id);

        $this->post("/inbox/tasks/{$task->ulid}/claim");
        $this->assertNull($task->refresh()->claimed_by_user_id);

        $task->update(['status' => TaskStatus::Claimed, 'claimed_by_user_id' => User::factory()->create()->id, 'claimed_at' => now()]);
        $this->post("/inbox/tasks/{$task->ulid}/claim")->assertStatus(409);
    }

    public function test_tasks_are_closed_together_with_what_was_done(): void
    {
        $tasks = [$this->task(TaskPriority::High, 'About fees'), $this->task(TaskPriority::Normal, 'About parking')];

        $this->post('/inbox/tasks/done', ['tasks' => [$tasks[0]->ulid], 'resolution' => ''])->assertSessionHasErrors('resolution');
        $this->post('/inbox/tasks/done', ['tasks' => array_map(fn (Task $task) => $task->ulid, $tasks), 'resolution' => 'Called back'])->assertSessionHas('success', '2 done.');

        $this->assertSame(2, Task::where('status', TaskStatus::Done)->where('resolution', 'Called back')->count());
        $this->get('/inbox?tab=done')->assertInertia(fn (Assert $page) => $page->has('items.data', 2));
    }

    public function test_reaching_the_caller_closes_the_task_in_one_tap(): void
    {
        $task = $this->task(TaskPriority::High, 'Wants to move sessions');

        $this->post("/inbox/tasks/{$task->ulid}/outcome", ['outcome' => 'booked', 'note' => 'Thursday at 10'])->assertSessionHas('success', 'Done.');

        $task->refresh();
        $this->assertSame(TaskStatus::Done, $task->status);
        $this->assertSame('Booked. Thursday at 10', $task->resolution);
        $this->assertSame(1, $task->attempts()->count());
    }

    public function test_no_answer_tries_again_later_texts_the_patient_and_stops_after_three_tries(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 16:00', 'UTC'));
        $task = $this->task(TaskPriority::High, 'Wants to move sessions', ['patient_id' => $this->textablePatient()->id]);

        $this->post("/inbox/tasks/{$task->ulid}/outcome", ['outcome' => 'no_answer'])->assertSessionHas('success', "We'll try again at 11:00 AM.");

        $task->refresh();
        $this->assertSame(TaskStatus::Waiting, $task->status);
        $this->assertTrue($task->due_at->equalTo(now()->addHours(2)));
        $this->assertStringContainsString('Calm Mind: sorry we missed you.', PatientMessage::sole()->body);
        $this->get('/inbox?tab=callbacks')->assertInertia(fn (Assert $page) => $page->where('items.data.0.is_waiting', true)->where('items.data.0.tries', 1));

        $this->post("/inbox/tasks/{$task->ulid}/outcome", ['outcome' => 'left_voicemail']);
        $this->post("/inbox/tasks/{$task->ulid}/outcome", ['outcome' => 'no_answer'])->assertSessionHas('success', 'Done.');

        $task->refresh();
        $this->assertSame(TaskStatus::Done, $task->status);
        $this->assertSame('No answer after 3 tries.', $task->resolution);
        $this->post("/inbox/tasks/{$task->ulid}/outcome", ['outcome' => 'no_answer'])->assertStatus(409);
    }

    public function test_next_call_hands_out_the_most_urgent_task_this_person_can_work_and_claims_it(): void
    {
        $high = $this->task(TaskPriority::High, 'About fees');
        $crisis = $this->task(TaskPriority::Stat, 'Crisis script read', ['due_at' => now()->addHours(2)]);
        $this->task(TaskPriority::Stat, 'Tried, trying again later', ['status' => TaskStatus::Waiting, 'due_at' => now()->addHour()]);
        $this->task(TaskPriority::Stat, 'Someone else is on it', ['status' => TaskStatus::Claimed, 'claimed_by_user_id' => User::factory()->create()->id, 'claimed_at' => now()]);

        $this->get('/inbox')->assertInertia(fn (Assert $page) => $page->where('ready', 2));

        $this->postJson('/inbox/next')->assertOk()->assertJson(['ulid' => $crisis->ulid, 'left' => 2]);
        $this->assertSame(auth()->id(), $crisis->refresh()->claimed_by_user_id);
        $this->postJson('/inbox/next')->assertJsonPath('ulid', $crisis->ulid);   // still mine until it's done

        $this->post("/inbox/tasks/{$crisis->ulid}/outcome", ['outcome' => 'resolved']);
        $this->postJson('/inbox/next')->assertJsonPath('ulid', $high->ulid);

        $this->post("/inbox/tasks/{$high->ulid}/outcome", ['outcome' => 'booked']);
        $this->postJson('/inbox/next')->assertExactJson(['ulid' => null, 'left' => 0]);
    }

    public function test_approving_requests_confirms_them_and_texts_each_patient(): void
    {
        $visit = $this->requested();

        $this->post('/inbox/requests/approve', ['appointments' => [$visit->ulid]])->assertSessionHas('success');

        $visit->refresh();
        $this->assertSame(AppointmentStatus::Confirmed, $visit->status);
        $this->assertSame(auth()->id(), $visit->approved_by_user_id);
        $this->assertStringContainsString("Calm Mind: you're booked for", PatientMessage::sole()->body);
        $this->assertSame(1, $visit->reminders()->count());
    }

    public function test_declining_a_request_cancels_it_and_asks_the_patient_to_call(): void
    {
        $visit = $this->requested();

        $this->post("/inbox/requests/{$visit->ulid}/decline")->assertSessionHas('success');

        $visit->refresh();
        $this->assertSame(AppointmentStatus::Cancelled, $visit->status);
        $this->assertSame(CancellationParty::Clinic, $visit->cancelled_by_party);
        $this->assertStringContainsString("we couldn't confirm your request", PatientMessage::sole()->body);
        $this->post("/inbox/requests/{$visit->ulid}/decline")->assertStatus(409);
    }

    public function test_opening_a_task_shows_every_call_that_led_to_it_and_is_audited(): void
    {
        $task = $this->task(TaskPriority::Stat, 'Crisis call', ['callback_phone' => '+18015550142']);
        foreach (['Caller safe; will call 988.', 'Called again to say they are okay.'] as $summary) {
            $conversation = AgentConversation::create(['organization_id' => $this->clinic->id, 'channel' => 'voice', 'direction' => 'inbound', 'status' => 'ended', 'ended_at' => now(), 'llm_model' => 'x', 'summary' => $summary]);
            $conversation->messages()->create(['organization_id' => $this->clinic->id, 'speaker' => 'patient', 'content' => 'I need help']);
            AgentHandoff::create(['organization_id' => $this->clinic->id, 'agent_conversation_id' => $conversation->id, 'task_id' => $task->id, 'handoff_mode' => 'callback', 'reason_code' => 'red_flag']);
        }

        $this->postJson("/inbox/tasks/{$task->ulid}")
            ->assertOk()
            ->assertJsonPath('callback_phone', '(801) 555-0142')
            ->assertJsonCount(2, 'conversations')
            ->assertJsonPath('conversations.1.summary', 'Called again to say they are okay.')
            ->assertJsonPath('conversations.0.messages.0.content', 'I need help');

        $this->assertSame(1, AuditLog::where('action', AuditAction::View)->where('subject_id', $task->id)->count());
    }
}
