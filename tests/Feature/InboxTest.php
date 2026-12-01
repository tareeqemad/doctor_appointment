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
use App\Models\PatientMessage;
use App\Models\Task;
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

        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        $this->signInToClinic($this->clinic);
    }

    private function task(TaskPriority $priority, string $title): Task
    {
        return Task::create([
            'organization_id' => $this->clinic->id, 'work_queue_id' => WorkQueue::create(['organization_id' => $this->clinic->id, 'name' => $title])->id,
            'task_type' => TaskType::AgentHandoff, 'title' => $title, 'status' => TaskStatus::Open, 'priority' => $priority,
            'due_at' => now()->addHour(), 'created_by_type' => Actor::Agent,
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

    public function test_a_crisis_comes_first_and_requests_are_listed(): void
    {
        $this->task(TaskPriority::High, 'Call back about fees');
        $this->task(TaskPriority::Stat, 'Call back (801) 555-0142: crisis script read');
        $this->requested();

        $this->get('/inbox')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('inbox/Index')
            ->has('tasks', 2)
            ->where('tasks.0.priority', 'stat')
            ->where('tasks.1.priority', 'high')
            ->has('requests', 1)
            ->where('requests.0.booked_by', 'Import'));
    }

    public function test_a_task_is_closed_with_what_was_done(): void
    {
        $task = $this->task(TaskPriority::High, 'Call back about fees');

        $this->patch("/inbox/tasks/{$task->ulid}", ['resolution' => ''])->assertSessionHasErrors('resolution');
        $this->patch("/inbox/tasks/{$task->ulid}", ['resolution' => 'Called back, explained fees'])->assertSessionHasNoErrors();

        $task->refresh();
        $this->assertSame(TaskStatus::Done, $task->status);
        $this->assertSame('Called back, explained fees', $task->resolution);
        $this->get('/inbox')->assertInertia(fn (Assert $page) => $page->has('tasks', 0)->where('doneToday', 1));
    }

    public function test_approving_a_request_confirms_and_texts_the_patient(): void
    {
        $visit = $this->requested();

        $this->post("/inbox/requests/{$visit->ulid}/approve")->assertSessionHas('success');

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
        $this->post("/inbox/requests/{$visit->ulid}/approve")->assertStatus(409);
    }

    public function test_reading_what_was_said_to_pulse_is_audited(): void
    {
        $task = $this->task(TaskPriority::Stat, 'Crisis call');
        $conversation = AgentConversation::create(['organization_id' => $this->clinic->id, 'channel' => 'voice', 'direction' => 'inbound', 'status' => 'ended', 'ended_at' => now(), 'llm_model' => 'x', 'summary' => 'Caller safe; will call 988.']);
        $conversation->messages()->create(['organization_id' => $this->clinic->id, 'speaker' => 'patient', 'content' => 'I need help']);
        AgentHandoff::create(['organization_id' => $this->clinic->id, 'agent_conversation_id' => $conversation->id, 'task_id' => $task->id, 'handoff_mode' => 'callback', 'reason_code' => 'red_flag']);

        $this->postJson("/inbox/conversations/{$conversation->ulid}")
            ->assertOk()
            ->assertJsonPath('summary', 'Caller safe; will call 988.')
            ->assertJsonPath('messages.0.content', 'I need help');

        $this->assertSame(1, AuditLog::where('action', AuditAction::View)->where('subject_id', $conversation->id)->count());
    }
}
