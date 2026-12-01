<?php

namespace App\Http\Controllers\Appointments;

use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Enums\AppointmentStatus;
use App\Enums\CancellationParty;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointments\ChangeAppointmentStatusRequest;
use App\Models\Appointment;
use Illuminate\Http\RedirectResponse;

/** Confirm, check in, complete, no-show or cancel a visit from the calendar. */
class ChangeAppointmentStatusController extends Controller
{
    public function __invoke(ChangeAppointmentStatusRequest $request, Appointment $appointment, ChangeAppointmentStatus $changeStatus): RedirectResponse
    {
        $next = AppointmentStatus::from($request->input('status'));

        $changeStatus->handle($appointment, $next, $request->input('cancellation_reason'), $request->enum('cancelled_by', CancellationParty::class));

        return back()->with('success', "Marked {$next->label()}.");
    }
}
