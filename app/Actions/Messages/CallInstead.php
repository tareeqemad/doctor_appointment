<?php

namespace App\Actions\Messages;

use App\Enums\Actor;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Patient;
use App\Models\Task;
use App\Models\WorkQueue;
use Illuminate\Support\Str;

/**
 * A text the patient had to get (a decline, a cancellation) that couldn't reach them: no number that
 * takes texts, or the send failed. A person calls instead, with the words that were meant to go.
 *
 * One call covers everything: when the patient already has an open call-back, the message is added to
 * it (a comment, the title says there's more to tell) and it comes due now; otherwise a new call-back
 * task goes to the front-desk inbox.
 */
class CallInstead
{
    private const TITLE = "Call to tell them what a text couldn't";

    /** Added to the title of a call-back that was about something else. */
    private const ALSO = "also tell them what a text couldn't";

    public function handle(Patient $patient, string $body, string $why): Task
    {
        $task = Task::query()
            ->where('patient_id', $patient->id)
            ->where('task_type', TaskType::Callback)
            ->open()
            ->oldest('id')
            ->first();

        if ($task === null) {
            $task = Task::create([
                'organization_id' => $patient->organization_id,
                'task_type' => TaskType::Callback,
                'work_queue_id' => WorkQueue::frontDesk($patient->organization_id)->id,
                'patient_id' => $patient->id,
                'title' => self::TITLE." ({$why})",
                'status' => TaskStatus::Open,
                'priority' => TaskPriority::High,
                'due_at' => now(),
                'created_by_type' => Actor::System,
            ]);
        } else {
            $task->update([
                'title' => str_contains($task->title, self::TITLE) || str_contains($task->title, self::ALSO) ? $task->title : Str::limit($task->title, 200 - mb_strlen(self::ALSO) - 3, '').' · '.self::ALSO,
                'priority' => $task->priority === TaskPriority::Stat ? TaskPriority::Stat : TaskPriority::High,
                'due_at' => $task->due_at === null || $task->due_at->isFuture() ? now() : $task->due_at,
            ]);
        }
        $task->comments()->create(['organization_id' => $patient->organization_id, 'body' => "The text that couldn't be sent ({$why}): {$body}"]);

        return $task;
    }
}
