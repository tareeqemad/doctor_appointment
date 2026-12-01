<?php

namespace App\Actions\Agent;

use App\Enums\Channel;
use App\Enums\ConversationOutcome;
use App\Enums\ConversationStatus;
use App\Enums\Direction;
use App\Enums\HandoffMode;
use App\Enums\HandoffReason;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\AgentConversation;
use App\Models\AgentEscalationRule;
use App\Models\AgentHandoff;
use App\Models\Organization;
use App\Models\PatientMessage;
use Illuminate\Support\Facades\DB;

/**
 * Pulse read a patient's text against the clinic's red-flag rules (ReadTextForCrisis). Read once: a
 * text already read changes nothing.
 *
 * A crisis goes the way a crisis call does: an SMS conversation handed off with a red flag on the
 * inbox task the text went to, which becomes urgent and due now; the on-call clinician is texted
 * (AlertClinician); and the crisis counts like a call's (DecideApproval pauses booking at once). Not a
 * crisis: nothing changes, the text waits in the inbox as it was.
 */
class TriageText
{
    public function __construct(private AlertClinician $alertClinician) {}

    /** @return array{crisis: bool, clinician_alerted: bool} */
    public function handle(PatientMessage $text, bool $isCrisis, ?AgentEscalationRule $rule, ?string $summary, string $llmModel): array
    {
        $task = DB::transaction(function () use ($text, $isCrisis, $rule, $summary, $llmModel) {
            $text = PatientMessage::query()->with('task')->lockForUpdate()->findOrFail($text->id);
            if ($text->triaged_at !== null) {
                return null;
            }
            $text->update(['triaged_at' => now()]);
            if (! $isCrisis || $text->task === null) {
                return null;
            }

            $task = $text->task;
            $conversation = AgentConversation::create([
                'patient_id' => $text->patient_id,
                'channel' => Channel::Sms,
                'direction' => Direction::Inbound,
                'caller_phone_hash' => $task->callback_phone_hash,
                'status' => ConversationStatus::Ended,
                'outcome' => ConversationOutcome::HandedOff,
                'summary' => $summary,
                'llm_model' => $llmModel,
                'ended_at' => now(),
            ]);
            AgentHandoff::create([
                'agent_conversation_id' => $conversation->id,
                'task_id' => $task->id,
                'handoff_mode' => HandoffMode::Callback,
                'reason_code' => HandoffReason::RedFlag,
                'agent_escalation_rule_id' => $rule?->id,
            ]);
            $task->update(['priority' => TaskPriority::Stat, 'due_at' => now(), 'status' => $task->status === TaskStatus::Waiting ? TaskStatus::Open : $task->status]);
            $task->comments()->create(['body' => 'Pulse read a text as a crisis'.($summary ? ": {$summary}" : '.')]);

            return $task;
        });

        if ($task === null) {
            return ['crisis' => false, 'clinician_alerted' => false];
        }
        $clinic = Organization::current();

        return ['crisis' => true, 'clinician_alerted' => $this->alertClinician->handle($clinic, $rule, $task->callback_phone, $clinic->timezone)];
    }
}
