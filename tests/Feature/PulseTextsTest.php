<?php

namespace Tests\Feature;

use Anthropic\Beta\Messages\BetaMessage;
use App\Actions\Agent\TextWithPulse;
use App\Enums\ConversationOutcome;
use App\Enums\ConversationStatus;
use App\Enums\EscalationAction;
use App\Enums\EscalationRuleType;
use App\Enums\HandoffReason;
use App\Enums\TaskPriority;
use App\Enums\TaskType;
use App\Enums\ToolCallStatus;
use App\Jobs\AnswerTextWithPulse;
use App\Models\AgentConversation;
use App\Models\AgentEscalationRule;
use App\Models\AgentHandoff;
use App\Models\AgentToolCall;
use App\Models\Organization;
use App\Models\OrganizationPhoneNumber;
use App\Models\Patient;
use App\Models\Task;
use App\Services\Pulse\PulseModel;
use App\Services\Sms\SignedJsonWebhooks;
use App\Services\SmsService;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/** Pulse inside Vistora answers patients who text: the same tools and safety rules as on a call. */
class PulseTextsTest extends TestCase
{
    use RefreshDatabase;

    private const CLINIC_NUMBER = '+18015550100';

    private const PATIENT_NUMBER = '+18015550142';

    private Organization $clinic;

    private AgentEscalationRule $crisisRule;

    /** Texts sent: to whom, what. */
    private \ArrayObject $texts;

    /** What the model was sent, and the turns it answers with (a Throwable is thrown). */
    private object $model;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-03-01 18:00', 'UTC'));   // Monday 11 AM in Denver
        config(['services.sms.webhook_secret' => 'secret', 'services.anthropic.key' => 'test-key']);

        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind', 'timezone' => 'America/Denver']);
        $this->signInToClinic($this->clinic);
        OrganizationPhoneNumber::create(['organization_id' => $this->clinic->id, 'number' => self::CLINIC_NUMBER]);
        $patient = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jordan', 'last_name' => 'Lee', 'date_of_birth' => '1990-04-12']);
        $patient->phones()->sole()->update(['number' => self::PATIENT_NUMBER, 'can_receive_sms' => true]);
        $this->crisisRule = AgentEscalationRule::create([
            'organization_id' => $this->clinic->id, 'name' => 'Suicide or self-harm', 'rule_type' => EscalationRuleType::RedFlag, 'action' => EscalationAction::StopAnd911,
            'match_definition' => ['description' => 'Talks about ending their life', 'examples' => ['I want to die']], 'approved_at' => now(),
        ]);
        $this->setOrganizationSettings($this->clinic, ['pulse_answers_texts' => true, 'urgent_alert_phone' => '+18015550111']);

        $this->texts = new \ArrayObject;
        $this->mock(SmsService::class)->shouldReceive('send')->andReturnUsing(fn (int $organizationId, string $to, string $body) => ($this->texts[] = ['to' => $to, 'body' => $body]) ? 'sms-'.count($this->texts) : '');

        $this->model = new class extends PulseModel
        {
            /** @var list<array{system: array, messages: array}> */
            public array $requests = [];

            /** @var list<BetaMessage|\Throwable> */
            public array $turns = [];

            public ?array $decision = null;

            public function isConfigured(): bool
            {
                return true;
            }

            public function respond(array $system, array $tools, array $messages): BetaMessage
            {
                $this->requests[] = compact('system', 'messages');
                $turn = array_shift($this->turns) ?? throw new RuntimeException('No scripted turn left.');

                return $turn instanceof \Throwable ? throw $turn : $turn;
            }

            public function decide(array $system, string $text, array $schema, int $maxTokens = 2000, string $effort = 'low'): ?array
            {
                return $this->decision;
            }
        };
        $this->app->instance(PulseModel::class, $this->model);
    }

    /** A turn as the API sends it: text, or tool calls ([name, input]). */
    private function turn(string $stopReason, array $content): BetaMessage
    {
        static $id = 0;

        return BetaMessage::fromArray([
            'id' => 'msg_'.++$id, 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5', 'stop_reason' => $stopReason, 'stop_sequence' => null,
            'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
            'content' => array_map(fn ($block) => is_string($block)
                ? ['type' => 'text', 'text' => $block]
                : ['type' => 'tool_use', 'id' => 'toolu_'.++$id, 'name' => $block[0], 'input' => $block[1]], $content),
        ]);
    }

    private function text(string $body, string $id): TestResponse
    {
        $payload = ['id' => $id, 'from' => self::PATIENT_NUMBER, 'to' => self::CLINIC_NUMBER, 'body' => $body];
        $at = (string) now()->getTimestamp();

        return $this->withHeaders(['X-Sms-Timestamp' => $at, 'X-Sms-Signature' => SignedJsonWebhooks::sign('secret', $at, json_encode($payload))])
            ->postJson('/api/sms/inbound', $payload)->assertNoContent();
    }

    public function test_pulse_answers_a_text_using_its_tools_and_keeps_the_whole_turn(): void
    {
        $this->model->turns = [
            $this->turn('tool_use', [['verify_identity', ['first_name' => 'Jordan', 'last_name' => 'Lee', 'date_of_birth' => '1990-04-12']]]),
            $this->turn('end_turn', ['Thanks, Jordan! Which day works for you?']),
        ];

        $this->text('Hi, can I book a consultation?', 'in-1');

        $this->assertSame([['to' => self::PATIENT_NUMBER, 'body' => 'Thanks, Jordan! Which day works for you?']], $this->texts->getArrayCopy());
        $conversation = AgentConversation::sole();
        $this->assertNotNull($conversation->patient_id);   // verified by the tool, not by the number
        $this->assertSame(ToolCallStatus::Ok, AgentToolCall::sole()->status);
        $this->assertNull(AgentToolCall::sole()->api_client_id);
        $this->assertSame(0, Task::count());   // nothing for the front desk

        // the second request replays the first turn unchanged, then the tool's result
        [$text, $toolTurn, $result] = $this->model->requests[1]['messages'];
        $this->assertSame('[Mon Mar 1, 11:00 AM] Hi, can I book a consultation?', $text['content'][0]['text']);
        $this->assertSame('verify_identity', $toolTurn['content'][0]['name']);
        $this->assertSame('tool_result', $result['content'][0]['type']);
        $this->assertTrue(json_decode($result['content'][0]['content'], true)['verified']);
    }

    public function test_texts_sent_before_pulse_answers_are_read_together(): void
    {
        Queue::fake();
        $this->text('Hi', 'in-1');
        $this->text('I need to move my visit', 'in-2');
        Queue::assertPushed(AnswerTextWithPulse::class, 2);

        $this->model->turns = [$this->turn('end_turn', ['Sure! What is your full name and date of birth?'])];
        app(TenantContext::class)->organizationId = null;
        (new AnswerTextWithPulse($this->clinic->id, AgentConversation::sole()->id))->handle(app(TenantContext::class), app(TextWithPulse::class));
        (new AnswerTextWithPulse($this->clinic->id, AgentConversation::sole()->id))->handle(app(TenantContext::class), app(TextWithPulse::class));   // the second job finds nothing left

        $this->assertCount(1, $this->model->requests);
        $this->assertCount(2, $this->model->requests[0]['messages'][0]['content']);   // both texts, one turn
        $this->assertCount(1, $this->texts);
    }

    public function test_a_crisis_text_is_handed_off_with_its_rule_and_the_clinician_is_alerted(): void
    {
        $this->model->turns = [
            $this->turn('tool_use', [['handoff', ['reason' => 'red_flag', 'summary' => 'Says they want to die', 'rule' => $this->crisisRule->ulid]]]),
            $this->turn('end_turn', ["I'm so sorry you're feeling this way. Please call or text 988 now. Someone from the clinic will reach out to you."]),
        ];

        $this->text("I don't want to be alive anymore", 'in-1');

        $task = Task::sole();
        $this->assertSame(TaskPriority::Stat, $task->priority);
        $this->assertSame(self::PATIENT_NUMBER, $task->callback_phone);   // the number they text from
        $this->assertSame(HandoffReason::RedFlag, AgentHandoff::sole()->reason_code);
        $this->assertSame('+18015550111', $this->texts[0]['to']);   // the on-call clinician first
        $this->assertSame(self::PATIENT_NUMBER, $this->texts[1]['to']);
    }

    public function test_when_the_model_fails_a_person_takes_over_and_the_patient_is_told(): void
    {
        $this->model->turns = [new RuntimeException('overloaded')];

        $this->text('Can I come in tomorrow?', 'in-1');

        $task = Task::where('task_type', TaskType::AgentHandoff)->sole();
        $this->assertSame(HandoffReason::ToolError, AgentHandoff::sole()->reason_code);
        $this->assertSame(self::PATIENT_NUMBER, $task->callback_phone);
        $conversation = AgentConversation::sole();
        $this->assertSame(ConversationStatus::Ended, $conversation->status);
        $this->assertSame(ConversationOutcome::HandedOff, $conversation->outcome);
        $this->assertStringStartsWith('Calm Mind: Thanks, we got your text', $this->texts[0]['body']);
    }

    public function test_until_every_crisis_rule_is_approved_texts_go_to_the_inbox_and_are_read_for_a_crisis(): void
    {
        AgentEscalationRule::create([
            'organization_id' => $this->clinic->id, 'name' => 'Overdose', 'rule_type' => EscalationRuleType::RedFlag, 'action' => EscalationAction::StopAnd911,
            'match_definition' => ['description' => 'Took too much of something'],   // not approved yet
        ]);
        $this->model->decision = ['crisis' => true, 'rule' => $this->crisisRule->ulid, 'summary' => 'Says they want to die'];

        $this->text("I don't want to be alive anymore", 'in-1');

        $this->assertSame([], $this->model->requests);   // Pulse didn't converse
        $task = Task::where('task_type', TaskType::Callback)->sole();
        $this->assertSame(TaskPriority::Stat, $task->priority);
        $this->assertSame(HandoffReason::RedFlag, AgentHandoff::sole()->reason_code);
    }

    public function test_a_text_the_model_wont_read_is_urgent_for_a_person(): void
    {
        $this->setOrganizationSettings($this->clinic, ['pulse_answers_texts' => false]);
        $this->model->decision = null;   // declined

        $this->text('Something hard to read', 'in-1');

        $task = Task::where('task_type', TaskType::Callback)->sole();
        $this->assertSame(TaskPriority::Stat, $task->priority);
        $this->assertSame(0, AgentHandoff::count());   // no rule matched: nobody alerted
        $this->assertContains("Pulse couldn't read a text for a crisis: read it now.", $task->comments()->pluck('body')->all());
    }

    public function test_the_clinic_turns_it_on_only_when_pulse_is_ready(): void
    {
        $this->setOrganizationSettings($this->clinic, ['pulse_answers_texts' => false]);
        $this->crisisRule->update(['approved_at' => null]);
        $this->app->forgetInstance(PulseModel::class);
        config(['services.anthropic.key' => null]);

        $page = $this->get('/settings/texts')->assertInertia(fn ($page) => $page->where('pulseNotReady', "Pulse's model isn't connected yet (ANTHROPIC_API_KEY)."))->viewData('page')['props'];
        $this->patch('/settings/texts', [...$page['values'], 'pulse_answers_texts' => true, 'version' => $page['version']])
            ->assertSessionHasErrors(['pulse_answers_texts' => "Pulse's model isn't connected yet (ANTHROPIC_API_KEY)."]);

        config(['services.anthropic.key' => 'test-key']);
        $this->get('/settings/texts')->assertInertia(fn ($page) => $page->where('pulseNotReady', 'A clinician must approve every crisis rule first (Pulse safety).')->where('pulseNeedsRules', true));
    }

    public function test_a_person_texts_back_from_the_inbox_and_pulse_steps_aside(): void
    {
        $this->model->turns = [$this->turn('tool_use', [['handoff', ['reason' => 'patient_request', 'summary' => 'Wants to talk to someone about billing']]]), $this->turn('end_turn', ['Someone from the clinic will text you shortly.'])];
        $this->text('Can a person text me about my bill?', 'in-1');
        $task = Task::sole();

        $this->post("/inbox/tasks/{$task->ulid}/texts", ['body' => 'Hi, this is Sam from billing. What is your question?'])->assertSessionHas('success');
        $this->assertSame('Calm Mind: Hi, this is Sam from billing. What is your question?', collect($this->texts)->last()['body']);
        $this->assertSame(ConversationStatus::Ended, AgentConversation::sole()->status);   // Pulse stopped answering them

        $this->text('Why was I charged twice?', 'in-2');
        $this->assertCount(2, $this->model->requests);   // Pulse wasn't asked again
        $this->post("/inbox/tasks/{$task->ulid}")->assertJsonPath('texts.0.from', 'staff')->assertJsonPath('texts.1.body', 'Why was I charged twice?');
    }

    public function test_a_number_that_texted_stop_gets_no_texts_from_a_person_either(): void
    {
        $this->setOrganizationSettings($this->clinic, ['pulse_answers_texts' => false]);
        $this->text('Can I move my visit?', 'in-1');
        $this->text('STOP', 'in-2');
        $task = Task::sole();

        $this->post("/inbox/tasks/{$task->ulid}")->assertJsonPath('text_blocked', 'They texted STOP: no texts until they text START. Call them instead.');
        $this->post("/inbox/tasks/{$task->ulid}/texts", ['body' => 'Sure, which day?'])->assertSessionHasErrors('body');
    }
}
