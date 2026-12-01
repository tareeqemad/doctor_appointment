<?php

namespace App\Http\Controllers\Inbox;

use App\Actions\Appointments\AnswerVisitRequest;
use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Approving (one or a selection) or declining requested visits from the inbox. */
class VisitRequestController extends Controller
{
    public function approve(Request $request, AnswerVisitRequest $answer): RedirectResponse
    {
        $request->validate([
            'appointments' => ['required', 'array', 'min:1', 'max:200'],
            'appointments.*' => ['string', Rule::exists('appointments', 'ulid')->where('organization_id', tenant_id())],
        ]);

        $visits = Appointment::whereIn('ulid', $request->input('appointments'))->where('status', AppointmentStatus::Requested)->get();
        $visits->each(fn (Appointment $visit) => $answer->approve($visit));

        return back()->with('success', $visits->count() === 1 ? 'Approved. The patient gets a text with the time.' : "{$visits->count()} approved. Each patient gets a text.");
    }

    public function decline(Appointment $appointment, AnswerVisitRequest $answer): RedirectResponse
    {
        abort_unless($appointment->status === AppointmentStatus::Requested, 409);
        $answer->decline($appointment);

        return back()->with('success', 'Declined. The patient gets a text asking them to call.');
    }
}
