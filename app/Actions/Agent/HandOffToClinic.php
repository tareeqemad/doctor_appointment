<?php

namespace App\Actions\Agent;

use App\Enums\Actor;
use App\Enums\HandoffMode;
use App\Enums\HandoffReason;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\AgentConversation;
use App\Models\AgentEscalationRule;
use App\Models\AgentHandoff;
use App\Models\Organization;
use App\Models\Task;
use App\Models\WorkQueue;
use App\Services\BusinessClock;
use App\Support\BlindIndex;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pulse hands a caller to the clinic: a task in the front-desk inbox (a crisis is stat and texts the
 * on-call clinician). One person, one open task: a caller who already has one this week (same
 * patient, or same callback number) is added to it rather than getting a second; a crisis makes it
 * stat, and a task that was waiting for a later try comes back now.
 */
class HandOffToClinic
{
    /** How far back an open task of the same caller is joined instead of starting another. */
    public const SAME_CALLER_DAYS = 7;

    /** When a non-urgent callback is due: working hours where they called (BusinessClock). */
    public const CALLBACK_WITHIN_HOURS = 4;

    public function __construct(private AlertClinician $alertClinician, private BusinessClock $clock) {}

    /** @return array{task: Task, clinician_alerted: bool} */
    public function handle(AgentConversation $conversation, HandoffReason $reason, string $summary, ?string $callbackPhone, ?AgentEscalationRule $rule): array
    {
        $callback = $callbackPhone !== null ? BlindIndex::normalizePhone($callbackPhone) : null;
        $callbackHash = $callback !== null ? BlindIndex::phone($callback) : null;
        $isCrisis = $reason === HandoffReason::RedFlag;

        $task = DB::transaction(function () use ($conversation, $reason, $summary, $callback, $callbackHash, $isCrisis, $rule) {
            $this->oneAtATimePerCaller($conversation, $callbackHash);
            $task = $this->openTaskOfSameCaller($conversation, $callbackHash);

            if ($task) {
                $task->comments()->create(['body' => "Called again: {$summary}"]);
                $calledBackWhileWeWaited = $task->status === TaskStatus::Waiting;
                $task->update(array_filter([
                    'priority' => $isCrisis ? TaskPriority::Stat : null,
                    'due_at' => $isCrisis || $calledBackWhileWeWaited ? now() : null,
                    'status' => $calledBackWhileWeWaited ? TaskStatus::Open : null,
                    'patient_id' => $task->patient_id ?? $conversation->patient_id,
                    'callback_phone' => $task->callback_phone ?? $callback,
                    'callback_phone_hash' => $task->callback_phone_hash ?? $callbackHash,
                ]));
            } else {
                $task = Task::create([
                    'task_type' => TaskType::AgentHandoff,
                    'work_queue_id' => WorkQueue::frontDesk()->id,
                    'patient_id' => $conversation->patient_id,
                    'title' => Str::limit($summary, 200),
                    'callback_phone' => $callback,
                    'callback_phone_hash' => $callbackHash,
                    'status' => TaskStatus::Open,
                    'priority' => $isCrisis ? TaskPriority::Stat : TaskPriority::High,
                    'due_at' => $isCrisis ? now() : $this->clock->dueWithin(self::CALLBACK_WITHIN_HOURS, $conversation->location),
                    'created_by_type' => Actor::Agent,
                ]);
            }

            AgentHandoff::create([
                'agent_conversation_id' => $conversation->id,
                'task_id' => $task->id,
                'handoff_mode' => HandoffMode::Callback,
                'reason_code' => $reason,
                'agent_escalation_rule_id' => $rule?->id,
            ]);

            return $task;
        });

        $clinic = Organization::current();
        $alerted = $isCrisis && $this->alertClinician->handle($clinic, $rule, $callback, $conversation->location?->timezone ?? $clinic->timezone);

        return ['task' => $task, 'clinician_alerted' => $alerted];
    }

    /**
     * Two calls of the same person handed over at the same moment would each find no task and both
     * start one; a transaction-scoped advisory lock per caller (patient and numbers, in a fixed
     * order so two locks never deadlock) makes the second wait and then join the first.
     */
    private function oneAtATimePerCaller(AgentConversation $conversation, ?string $callbackHash): void
    {
        collect([$conversation->patient_id ? "patient:{$conversation->patient_id}" : null, $callbackHash, $conversation->caller_phone_hash])
            ->filter()
            ->unique()
            ->sort()
            ->each(fn (string $caller) => DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['handoff:'.tenant_id().':'.$caller]));
    }

    /** The caller's open handoff task from this week, by patient or by either number (the one to call back or the one they called from). */
    private function openTaskOfSameCaller(AgentConversation $conversation, ?string $callbackHash): ?Task
    {
        $hashes = array_values(array_filter([$callbackHash, $conversation->caller_phone_hash]));
        if ($conversation->patient_id === null && $hashes === []) {
            return null;
        }

        return Task::query()
            ->where('task_type', TaskType::AgentHandoff)
            ->open()
            ->where('created_at', '>=', now()->subDays(self::SAME_CALLER_DAYS))
            ->where(fn ($q) => $q
                ->when($conversation->patient_id, fn ($q, $id) => $q->orWhere('patient_id', $id))
                ->when($hashes, fn ($q) => $q->orWhereIn('callback_phone_hash', $hashes)))
            ->orderByDesc('id')
            ->first();
    }
}
