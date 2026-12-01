<?php

namespace App\Http\Controllers\Inbox;

use App\Actions\Appointments\AnswerVisitRequest;
use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use Illuminate\Http\RedirectResponse;

/** Approving or declining a requested visit from the inbox. */
class VisitRequestController extends Controller
{
    public function approve(Appointment $appointment, AnswerVisitRequest $answer): RedirectResponse
    {
        abort_unless($appointment->status === AppointmentStatus::Requested, 409);
        $answer->approve($appointment);

        return back()->with('success', 'Approved. The patient gets a text with the time.');
    }

    public function decline(Appointment $appointment, AnswerVisitRequest $answer): RedirectResponse
    {
        abort_unless($appointment->status === AppointmentStatus::Requested, 409);
        $answer->decline($appointment);

        return back()->with('success', 'Declined. The patient gets a text asking them to call.');
    }
}
