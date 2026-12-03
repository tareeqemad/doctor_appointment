<?php

namespace Tests\Feature;

use App\Actions\Appointments\MessageAboutAppointment;
use App\Actions\Appointments\VisitRequestTask;
use App\Actions\Messages\CallInstead;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\ApprovalPolicy;
use App\Enums\AuditAction;
use App\Enums\AutoApprovalReason;
use App\Enums\BlockType;
use App\Enums\CancellationParty;
use App\Enums\MessageKind;
use App\Enums\MessageStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\VerificationMethod;
use App\Jobs\DeliverQueuedMessages;
use App\Models\AgentConversation;
use App\Models\AgentHandoff;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Models\ProviderAbsence;
use App\Models\ScheduleTemplate;
use App\Models\SlotOffer;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkQueue;
use App\Services\SmsService;
use App\Support\BlindIndex;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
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
            'status' => AppointmentStatus::Requested, 'booked_by_type' => Actor::System,
            'starts_at' => CarbonImmutable::now()->addDays(3)->setTime(16, 0), 'ends_at' => CarbonImmutable::now()->addDays(3)->setTime(16, 50),
        ]);
        $visit->patient->phones()->update(['can_receive_sms' => true]);
        $this->bookable($visit);
        app(VisitRequestTask::class)->open($visit, Actor::System, now()->addDay());   // as BookAppointment does

        return $visit;
    }

    /** The visit's time is one its provider works and its type is one they offer: it can be approved. */
    private function bookable(Appointment $visit): void
    {
        $visit->provider->locations()->syncWithoutDetaching([$visit->location_id => ['organization_id' => $this->clinic->id]]);
        $visit->appointmentType->providers()->syncWithoutDetaching([$visit->provider_id => ['organization_id' => $this->clinic->id]]);
        $week = ScheduleTemplate::factory()->create(['organization_id' => $this->clinic->id, 'provider_id' => $visit->provider_id, 'location_id' => $visit->location_id, 'starts_on' => now()->subDay()->toDateString()]);
        foreach (range(0, 6) as $day) {
            $week->blocks()->create(['organization_id' => $this->clinic->id, 'day_of_week' => $day, 'start_time' => '07:00', 'end_time' => '19:00', 'block_type' => BlockType::Open]);
        }
    }

    private function requestTask(Appointment $visit): Task
    {
        return Task::where('task_type', TaskType::BookingApproval)->where('appointment_id', $visit->id)->sole();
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

        $this->get('/inbox?tab=approvals')->assertInertia(fn (Assert $page) => $page->has('items.data', 1)->where('items.data.0.appointment', Appointment::sole()->ulid));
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

    /** A Pulse callback from an unknown caller who said who they are, from a number some charts carry. */
    private function unknownCaller(string $saidName, string $phone = '+18015550142'): Task
    {
        $task = $this->task(TaskPriority::High, 'Wants to move a session', ['callback_phone' => $phone, 'callback_phone_hash' => BlindIndex::phone($phone, $this->clinic->id)]);
        $conversation = AgentConversation::create(['organization_id' => $this->clinic->id, 'channel' => 'voice', 'direction' => 'inbound', 'status' => 'ended', 'ended_at' => now(), 'llm_model' => 'x', 'caller_name' => $saidName]);
        AgentHandoff::create(['organization_id' => $this->clinic->id, 'agent_conversation_id' => $conversation->id, 'task_id' => $task->id, 'handoff_mode' => 'callback', 'reason_code' => 'identity_failed']);

        return $task;
    }

    private function patientOn(string $phone, string $first, string $last, string $status = 'active'): Patient
    {
        $patient = Patient::factory()->for($this->clinic)->create(['first_name' => $first, 'last_name' => $last, 'preferred_name' => null, 'status' => $status, 'deceased_on' => $status === 'deceased' ? '2026-01-01' : null]);
        $patient->phones->each->update(['number' => $phone]);   // through the model: encrypted, and its hash set

        return $patient;
    }

    public function test_an_unknown_caller_shows_the_name_they_gave_and_the_charts_on_their_number_name_match_first(): void
    {
        $task = $this->unknownCaller('jordan  lee');
        $this->patientOn('+18015550142', 'Alex', 'Lee');
        $jordan = $this->patientOn('(801) 555-0142', 'Jordan', 'Lee');
        $this->patientOn('+18015550142', 'Pat', 'Lee', 'deceased');
        $this->patientOn('+18015550999', 'Jordan', 'Lee');   // same name, another number: not suggested

        $this->get('/inbox?tab=callbacks')->assertInertia(fn (Assert $page) => $page
            ->where('items.data.0.who', 'jordan  lee')   // as Pulse sent it
            ->where('items.data.0.who_is_unverified', true));

        $this->postJson("/inbox/tasks/{$task->ulid}")
            ->assertJsonPath('caller_name', 'jordan  lee')
            ->assertJsonCount(2, 'candidates')
            ->assertJsonPath('candidates.0.ulid', $jordan->ulid)
            ->assertJsonPath('candidates.0.name_matches', true)
            ->assertJsonPath('candidates.0.on', 'callback')
            ->assertJsonPath('candidates.1.name_matches', false);

        $this->assertSame(1, AuditLog::where('action', AuditAction::View)->where('subject_id', $jordan->id)->count());   // seeing a suggested chart is a chart seen
        $this->assertNull($task->refresh()->patient_id);   // never linked by itself
    }

    public function test_a_person_links_the_chart_and_can_undo_it(): void
    {
        $task = $this->unknownCaller('Jordan Lee');
        $jordan = $this->patientOn('+18015550100', 'Jordan', 'Lee');

        $this->postJson("/inbox/tasks/{$task->ulid}")->assertJsonCount(0, 'candidates');   // their chart has another number
        $this->post("/inbox/tasks/{$task->ulid}/patient", ['patient' => $jordan->ulid])->assertSessionHas('success', 'Linked to Jordan Lee.');

        $this->assertSame($jordan->id, $task->refresh()->patient_id);
        $this->assertSame(1, AuditLog::where('action', AuditAction::Update)->where('subject_id', $task->id)->count());
        $this->postJson("/inbox/tasks/{$task->ulid}")->assertJsonPath('patient.name', 'Jordan Lee')->assertJsonPath('callback_not_on_chart', true);
        $this->get('/inbox?tab=callbacks')->assertInertia(fn (Assert $page) => $page->where('items.data.0.who', 'Jordan Lee')->where('items.data.0.who_is_unverified', false));

        $this->delete("/inbox/tasks/{$task->ulid}/patient")->assertSessionHas('success');
        $this->assertNull($task->refresh()->patient_id);

        $other = Organization::factory()->create();
        $stranger = Patient::factory()->for($other)->create();
        $this->post("/inbox/tasks/{$task->ulid}/patient", ['patient' => $stranger->ulid])->assertSessionHasErrors('patient');   // another clinic's chart
    }

    public function test_a_callback_that_looks_off_is_confirmed_with_a_code_texted_to_the_charts_phone(): void
    {
        $patient = $this->patientOn('+18015550199', 'Jordan', 'Lee');
        $patient->phones->each->update(['can_receive_sms' => true]);
        $task = $this->unknownCaller('Jordan Lee');   // asks to be called back on 801-555-0142
        $task->update(['patient_id' => $patient->id]);
        $sent = [];
        $this->mock(SmsService::class)->shouldReceive('send')->andReturnUsing(function (int $organizationId, string $to, string $body) use (&$sent) {
            $sent[] = compact('to', 'body');

            return 'sms-1';
        });

        $this->postJson("/inbox/tasks/{$task->ulid}")
            ->assertJsonPath('risk', ['Called from a number that is not on this chart'])
            ->assertJsonPath('can_send_code', true)
            ->assertJsonPath('identity_confirmed', null);

        $this->post("/inbox/tasks/{$task->ulid}/code")->assertSessionHas('success', 'Code texted to their phone ending in 0199. Ask them to read it to you.');
        $this->assertSame('+18015550199', $sent[0]['to']);
        preg_match('/code is (\d{6})/', $sent[0]['body'], $code);

        $this->post("/inbox/tasks/{$task->ulid}/code/check", ['code' => $code[1] === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
        $this->post("/inbox/tasks/{$task->ulid}/code/check", ['code' => $code[1]])->assertSessionHas('success');

        $this->postJson("/inbox/tasks/{$task->ulid}")->assertJsonPath('identity_confirmed.by', auth()->user()->name)->assertJsonPath('can_send_code', false);
    }

    public function test_a_clinic_can_keep_unverified_names_out_of_the_inbox(): void
    {
        $this->setOrganizationSettings($this->clinic, ['show_caller_name' => false]);
        $task = $this->unknownCaller('Jordan Lee');
        $jordan = $this->patientOn('+18015550142', 'Jordan', 'Lee');

        $this->get('/inbox?tab=callbacks')->assertInertia(fn (Assert $page) => $page->where('items.data.0.who', '(801) 555-0142')->where('items.data.0.who_is_unverified', false));
        $this->postJson("/inbox/tasks/{$task->ulid}")
            ->assertJsonPath('caller_name', null)
            ->assertJsonPath('candidates', [])
            ->assertJsonPath('charts_on_number', 1);
        $this->assertSame(0, AuditLog::where('action', AuditAction::View)->where('subject_id', $jordan->id)->count());   // no chart was shown
    }

    public function test_a_request_says_whether_the_caller_was_confirmed_and_whether_the_patient_is_new(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 16:00', 'UTC'));
        $visit = $this->requested();
        $call = AgentConversation::factory()->create(['organization_id' => $this->clinic->id]);
        $visit->update(['booked_by_type' => Actor::Agent, 'agent_conversation_id' => $call->id]);
        $context = fn () => $this->get('/inbox?tab=approvals')->assertOk()->inertiaProps('items.data.0.context');

        // booked on a call for a chart the caller's details matched, never proved: the warning leads
        $this->assertSame([
            ['text' => "Caller's details matched this chart; who they are wasn't confirmed", 'tone' => 'warning'],
            ['text' => 'New patient', 'tone' => null],
        ], $context());

        Appointment::factory()->create([
            'organization_id' => $this->clinic->id, 'patient_id' => $visit->patient_id, 'status' => AppointmentStatus::Completed,
            'starts_at' => CarbonImmutable::parse('2026-11-03 17:00', 'UTC'), 'ends_at' => CarbonImmutable::parse('2026-11-03 17:50', 'UTC'),
            'completed_at' => CarbonImmutable::parse('2026-11-03 17:50', 'UTC'),
        ]);
        $call->identityVerifications()->create(['organization_id' => $this->clinic->id, 'patient_id' => $visit->patient_id, 'method' => VerificationMethod::SmsCode, 'is_successful' => true, 'risk_signals' => []]);

        $this->assertSame([
            ['text' => 'Returning · last visit Nov 3', 'tone' => null],
            ['text' => 'Confirmed by texted code', 'tone' => null],
        ], $context());
    }

    public function test_a_callback_says_how_the_last_try_went_and_when_the_patient_is_next_seen(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 16:00', 'UTC'));
        $visit = $this->requested();   // the clinic's location (Denver) and a visit on Friday
        $visit->update(['status' => AppointmentStatus::Confirmed]);
        $task = $this->task(TaskPriority::High, 'Wants to move sessions', ['patient_id' => $visit->patient_id]);
        $this->post("/inbox/tasks/{$task->ulid}/outcome", ['outcome' => 'no_answer']);
        $this->unknownCaller('Sam');

        $this->get('/inbox?tab=callbacks')->assertInertia(fn (Assert $page) => $page
            ->where('items.data.0.context', [['text' => 'Not on file', 'tone' => null]])
            ->where('items.data.1.context', [
                ['text' => 'No answer 9:00 AM', 'tone' => null],
                ['text' => 'Next visit Fri 9:00 AM', 'tone' => null],
            ]));
    }

    public function test_approving_requests_confirms_them_and_texts_each_patient(): void
    {
        $visit = $this->requested();

        $this->post('/inbox/requests/approve', ['appointments' => [$visit->ulid]])->assertSessionHas('success');

        $visit->refresh();
        $this->assertSame(AppointmentStatus::Confirmed, $visit->status);
        $this->assertSame(auth()->id(), $visit->approved_by_user_id);
        $this->assertStringContainsString('Calm Mind: You have an appointment', PatientMessage::sole()->body);
        $this->assertSame(1, $visit->reminders()->count());
    }

    public function test_declining_a_request_cancels_it_and_asks_the_patient_to_call(): void
    {
        $visit = $this->requested();

        $this->post("/inbox/requests/{$visit->ulid}/decline")->assertSessionHas('success');

        $visit->refresh();
        $this->assertSame(AppointmentStatus::Cancelled, $visit->status);
        $this->assertSame(CancellationParty::Clinic, $visit->cancelled_by_party);
        $this->assertStringContainsString("We couldn't confirm the time you asked for", PatientMessage::sole()->body);
        $this->assertSame('Declined', $this->requestTask($visit)->resolution);
        $this->post("/inbox/requests/{$visit->ulid}/decline")->assertSessionHas('warning', 'Already answered: Declined.');   // answered twice at once: said, not done again
    }

    public function test_a_request_no_one_answers_in_time_is_answered_as_the_clinic_chose(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 18:00', 'UTC'));   // 11 AM in Denver: texts go at once
        $offered = $this->requested();
        $tooLate = $this->requested();
        $tooLate->update(['starts_at' => now()->subMinute(), 'ends_at' => now()->addMinutes(49)]);
        $stillWaiting = $this->requested();
        Task::where('task_type', TaskType::BookingApproval)->update(['due_at' => now()->subMinute()]);
        $this->requestTask($stillWaiting)->update(['due_at' => now()->addHour()]);

        $this->artisan('appointments:answer-overdue-requests')->assertSuccessful();

        // by default: other times to pick from, on a call-back that waits for the pick
        $this->assertSame(AppointmentStatus::Cancelled, $offered->fresh()->status);
        $this->assertSame('No one answered in time: other times texted to pick from', $this->requestTask($offered)->resolution);
        $this->assertStringContainsString('Tap to pick one', PatientMessage::where('patient_id', $offered->patient_id)->sole()->body);
        $this->assertSame(TaskStatus::Waiting, Task::where('task_type', TaskType::Callback)->where('patient_id', $offered->patient_id)->sole()->status);
        $this->assertSame(AppointmentStatus::Expired, $tooLate->fresh()->status);   // closed: a text now would come too late
        $this->assertFalse(PatientMessage::where('patient_id', $tooLate->patient_id)->exists());
        $this->assertSame(AppointmentStatus::Requested, $stillWaiting->fresh()->status);

        $this->setOrganizationSettings($this->clinic, ['unanswered_request' => 'decline']);
        $this->requestTask($stillWaiting)->update(['due_at' => now()->subMinute()]);
        $this->artisan('appointments:answer-overdue-requests')->assertSuccessful();
        $this->assertStringContainsString("We couldn't confirm the time you asked for", PatientMessage::where('patient_id', $stillWaiting->patient_id)->sole()->body);
        $this->assertSame('Declined: no one answered in time', $this->requestTask($stillWaiting)->resolution);

        // "approve": only a returning patient the calendar alone held back; a new one still gets times
        $this->setOrganizationSettings($this->clinic, ['unanswered_request' => 'approve']);
        $check = fn (string $key, bool $passed) => ['key' => $key, 'label' => $key, 'passed' => $passed];
        $returning = $this->requested();
        $returning->update(['approval_checks' => [$check('confirmed_caller', true), $check('seen_recently', true), $check('under_upcoming_limit', false)]]);
        $newPatient = $this->requested();
        $newPatient->update(['approval_checks' => [$check('confirmed_caller', true), $check('seen_recently', false)]]);
        Task::where('task_type', TaskType::BookingApproval)->open()->update(['due_at' => now()->subMinute()]);
        $this->artisan('appointments:answer-overdue-requests')->assertSuccessful();

        $returning->refresh();
        $this->assertSame(AppointmentStatus::Confirmed, $returning->status);
        $this->assertSame(AutoApprovalReason::NoAnswerInTime, $returning->auto_approved_because);
        $this->assertNull($returning->approved_by_user_id);
        $this->assertSame(AppointmentStatus::Cancelled, $newPatient->fresh()->status);
        $this->assertSame('No one answered in time: other times texted to pick from', $this->requestTask($newPatient)->resolution);
    }

    public function test_a_time_that_cant_be_kept_any_more_is_not_approved(): void
    {
        $visit = $this->requested();
        ProviderAbsence::create(['organization_id' => $this->clinic->id, 'provider_id' => $visit->provider_id, 'starts_at' => $visit->starts_at->copy()->startOfDay(), 'ends_at' => $visit->starts_at->copy()->addDay()->startOfDay()]);

        $this->post('/inbox/tasks/'.$this->requestTask($visit)->ulid)->assertJsonPath('request.cant_keep', "{$visit->provider->first_name} {$visit->provider->last_name} is off then");
        $this->post('/inbox/requests/approve', ['appointments' => [$visit->ulid]])->assertSessionHas('warning', fn (string $message) => str_contains($message, 'is off then: offer other times or decline.'));
        $this->assertSame(AppointmentStatus::Requested, $visit->fresh()->status);
    }

    public function test_an_answer_a_text_cant_carry_becomes_a_call_and_one_made_at_night_waits_for_morning(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 05:00', 'UTC'));   // 10 PM in Denver
        $noTexts = $this->requested();
        $noTexts->patient->phones()->update(['can_receive_sms' => false]);
        $atNight = $this->requested();
        Task::where('task_type', TaskType::BookingApproval)->update(['due_at' => now()->subMinute()]);

        $this->artisan('appointments:answer-overdue-requests')->assertSuccessful();

        // the patient who takes no texts: a person calls, with what the text would have said
        $call = Task::where('task_type', TaskType::Callback)->where('patient_id', $noTexts->patient_id)->sole();
        $this->assertSame(TaskPriority::High, $call->priority);
        $this->assertStringContainsString("We couldn't confirm the time you asked for", $call->comments()->sole()->body);

        // the other: kept, not sent, until the clinic's texting hours start (8 AM Denver)
        $waiting = PatientMessage::where('patient_id', $atNight->patient_id)->sole();
        $this->assertSame(MessageStatus::Queued, $waiting->status);
        $this->assertTrue($waiting->send_after->equalTo(CarbonImmutable::parse('2026-12-02 08:00', 'America/Denver')));

        $this->travelTo(CarbonImmutable::parse('2026-12-02 08:00', 'America/Denver'));
        $this->artisan('messages:send-queued')->assertSuccessful();
        $this->assertSame(MessageStatus::Sent, $waiting->fresh()->status);
    }

    public function test_messages_that_waited_go_out_in_batches_once_and_a_lost_batch_becomes_calls(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 05:00', 'UTC'));   // 10 PM in Denver: both answers wait for morning
        $visits = [$this->requested(), $this->requested()];
        Task::where('task_type', TaskType::BookingApproval)->update(['due_at' => now()->subMinute()]);
        $this->artisan('appointments:answer-overdue-requests')->assertSuccessful();

        Queue::fake([DeliverQueuedMessages::class]);
        $this->travelTo(CarbonImmutable::parse('2026-12-02 08:00', 'America/Denver'));
        $this->artisan('messages:send-queued')->assertSuccessful();
        $this->artisan('messages:send-queued')->assertSuccessful();   // a minute on: what a batch holds isn't queued again

        Queue::assertPushed(DeliverQueuedMessages::class, 1);
        $batch = Queue::pushed(DeliverQueuedMessages::class)->sole();
        $this->assertCount(2, $batch->messageIds);

        // the worker died with them unsent: they had to reach the client, so a person calls each
        $batch->failed(null);
        $this->assertSame([MessageStatus::Failed], PatientMessage::pluck('status')->unique()->values()->all());
        $this->assertSame(2, Task::where('task_type', TaskType::Callback)->whereIn('patient_id', array_column($visits, 'patient_id'))->count());
    }

    public function test_a_request_about_to_run_out_is_raised_and_the_clinic_texted_once(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 18:00', 'UTC'));   // 11 AM in Denver
        $this->setOrganizationSettings($this->clinic, ['request_alert_phone' => '+18015550111']);
        $visit = $this->requested();
        $this->requestTask($visit)->update(['due_at' => now()->addMinutes(40)]);
        $texts = new \ArrayObject;
        $this->mock(SmsService::class)->shouldReceive('send')->andReturnUsing(fn (int $organizationId, string $to, string $body) => ($texts[] = compact('to', 'body')) ? 'sms' : '');

        $this->artisan('appointments:escalate-requests')->assertSuccessful();
        $this->artisan('appointments:escalate-requests')->assertSuccessful();   // once each

        $task = $this->requestTask($visit);
        $this->assertSame(TaskPriority::High, $task->priority);
        $this->assertNotNull($task->escalated_at);
        $this->assertCount(1, $texts);
        $this->assertSame('+18015550111', $texts[0]['to']);
        $this->assertSame('Calm Mind: a visit request needs an answer within the hour. Open the inbox (Approvals).', $texts[0]['body']);   // nothing about the patient

        $this->setOrganizationSettings($this->clinic, ['request_alert_minutes' => 120]);   // the clinic's own lead time
        $later = $this->requested();
        $this->requestTask($later)->update(['due_at' => now()->addMinutes(100)]);
        $this->artisan('appointments:escalate-requests')->assertSuccessful();
        $this->assertSame('Calm Mind: a visit request needs an answer within 2 hours. Open the inbox (Approvals).', $texts[1]['body']);
    }

    public function test_a_request_raised_at_night_is_texted_to_the_clinic_when_texting_hours_start(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 05:00', 'UTC'));   // 10 PM in Denver
        $this->setOrganizationSettings($this->clinic, ['request_alert_phone' => '+18015550111']);
        $overdue = $this->requested();
        $soon = $this->requested();
        $this->requestTask($overdue)->update(['due_at' => CarbonImmutable::parse('2026-12-02 07:30', 'America/Denver')->utc()]);
        $this->requestTask($soon)->update(['due_at' => CarbonImmutable::parse('2026-12-02 08:30', 'America/Denver')->utc()]);
        $texts = new \ArrayObject;
        $this->mock(SmsService::class)->shouldReceive('send')->andReturnUsing(fn (int $organizationId, string $to, string $body) => ($texts[] = $body) ? 'sms' : '');

        $this->travelTo(CarbonImmutable::parse('2026-12-02 07:00', 'America/Denver'));
        $this->artisan('appointments:escalate-requests')->assertSuccessful();
        $this->assertSame(TaskPriority::High, $this->requestTask($overdue)->priority);   // raised at once, at any hour
        $this->assertCount(0, $texts);   // nobody is texted before 8 AM

        $this->travelTo(CarbonImmutable::parse('2026-12-02 08:00', 'America/Denver'));
        $this->artisan('appointments:escalate-requests')->assertSuccessful();
        $this->artisan('appointments:escalate-requests')->assertSuccessful();
        $this->assertSame(['Calm Mind: 2 visit requests need an answer soon: 1 past due. Open the inbox (Approvals).'], $texts->getArrayCopy());   // once, both together
        $this->assertNotNull($this->requestTask($soon)->escalation_texted_at);
    }

    public function test_texts_that_cant_reach_a_patient_add_up_on_one_call(): void
    {
        $patient = $this->textablePatient();
        $earlier = Task::factory()->create(['organization_id' => $this->clinic->id, 'work_queue_id' => WorkQueue::frontDesk($this->clinic->id)->id, 'patient_id' => $patient->id, 'task_type' => TaskType::Callback, 'title' => 'Wants to ask about billing', 'status' => TaskStatus::Open, 'priority' => TaskPriority::Normal, 'due_at' => now()->addDay()]);

        $call = app(CallInstead::class)->handle($patient, 'Your visit is cancelled.', 'no number takes texts');
        app(CallInstead::class)->handle($patient, 'Your request was declined.', 'the text failed');

        $this->assertTrue($call->is($earlier));
        $this->assertSame(1, Task::where('task_type', TaskType::Callback)->where('patient_id', $patient->id)->count());
        $call->refresh();
        $this->assertSame("Wants to ask about billing · also tell them what a text couldn't", $call->title);
        $this->assertSame(TaskPriority::High, $call->priority);
        $this->assertFalse($call->due_at->isFuture());   // due now
        $this->assertSame(2, $call->comments()->count());
    }

    public function test_a_patient_withdraws_a_request_from_its_text_and_it_leaves_the_inbox(): void
    {
        $visit = $this->requested();
        $text = app(MessageAboutAppointment::class)->handle($visit, MessageKind::Booked)->sole();
        $this->assertStringContainsString("We'll confirm it soon. See or withdraw it:", $text->body);
        preg_match('#/v/([A-Za-z0-9]{40})#', $text->body, $link);

        $this->get("/v/{$link[1]}")->assertInertia(fn (Assert $page) => $page->where('visit.status', 'requested')->where('visit.late_cancel', null));
        $this->post("/v/{$link[1]}/cancel")->assertSessionHas('success', 'Your request is withdrawn. Call or book again any time.');

        $this->assertSame(AppointmentStatus::Cancelled, $visit->fresh()->status);
        $this->assertSame('Withdrawn by the patient', $this->requestTask($visit)->resolution);
        $this->get('/inbox?tab=approvals')->assertInertia(fn (Assert $page) => $page->has('items.data', 0));
    }

    public function test_a_type_switched_to_no_approval_can_approve_what_waits_for_it(): void
    {
        $visit = $this->requested();
        $type = $visit->appointmentType;
        $type->update(['approval_policy' => ApprovalPolicy::Always]);

        $this->get('/settings/visit-types')->assertInertia(fn (Assert $page) => $page->where('types.data.0.waiting_requests', 1));
        $this->put("/settings/visit-types/{$type->code}", [
            ...$type->only('name', 'code', 'default_duration_minutes', 'buffer_before_minutes', 'buffer_after_minutes', 'max_days_ahead', 'color'),
            'category' => $type->category->value, 'audience' => $type->audience->value, 'allowed_visit_mode' => $type->allowed_visit_mode->value, 'min_notice_hours' => 0,
            'color' => config('ui.calendar_colors')[0], 'approval_policy' => 'never', 'approve_waiting' => true, 'providers' => [$visit->provider->ulid],
        ])->assertSessionHas('success', "{$type->name} saved. 1 waiting request approved.");

        $this->assertSame(AppointmentStatus::Confirmed, $visit->fresh()->status);
        $this->assertSame('Approved', $this->requestTask($visit)->resolution);
    }

    public function test_other_times_are_shown_first_and_only_the_kept_ones_are_texted(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 18:00', 'UTC'));
        $visit = $this->requested();

        $preview = $this->postJson("/inbox/requests/{$visit->ulid}/offer-times/preview")->assertOk()->json();
        $this->assertGreaterThanOrEqual(2, count($preview['times']));
        $this->assertStringContainsString('Tap to pick one', $preview['message']);
        $this->assertSame(0, PatientMessage::count());   // nothing sent yet

        $kept = array_slice($preview['times'], 0, 2);
        $this->post("/inbox/requests/{$visit->ulid}/offer-times", ['times' => $kept])->assertSessionHas('success');

        $this->assertSame(AppointmentStatus::Cancelled, $visit->fresh()->status);
        $this->assertSame(2, SlotOffer::count());
        $this->assertSame(array_column($kept, 'starts_at'), SlotOffer::orderBy('starts_at')->get()->map(fn ($offer) => $offer->starts_at->toIso8601String())->all());   // exactly the kept ones
        $this->assertStringContainsString('Tap to pick one', PatientMessage::sole()->body);
    }

    public function test_what_the_clinics_rules_approved_is_listed_and_can_still_be_turned_down(): void
    {
        $visit = $this->requested();
        $this->requestTask($visit)->delete();
        $visit->update(['status' => AppointmentStatus::Confirmed, 'approved_at' => now(), 'auto_approved_because' => AutoApprovalReason::ReturningPatient]);
        app(VisitRequestTask::class)->approvedByRules($visit, Actor::Agent);   // as BookAppointment does

        $this->get('/inbox?tab=approvals')->assertInertia(fn (Assert $page) => $page->has('items.data', 0)->where('autoApprovedCount', 1));
        $this->get('/inbox?tab=approvals&show=auto')->assertInertia(fn (Assert $page) => $page->where('showAutoApproved', true)->where('items.data.0.auto_approved', 'Returning patient, confirmed on the call'));

        $this->post("/inbox/requests/{$visit->ulid}/withdraw")->assertSessionHas('success');
        $this->assertSame(AppointmentStatus::Cancelled, $visit->fresh()->status);
        $this->assertSame(CancellationParty::Clinic, $visit->fresh()->cancelled_by_party);
        $this->assertStringContainsString('we need to cancel your appointment', PatientMessage::sole()->body);
        $this->post("/inbox/requests/{$visit->ulid}/withdraw")->assertStatus(409);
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
