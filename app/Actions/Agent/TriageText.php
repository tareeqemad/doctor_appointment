<?php

namespace App\Actions\Agent;

use App\Enums\Channel;
use App\Enums\ConversationOutcome;
use App\Enums\ConversationStatus;
use App\Enums\Direction;
use App\Enums\EscalationRuleType;
use App\Enums\HandoffMode;
use App\Enums\HandoffReason;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Http\Resources\Agent\SafetyRuleResource;
use App\Models\AgentConversation;
use App\Models\AgentEscalationRule;
use App\Models\AgentHandoff;
use App\Models\Organization;
use App\Models\PatientMessage;
use App\Models\Task;
use App\Services\Pulse\PulseModel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A patient's text waiting for a person (TextToInbox) is still read for a crisis, once: the model
 * checks it against the clinic's approved red-flag rules.
 *
 *  - A crisis goes the way a crisis call does: an SMS conversation handed off with a red flag on the
 *    text's task, which becomes urgent and due now; the on-call clinician is texted (AlertClinician);
 *    and every place that looks for a recent crisis sees it (DecideApproval pauses booking at once).
 *  - Declined by the model (most often a text about self-harm): nobody can tell it isn't a crisis,
 *    so the task becomes urgent for a person to read now. The clinician isn't texted: no rule matched.
 *  - Not a crisis: nothing changes.
 */
class TriageText
{
    private const INSTRUCTIONS = <<<'TEXT'
        You read a text a patient sent to a mental health clinic, and decide whether it matches one of the clinic's safety rules (red flags), listed below. Answer as JSON.
        - crisis: true when the text matches a rule, or when someone may be in danger.
        - rule: the matching rule's "rule" id, or "" when none matches.
        - summary: one sentence for the clinician, about what the text says (no advice).
        When unsure, say crisis: true: a person reads it either way, and a missed crisis costs more than a false one.
        TEXT;

    public function __construct(private PulseModel $model, private AlertClinician $alertClinician) {}

    public function handle(PatientMessage $text): void
    {
        $rules = AgentEscalationRule::where('is_active', true)->whereNotNull('approved_at')->where('rule_type', EscalationRuleType::RedFlag)->orderBy('id')->get();
        if ($text->triaged_at !== null || $text->task_id === null || $rules->isEmpty() || ! $this->model->isConfigured()) {
            return;   // read already, nobody to tell, or nothing approved to read it against (Settings → Pulse safety)
        }

        $decided = $this->read($text, $rules);
        $isCrisis = $decided !== null && (bool) $decided['crisis'];
        $rule = $isCrisis ? $rules->firstWhere('ulid', $decided['rule'] ?? '') : null;
        $task = DB::transaction(function () use ($text, $decided, $isCrisis, $rule) {
            $text = PatientMessage::query()->with('task')->lockForUpdate()->findOrFail($text->id);
            if ($text->triaged_at !== null) {
                return null;   // another worker read it first
            }
            $text->update(['triaged_at' => now()]);

            return match (true) {
                $decided === null => $this->askAPerson($text->task),
                $isCrisis => $this->crisis($text, $text->task, $rule, $decided['summary'] ?? null),
                default => null,
            };
        });

        if ($isCrisis && $task !== null) {   // once it's saved: the clinician, like after a crisis call
            $clinic = Organization::current();
            $this->alertClinician->handle($clinic, $rule, $task->callback_phone, $clinic->timezone);
        }
    }

    /**
     * @param  Collection<int, AgentEscalationRule>  $rules
     * @return array{crisis: bool, rule: string, summary: string}|null null when the model declined
     */
    private function read(PatientMessage $text, Collection $rules): ?array
    {
        return $this->model->decide(
            [['type' => 'text', 'text' => self::INSTRUCTIONS."\n\nThe clinic's safety rules:\n".json_encode(SafetyRuleResource::collection($rules)->resolve(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]],
            $text->body,
            [
                'type' => 'object',
                'properties' => ['crisis' => ['type' => 'boolean'], 'rule' => ['type' => 'string'], 'summary' => ['type' => 'string']],
                'required' => ['crisis', 'rule', 'summary'],
                'additionalProperties' => false,
            ],
        );
    }

    private function crisis(PatientMessage $text, Task $task, ?AgentEscalationRule $rule, ?string $summary): Task
    {
        $conversation = AgentConversation::create([
            'patient_id' => $text->patient_id,
            'channel' => Channel::Sms,
            'direction' => Direction::Inbound,
            'caller_phone_hash' => $task->callback_phone_hash,
            'status' => ConversationStatus::Ended,
            'outcome' => ConversationOutcome::HandedOff,
            'summary' => $summary,
            'llm_model' => config('services.anthropic.model'),
            'ended_at' => now(),
        ]);
        AgentHandoff::create([
            'agent_conversation_id' => $conversation->id,
            'task_id' => $task->id,
            'handoff_mode' => HandoffMode::Callback,
            'reason_code' => HandoffReason::RedFlag,
            'agent_escalation_rule_id' => $rule?->id,
        ]);
        $this->urgent($task, 'Pulse read a text as a crisis'.($summary ? ": {$summary}" : '.'));

        return $task;
    }

    private function askAPerson(Task $task): Task
    {
        $this->urgent($task, "Pulse couldn't read a text for a crisis: read it now.");

        return $task;
    }

    private function urgent(Task $task, string $note): void
    {
        $task->update(['priority' => TaskPriority::Stat, 'due_at' => now(), 'status' => $task->status === TaskStatus::Waiting ? TaskStatus::Open : $task->status]);
        $task->comments()->create(['body' => $note]);
    }
}
