<?php

namespace App\Http\Controllers\Inbox;

use App\Actions\Messages\ReplyByText;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inbox\ReplyByTextRequest;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;

/** A person texts the patient back from the inbox. */
class TaskTextController extends Controller
{
    public function store(ReplyByTextRequest $request, Task $task, ReplyByText $replyByText): RedirectResponse
    {
        $replyByText->handle($task, $request->input('body'));

        return back()->with('success', 'Texted. Their reply comes back to this task.');
    }
}
