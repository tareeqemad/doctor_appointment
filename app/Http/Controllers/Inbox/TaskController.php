<?php

namespace App\Http\Controllers\Inbox;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inbox\CompleteTaskRequest;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;

/** Closing a task from the inbox, with what was done. */
class TaskController extends Controller
{
    public function update(CompleteTaskRequest $request, Task $task): RedirectResponse
    {
        abort_if($task->status === TaskStatus::Done, 409, 'Already done.');

        $task->update([
            'status' => TaskStatus::Done,
            'completed_at' => now(),
            'completed_by_user_id' => $request->user()->id,
            'resolution' => $request->input('resolution'),
        ]);

        return back()->with('success', 'Done.');
    }
}
