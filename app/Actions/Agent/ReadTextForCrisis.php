<?php

namespace App\Actions\Agent;

use App\Enums\EscalationRuleType;
use App\Enums\TaskPriority;
use App\Http\Resources\Agent\SafetyRuleResource;
use App\Models\AgentEscalationRule;
use App\Models\PatientMessage;
use App\Services\Pulse\PulseModel;

/**
 * A patient's text that went to the inbox (Pulse isn't answering the clinic's texts) is still read
 * for a crisis: the model checks it against the clinic's approved red-flag rules, and TriageText
 * acts on the answer (a crisis takes the crisis-call path).
 *
 * When the model declines to read it (that happens most with texts about self-harm), nobody can tell
 * it isn't a crisis: the task becomes urgent for a person to read now. The clinician is not alerted,
 * since no rule was matched.
 */
class ReadTextForCrisis
{
    private const INSTRUCTIONS = <<<'TEXT'
        You read a text a patient sent to a mental health clinic, and decide whether it matches one of the clinic's safety rules (red flags), listed below. Answer as JSON.
        - crisis: true when the text matches a rule, or when someone may be in danger.
        - rule: the matching rule's "rule" id, or "" when none matches.
        - summary: one sentence for the clinician, about what the text says (no advice).
        When unsure, say crisis: true: a person reads it either way, and a missed crisis costs more than a false one.
        TEXT;

    public function __construct(private PulseModel $model, private TriageText $triage) {}

    public function handle(PatientMessage $text): void
    {
        if ($text->triaged_at !== null || ! $this->model->isConfigured()) {
            return;
        }
        $rules = AgentEscalationRule::where('is_active', true)->whereNotNull('approved_at')->where('rule_type', EscalationRuleType::RedFlag)->orderBy('id')->get();
        if ($rules->isEmpty()) {
            return;   // nothing approved to read it against (Settings → Pulse safety)
        }

        $decided = $this->model->decide(
            [['type' => 'text', 'text' => self::INSTRUCTIONS."\n\nThe clinic's safety rules:\n".json_encode(SafetyRuleResource::collection($rules)->resolve(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]],
            $text->body,
            [
                'type' => 'object',
                'properties' => ['crisis' => ['type' => 'boolean'], 'rule' => ['type' => 'string'], 'summary' => ['type' => 'string']],
                'required' => ['crisis', 'rule', 'summary'],
                'additionalProperties' => false,
            ],
        );

        if ($decided === null) {
            $this->triage->handle($text, false, null, null, config('services.anthropic.model'));
            $text->task?->update(['priority' => TaskPriority::Stat, 'due_at' => now()]);
            $text->task?->comments()->create(['body' => "Pulse couldn't read a text for a crisis: read it now."]);

            return;
        }

        $this->triage->handle(
            $text,
            (bool) $decided['crisis'],
            $rules->firstWhere('ulid', $decided['rule'] ?? ''),
            $decided['summary'] ?? null,
            config('services.anthropic.model'),
        );
    }
}
