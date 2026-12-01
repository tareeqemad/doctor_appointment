<?php

namespace App\Http\Controllers\Inbox;

use App\Actions\Appointments\AnswerVisitRequest;
use App\Actions\Appointments\OfferOtherTimes;
use App\Enums\AppointmentStatus;
use App\Enums\TaskType;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
        $cantKeep = [];
        foreach (Appointment::whereIn('ulid', $request->input('appointments'))->pluck('id') as $id) {
            DB::transaction(function () use ($id, $answer, &$approved, &$alreadyAnswered, &$cantKeep) {
                $visit = Appointment::with('patient')->whereKey($id)->lockForUpdate()->first();
                if ($visit->status !== AppointmentStatus::Requested) {
                    $alreadyAnswered[] = "{$visit->patient->full_name} ({$this->whatHappened($visit)})";

                    return;
                }
                try {
                    $answer->approve($visit);
                    $approved++;
                } catch (ValidationException $refused) {
                    $cantKeep[] = "{$visit->patient->full_name}: ".collect($refused->errors())->flatten()->first();
                }
            });
        }

        $message = collect([
            match ($approved) {
                0 => null,
                1 => 'Approved. The patient gets a text with the time.',
                default => "{$approved} approved. Each patient gets a text.",
            },
            $cantKeep ? 'Not approved: '.implode(' ', $cantKeep) : null,
            $alreadyAnswered ? 'Already answered: '.implode(', ', $alreadyAnswered).'.' : null,
        ])->filter()->implode(' ');

        return back()->with($approved && ! $cantKeep ? 'success' : 'warning', $message);
    }

    /** Answer with other times to pick from instead of "please call" (OfferOtherTimes; declined when there's nothing to offer). */
    public function offerTimes(Appointment $appointment, OfferOtherTimes $offerOtherTimes): RedirectResponse
    {
        $offered = DB::transaction(function () use ($appointment, $offerOtherTimes) {
            $visit = Appointment::whereKey($appointment->id)->lockForUpdate()->first();

            return $visit->status === AppointmentStatus::Requested ? $offerOtherTimes->handle($visit) : null;
        });

        return match ($offered) {
            true => back()->with('success', 'Other times texted. The request is closed; the call-back waits for their pick.'),
            false => back()->with('warning', 'Nothing to offer (no open times, a move, or no number that takes texts): declined, and the patient is told.'),
            null => back()->with('warning', 'Already answered: '.$this->whatHappened($appointment->refresh()).'.'),
        };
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
