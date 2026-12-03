<?php

namespace App\Actions\Messages;

use App\Actions\Agent\HandOffToClinic;
use App\Enums\Actor;
use App\Enums\Direction;
use App\Enums\MessageAuthor;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\OrganizationPhoneNumber;
use App\Models\Task;
use App\Models\WorkQueue;
use App\Services\BusinessClock;
use App\Services\Sms\InboundText;

/**
 * A patient's text for a person to answer. One person, one open task (as HandOffToClinic does for
 * calls): it joins the open call-back of the same chart or number (one waiting for a later try comes
 * back now), else a new call-back due within ANSWER_WITHIN_HOURS working hours at the number's
 * location. The text itself is kept in patient_messages, linked to the task (the inbox shows the thread).
 */
class TextToInbox
{
    /** A patient's text is answered within this many working hours (BusinessClock: a text at night waits for the morning). */
    public const ANSWER_WITHIN_HOURS = 2;

    public function __construct(private BusinessClock $clock) {}

    /** @return array{task: Task, is_new: bool} */
    public function handle(InboundText $text, string $numberHash, ?int $patientId): array
    {
        $task = self::openTaskOf($numberHash, $patientId);
        if ($task !== null) {
            if ($task->status === TaskStatus::Waiting) {
                $task->update(['status' => TaskStatus::Open, 'due_at' => now()]);
            }

            return ['task' => $task, 'is_new' => false];
        }

        return ['task' => Task::create([
            'task_type' => TaskType::Callback,
            'work_queue_id' => WorkQueue::frontDesk()->id,
            'patient_id' => $patientId,
            'title' => 'Texted the clinic',
            'callback_phone' => $text->from,
            'callback_phone_hash' => $numberHash,
            'status' => TaskStatus::Open,
            'priority' => TaskPriority::High,
            'due_at' => $this->clock->dueWithin(self::ANSWER_WITHIN_HOURS, OrganizationPhoneNumber::query()->with('location')->where('number', $text->to)->first()?->location),
            'created_by_type' => Actor::System,
        ]), 'is_new' => true];
    }

    /** The open call-back (or follow-up the clinic started) of this chart or number from the last few days, if there is one. */
    public static function openTaskOf(string $numberHash, ?int $patientId): ?Task
    {
        return Task::query()
            ->whereIn('task_type', [TaskType::Callback, TaskType::AgentHandoff, TaskType::FollowUpOutreach])
            ->open()
            ->where('created_at', '>=', now()->subDays(HandOffToClinic::SAME_CALLER_DAYS))
            ->where(fn ($q) => $q
                ->where('callback_phone_hash', $numberHash)
                ->when($patientId, fn ($q, $id) => $q->orWhere('patient_id', $id)))
            ->orderByDesc('id')
            ->first();
    }

    /** A person is texting with them on this task: their next texts go to that person, not to Pulse. */
    public static function personIsTexting(Task $task): bool
    {
        return $task->texts()->where('direction', Direction::Outbound)->where('author_type', MessageAuthor::Staff)->exists();
    }
}
