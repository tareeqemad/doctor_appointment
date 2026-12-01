<?php

namespace Tests\Feature;

use App\Actions\Settings\InstallDefaultEscalationRules;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\AgentEscalationRule;
use App\Models\ApiClient;
use App\Models\Organization;
use App\Models\Provider;
use App\Models\Task;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Tests\TestCase;

/** Settings → Pulse safety: crisis rules a clinician approves, and the urgent alert in a crisis. */
class PulseSafetyTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        (new InstallDefaultEscalationRules)->handle($this->clinic);
        $this->signInToClinic($this->clinic);
    }

    private function crisisRule(): AgentEscalationRule
    {
        return AgentEscalationRule::firstWhere('name', 'Suicide or self-harm');
    }

    private function wording(AgentEscalationRule $rule, array $overrides = []): array
    {
        return [
            'description' => $rule->match_definition['description'],
            'examples' => $rule->match_definition['examples'],
            'guidance' => $rule->match_definition['guidance'],
            'script_text' => $rule->script_text,
            'action' => $rule->action->value,
            'is_active' => true,
            ...$overrides,
        ];
    }

    /** A request from Pulse: its token and a fresh Idempotency-Key. */
    private function pulse(string $uri, array $body = []): TestResponse
    {
        $this->flushHeaders();

        return $this->withToken('vst_calm')->withHeader('Idempotency-Key', (string) Str::uuid())->postJson($uri, $body);
    }

    private function becomeClinician(): void
    {
        Provider::factory()->for($this->clinic)->create(['user_id' => auth()->id()]);
    }

    public function test_a_new_clinic_starts_with_drafts_and_pulse_is_not_ready(): void
    {
        $this->get('/settings/pulse-safety')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('settings/PulseSafety')
            ->has('rules', count(InstallDefaultEscalationRules::DEFAULTS))
            ->where('rules.0.rule_type', 'red_flag')
            ->where('rules.0.approved', null)
            ->where('isReady', false)
            ->where('canApprove', false));
    }

    public function test_only_a_clinician_approves_and_every_crisis_rule_makes_pulse_ready(): void
    {
        $this->post("/settings/pulse-safety/{$this->crisisRule()->ulid}/approve")->assertForbidden();

        $this->becomeClinician();
        foreach (AgentEscalationRule::where('rule_type', 'red_flag')->get() as $rule) {
            $this->assertFalse(AgentEscalationRule::crisisRulesApproved());
            $this->post("/settings/pulse-safety/{$rule->ulid}/approve")->assertSessionHas('success');
        }

        $this->assertTrue(AgentEscalationRule::crisisRulesApproved());
        $this->assertSame(auth()->id(), $this->crisisRule()->approved_by_user_id);
    }

    public function test_new_wording_needs_approval_again_and_a_crisis_rule_stays_on(): void
    {
        $this->becomeClinician();
        $rule = $this->crisisRule();
        $this->post("/settings/pulse-safety/{$rule->ulid}/approve");

        $this->put("/settings/pulse-safety/{$rule->ulid}", $this->wording($rule, ['script_text' => 'Please call or text 988 now.']))->assertSessionHasNoErrors();

        $rule->refresh();
        $this->assertNull($rule->approved_at);
        $this->assertSame(2, $rule->version);

        $this->put("/settings/pulse-safety/{$rule->ulid}", $this->wording($rule, ['is_active' => false, 'action' => 'callback']))
            ->assertSessionHasErrors(['is_active', 'action']);
    }

    public function test_pulse_gets_only_approved_rules_and_a_crisis_alerts_the_clinician(): void
    {
        $this->becomeClinician();
        $this->post("/settings/pulse-safety/{$this->crisisRule()->ulid}/approve");
        $this->put('/settings/clinic', ['identity_check' => 'code_when_risky', 'show_caller_name' => true, 'slot_step_minutes' => 15, 'late_cancel_hours' => 0, 'reminder_hours' => 24, 'urgent_alert_phone' => '(801) 555-0199'])->assertSessionHasNoErrors();

        ApiClient::create(['organization_id' => $this->clinic->id, 'name' => 'Pulse', 'token_hash' => hash('sha256', 'vst_calm'), 'scopes' => ['agent']]);
        $conversation = $this->pulse('/api/v1/agent/conversations', ['channel' => 'voice', 'llm_model' => 'x'])->json('data.id');

        $this->pulse("/api/v1/agent/conversations/{$conversation}/tools/clinic_info")
            ->assertJsonPath('data.safety_ready', false) // three crisis rules still wait
            ->assertJsonCount(1, 'data.safety_rules')
            ->assertJsonPath('data.safety_rules.0.name', 'Suicide or self-harm');

        $this->mock(SmsService::class)->shouldReceive('send')->once()
            ->with('+18015550199', Mockery::on(fn (string $text) => str_contains($text, 'URGENT · Calm Mind: Pulse took a call about Suicide or self-harm') && str_contains($text, 'Call back: (801) 555-0142.')))
            ->andReturn('sms-1');

        $this->pulse("/api/v1/agent/conversations/{$conversation}/tools/handoff", [
            'reason' => 'red_flag', 'rule' => $this->crisisRule()->ulid, 'callback_phone' => '801-555-0142', 'summary' => 'Crisis script read; caller safe for now.',
        ])->assertOk()->assertJsonPath('data.clinician_alerted', true);

        $task = Task::sole();
        $this->assertSame('Crisis script read; caller safe for now.', $task->title);
        $this->assertSame('+18015550142', $task->callback_phone);
    }

    public function test_a_caller_who_calls_again_adds_to_the_same_task_and_a_crisis_makes_it_urgent(): void
    {
        ApiClient::create(['organization_id' => $this->clinic->id, 'name' => 'Pulse', 'token_hash' => hash('sha256', 'vst_calm'), 'scopes' => ['agent']]);
        $handoff = function (string $reason, string $summary): void {
            $conversation = $this->pulse('/api/v1/agent/conversations', ['channel' => 'voice', 'llm_model' => 'x'])->json('data.id');
            $this->pulse("/api/v1/agent/conversations/{$conversation}/tools/handoff", ['reason' => $reason, 'callback_phone' => '(801) 555-0142', 'summary' => $summary])->assertOk();
        };

        $handoff('patient_request', 'Wants to move Friday.');
        Task::sole()->update(['status' => TaskStatus::Waiting, 'due_at' => now()->addHours(2)]);   // we tried and missed them
        $handoff('red_flag', 'Feeling unsafe tonight.');

        $task = Task::sole();
        $this->assertSame(2, $task->handoffs()->count());
        $this->assertSame(TaskPriority::Stat, $task->priority);
        $this->assertSame(TaskStatus::Open, $task->status);
        $this->assertFalse($task->due_at->isFuture());
        $this->assertSame('Called again: Feeling unsafe tonight.', $task->comments()->sole()->body);
    }
}
