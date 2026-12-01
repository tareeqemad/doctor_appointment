<?php

namespace App\Http\Controllers\Inbox;

use App\Actions\Appointments\AnswerVisitRequest;
use App\Enums\AppointmentStatus;
use App\Enums\TaskType;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Answering visit requests from the inbox: approve (one or a selection), decline, or turn down one
 * the clinic's rules approved. A request someone (or the rules) answered a moment ago is not answered
 * twice: each is locked and checked first, and the message says what happened to it.
 */
class VisitRequestController extends Controller
{
    public function approve(Request $request, AnswerVisitRequest $answer): RedirectResponse
    {
        $request->validate([
            'appointments' => ['required', 'array', 'min:1', 'max:200'],
            'appointments.*' => ['string', Rule::exists('appointments', 'ulid')->where('organization_id', tenant_id())],
        ]);

        $approved = 0;
        $alreadyAnswered = [];
        foreach (Appointment::whereIn('ulid', $request->input('appointments'))->pluck('id') as $id) {
            DB::transaction(function () use ($id, $answer, &$approved, &$alreadyAnswered) {
                $visit = Appointment::with('patient')->whereKey($id)->lockForUpdate()->first();
                if ($visit->status !== AppointmentStatus::Requested) {
                    $alreadyAnswered[] = "{$visit->patient->full_name} ({$this->whatHappened($visit)})";

                    return;
                }
                $answer->approve($visit);
                $approved++;
            });
        }

        $done = match ($approved) {
            0 => null,
            1 => 'Approved. The patient gets a text with the time.',
            default => "{$approved} approved. Each patient gets a text.",
        };
        $skipped = $alreadyAnswered ? 'Already answered: '.implode(', ', $alreadyAnswered).'.' : null;

        return back()->with($approved ? 'success' : 'warning', trim("{$done} {$skipped}"));
    }

    public function decline(Appointment $appointment, AnswerVisitRequest $answer): RedirectResponse
    {
        $declined = DB::transaction(function () use ($appointment, $answer) {
            $visit = Appointment::whereKey($appointment->id)->lockForUpdate()->first();

            return $visit->status === AppointmentStatus::Requested ? $answer->decline($visit) : null;
        });

        return $declined
            ? back()->with('success', $declined->rescheduled_from_appointment_id ? 'Declined. Their first time stands, and they get a text saying so.' : 'Declined. The patient gets a text asking them to call.')
            : back()->with('warning', 'Already answered: '.$this->whatHappened($appointment->refresh()).'.');
    }

    /** Turn down a visit the clinic's rules approved (reviewed under Approvals → Approved by rules). */
    public function withdraw(Appointment $appointment, AnswerVisitRequest $answer): RedirectResponse
    {
        abort_unless($appointment->auto_approved_because !== null && $appointment->status === AppointmentStatus::Confirmed && $appointment->starts_at->isFuture(), 409);
        $answer->withdraw($appointment);

        return back()->with('success', 'Cancelled. The patient gets a text asking them to call.');
    }

    /** What answered it: the request task's resolution ("Declined: no one answered in time"), else the visit's status. */
    private function whatHappened(Appointment $visit): string
    {
        return Task::where('task_type', TaskType::BookingApproval)->where('appointment_id', $visit->id)->latest('id')->value('resolution')
            ?? $visit->status->label();
    }
}
