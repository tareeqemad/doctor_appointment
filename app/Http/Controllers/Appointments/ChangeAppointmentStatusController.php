<?php

namespace App\Http\Controllers\Appointments;

use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Actions\Appointments\StopAppointmentSeries;
use App\Enums\AppointmentStatus;
use App\Enums\CancellationParty;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointments\ChangeAppointmentStatusRequest;
use App\Models\Appointment;
use App\Models\ClinicSettings;
use Illuminate\Http\RedirectResponse;

/** Confirm, check in, complete, no-show or cancel a visit from the calendar. */
class ChangeAppointmentStatusController extends Controller
{
    public function __invoke(ChangeAppointmentStatusRequest $request, Appointment $appointment, ChangeAppointmentStatus $changeStatus, StopAppointmentSeries $stopSeries): RedirectResponse
    {
        $next = AppointmentStatus::from($request->input('status'));

        if ($next === AppointmentStatus::Cancelled && $request->boolean('whole_series') && $appointment->series) {
            $count = $stopSeries->handle($appointment, $request->input('cancellation_reason'), $request->enum('cancelled_by', CancellationParty::class));

            return back()->with('success', clinic_words("Cancelled this and the later :visits ({$count})."));
        }

        $changeStatus->handle($appointment, $next, $request->input('cancellation_reason'), $request->enum('cancelled_by', CancellationParty::class));

        return $appointment->is_late_cancellation
            ? back()->with('warning', 'Marked Cancelled. Late cancellation: '.ClinicSettings::current()->late_cancel_policy)
            : back()->with('success', "Marked {$next->label()}.");
    }
}
