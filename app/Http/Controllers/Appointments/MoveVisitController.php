<?php

namespace App\Http\Controllers\Appointments;

use App\Actions\Appointments\MoveAppointment;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointments\MoveVisitRequest;
use App\Models\Appointment;
use Illuminate\Http\RedirectResponse;

/** The calendar moves a visit to another time (MoveAppointment: the old one is replaced, the patient texted the new time). */
class MoveVisitController extends Controller
{
    public function __invoke(MoveVisitRequest $request, Appointment $appointment, MoveAppointment $move): RedirectResponse
    {
        abort_unless(in_array($appointment->status, [AppointmentStatus::Confirmed, AppointmentStatus::Requested], true) && $appointment->starts_at->isFuture(), 409, 'Only a visit still to come can be moved.');

        $moved = $move->handle($appointment, $request->provider(), $request->startsAt(), Actor::Staff);

        return back()->with('success', 'Moved to '.$moved->starts_at->setTimezone($moved->location->timezone)->format('D, M j \a\t g:i A').'. The patient gets a text with the new time.');
    }
}
