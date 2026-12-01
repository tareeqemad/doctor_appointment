<?php

namespace App\Http\Controllers\Appointments;

use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Actions\Appointments\StopAppointmentSeries;
use App\Enums\AppointmentStatus;
use App\Enums\CancellationParty;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointments\ChangeAppointmentStatusRequest;
use App\Models\Appointment;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;

/** Confirm, check in, complete, no-show or cancel a visit from the calendar. */
class ChangeAppointmentStatusController extends Controller
{
    public function __invoke(ChangeAppointmentStatusRequest $request, Appointment $appointment, ChangeAppointmentStatus $changeStatus, StopAppointmentSeries $stopSeries): RedirectResponse
    {
        $next = AppointmentStatus::from($request->input('status'));

        if ($next === AppointmentStatus::Cancelled && $request->boolean('whole_series') && $appointment->series) {
            $count = $stopSeries->handle($appointment, $request->input('cancellation_reason'), $request->enum('cancelled_by', CancellationParty::class));

            return back()->with('success', "Cancelled this and the later visits ({$count}).");
        }

        $changeStatus->handle($appointment, $next, $request->input('cancellation_reason'), $request->enum('cancelled_by', CancellationParty::class));

        $clinic = Organization::findOrFail(tenant_id());
        $isLate = $next === AppointmentStatus::Cancelled
            && $appointment->cancelled_by_party === CancellationParty::Patient
            && $clinic->setting('late_cancel_hours') > 0
            && $appointment->starts_at->lt(now()->addHours($clinic->setting('late_cancel_hours')));

        return $isLate
            ? back()->with('warning', "Marked Cancelled. Late cancellation: {$clinic->setting('late_cancel_policy')}")
            : back()->with('success', "Marked {$next->label()}.");
    }
}
