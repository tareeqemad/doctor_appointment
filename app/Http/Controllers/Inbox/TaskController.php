<?php

namespace App\Http\Controllers\Inbox;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Tasks\ClaimNextTask;
use App\Actions\Tasks\RecordCallbackOutcome;
use App\Actions\Tasks\TextOpenTimes;
use App\Enums\AuditAction;
use App\Enums\TaskOutcome;
use App\Enums\TaskStatus;
use App\Enums\VisitMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inbox\CompleteTaskRequest;
use App\Models\AppointmentType;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Provider;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Working on inbox tasks: take the next one, claim one so nobody else calls the same person, close one or many. */
class TaskController extends Controller
{
    /** Claim it (or give it back when it's already yours). */
    public function claim(Request $request, Task $task): RedirectResponse
    {
        abort_if($task->status === TaskStatus::Done, 409, 'Already done.');

        if ($task->claimed_by_user_id === $request->user()->id) {
            $task->update(['status' => TaskStatus::Open, 'claimed_by_user_id' => null, 'claimed_at' => null]);

            return back()->with('success', 'Given back to the inbox.');
        }

        abort_if($task->claimed_by_user_id !== null, 409, "{$task->claimedBy?->name} has this one.");
        $task->update(['status' => TaskStatus::Claimed, 'claimed_by_user_id' => $request->user()->id, 'claimed_at' => now()]);

        return back()->with('success', 'Claimed: it\'s yours.');
    }

    /** "Next": claim the most urgent task this person can work now; null when there's nothing left. */
    public function next(Request $request, ClaimNextTask $claimNext): JsonResponse
    {
        $task = $claimNext->handle($request->user());

        return response()->json([
            'ulid' => $task?->ulid,
            'left' => Task::readyFor($request->user())->count(),
        ]);
    }

    /** One tap on how a callback went (RecordCallbackOutcome: closes, or waits and comes back). */
    public function outcome(Request $request, Task $task, RecordCallbackOutcome $record): RedirectResponse
    {
        $input = $request->validate([
            'outcome' => ['required', Rule::enum(TaskOutcome::class)],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        abort_if($task->status === TaskStatus::Done, 409, 'Already done.');

        $record->handle($task, TaskOutcome::from($input['outcome']), $input['note'] ?? null);

        return back()->with('success', match (true) {
            $task->status === TaskStatus::Done => 'Done.',
            default => 'We\'ll try again at '.$task->due_at->setTimezone(Organization::findOrFail(tenant_id())->timezone)->format('g:i A').'.',
        });
    }

    /**
     * Say who the caller is: link the task to a chart a person at the desk recognised (from the
     * suggestions, or found by name). Never done automatically; audited. Pulse's future calls from
     * this person then join this task by the chart too.
     */
    public function linkPatient(Request $request, Task $task, RecordAuditEvent $recordAuditEvent): RedirectResponse
    {
        $input = $request->validate(['patient' => ['required', 'string', Rule::exists('patients', 'ulid')->where('organization_id', tenant_id())]]);
        abort_if($task->status === TaskStatus::Done, 409, 'Already done.');

        $patient = Patient::firstWhere('ulid', $input['patient']);
        $task->update(['patient_id' => $patient->id]);
        $recordAuditEvent->handle(AuditAction::Update, $task, ['patient_id' => $patient->id]);

        return back()->with('success', "Linked to {$patient->full_name}.");
    }

    /** Not them after all: the task goes back to an unknown caller. */
    public function unlinkPatient(Task $task, RecordAuditEvent $recordAuditEvent): RedirectResponse
    {
        abort_if($task->status === TaskStatus::Done, 409, 'Already done.');

        $task->update(['patient_id' => null]);
        $recordAuditEvent->handle(AuditAction::Update, $task, ['patient_id' => null]);

        return back()->with('success', 'Unlinked.');
    }

    /** Instead of calling: text the patient a few open times to pick from (TextOpenTimes). */
    public function textTimes(Request $request, Task $task, TextOpenTimes $textOpenTimes): RedirectResponse
    {
        $input = $request->validate([
            'appointment_type' => ['required', 'string', Rule::exists('appointment_types', 'code')->where('organization_id', tenant_id())->where('is_active', true)],
            'provider' => ['nullable', 'string', Rule::exists('providers', 'ulid')->where('organization_id', tenant_id())->where('is_active', true)],
            'visit_mode' => ['required', Rule::enum(VisitMode::class)],
        ]);
        abort_if($task->status === TaskStatus::Done, 409, 'Already done.');

        $offers = $textOpenTimes->handle(
            $task,
            AppointmentType::firstWhere('code', $input['appointment_type']),
            isset($input['provider']) ? Provider::firstWhere('ulid', $input['provider']) : null,
            VisitMode::from($input['visit_mode']),
        );

        return back()->with('success', "Texted {$offers->count()} times. If they don't pick one, it comes back here tomorrow.");
    }

    /** Close the given tasks (one, or a selection) with what was done. */
    public function complete(CompleteTaskRequest $request): RedirectResponse
    {
        $tasks = Task::whereIn('ulid', $request->input('tasks'))->where('status', '<>', TaskStatus::Done)->get();

        DB::transaction(fn () => $tasks->each->update([
            'status' => TaskStatus::Done,
            'completed_at' => now(),
            'completed_by_user_id' => $request->user()->id,
            'resolution' => $request->input('resolution'),
        ]));

        return back()->with('success', $tasks->count() === 1 ? 'Done.' : "{$tasks->count()} done.");
    }
}
