<?php

namespace App\Http\Controllers\Inbox;

use App\Enums\AppointmentStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Task;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Inbox: everything that needs a person, on one screen. Made for a small practice with no front desk:
 * crisis handoffs on top, then callbacks Pulse took, then visits waiting for approval.
 */
class InboxController extends Controller
{
    public function __invoke(): Response
    {
        $open = [TaskStatus::Open, TaskStatus::Claimed, TaskStatus::Waiting];

        $tasks = Task::query()
            ->with('patient', 'agentHandoff.escalationRule', 'agentHandoff.conversation')
            ->whereIn('status', $open)
            ->orderByRaw("CASE priority WHEN 'stat' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
            ->orderBy('due_at')
            ->orderBy('id')
            ->get();

        $requests = Appointment::query()
            ->with('patient', 'appointmentType', 'provider', 'location')
            ->where('status', AppointmentStatus::Requested)
            ->where('starts_at', '>', now())
            ->orderBy('starts_at')
            ->get();

        return Inertia::render('inbox/Index', [
            'tasks' => $tasks->map(fn (Task $task) => [
                'ulid' => $task->ulid,
                'title' => $task->title,
                'type' => $task->task_type->label(),
                'priority' => $task->priority->value,
                'priority_label' => $task->priority->label(),
                'is_overdue' => $task->due_at?->isPast() && $task->priority !== TaskPriority::Stat,
                'due' => $task->due_at ? $this->relative($task->due_at) : null,
                'from' => $task->created_by_type->label().' · '.$task->created_at->diffForHumans(),
                'patient' => $task->patient?->full_name,
                'handoff' => $task->agentHandoff ? [
                    'reason' => $task->agentHandoff->reason_code->label(),
                    'rule' => $task->agentHandoff->escalationRule?->name,
                    'conversation' => $task->agentHandoff->conversation->ulid,
                ] : null,
            ]),
            'requests' => $requests->map(fn (Appointment $visit) => [
                'ulid' => $visit->ulid,
                'patient' => $visit->patient->full_name,
                'when' => $visit->starts_at->setTimezone($visit->location->timezone)->format('D, M j \a\t g:i A'),
                'visit' => "{$visit->appointmentType->name} with {$visit->provider->first_name} {$visit->provider->last_name}",
                'booked_by' => $visit->booked_by_type->label(),
                'note' => $visit->patient_note,
                'answer_by' => $visit->hold_expires_at ? $this->relative($visit->hold_expires_at) : null,
            ]),
            'doneToday' => fn () => Task::where('status', TaskStatus::Done)->where('completed_at', '>=', now()->startOfDay())->count(),
        ]);
    }

    private function relative(Carbon $at): string
    {
        return $at->isPast() ? 'overdue by '.$at->diffForHumans(syntax: Carbon::DIFF_ABSOLUTE) : 'in '.$at->diffForHumans(syntax: Carbon::DIFF_ABSOLUTE);
    }
}
