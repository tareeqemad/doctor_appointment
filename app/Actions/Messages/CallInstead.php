<?php

namespace App\Actions\Messages;

use App\Enums\Actor;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Patient;
use App\Models\Task;
use App\Models\WorkQueue;

/**
 * A text the patient had to get (a decline, a cancellation) that couldn't reach them: no number that
 * takes texts, or the send failed. A person calls instead: a call-back task in the front-desk inbox,
 * with the words that were meant to go.
 */
class CallInstead
{
    public function handle(Patient $patient, string $body, string $why): Task
    {
        $task = Task::create([
            'organization_id' => $patient->organization_id,
            'task_type' => TaskType::Callback,
            'work_queue_id' => WorkQueue::frontDesk($patient->organization_id)->id,
            'patient_id' => $patient->id,
            'title' => "Call to tell them what a text couldn't ({$why})",
            'status' => TaskStatus::Open,
            'priority' => TaskPriority::High,
            'due_at' => now(),
            'created_by_type' => Actor::System,
        ]);
        $task->comments()->create(['organization_id' => $patient->organization_id, 'body' => "The text that couldn't be sent: {$body}"]);

        return $task;
    }
}
