<?php

namespace App\Http\Controllers\Appointments;

use App\Actions\Appointments\MoveAppointment;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointments\MoveVisitRequest;
use App\Models\Appointment;
use App\Support\Messaging\HowTheyHear;
use Illuminate\Http\RedirectResponse;

/** The calendar moves a visit to another time (MoveAppointment: the old one is replaced, the patient told the new time, if a text or email reaches them). */
class MoveVisitController extends Controller
{
    public function __invoke(MoveVisitRequest $request, Appointment $appointment, MoveAppointment $move): RedirectResponse
    {
        abort_unless(in_array($appointment->status, AppointmentStatus::stillToCome(), true) && $appointment->starts_at->isFuture(), 409, clinic_words('Only :a_visit still to come can be moved.'));

        $moved = $move->handle($appointment, $request->provider(), $request->startsAt(), Actor::Staff);

        return back()->with('success', 'Moved to '.$moved->localStart()->format('D, M j \a\t g:i A').'. '.HowTheyHear::about($moved->loadMissing('patient')->patient, 'with the new time'));
    }
}
