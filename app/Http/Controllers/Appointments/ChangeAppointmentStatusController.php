<?php

namespace App\Http\Controllers\Appointments;

use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Actions\Appointments\MessageAboutAppointment;
use App\Actions\Appointments\StopAppointmentSeries;
use App\Enums\AppointmentStatus;
use App\Enums\CancellationParty;
use App\Enums\MessageKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointments\ChangeAppointmentStatusRequest;
use App\Models\Appointment;
use App\Models\OrganizationSettings;
use Illuminate\Http\RedirectResponse;

/** Confirm, check in, complete, no-show or cancel a visit from the calendar; a cancellation by the clinic is told to its people. */
class ChangeAppointmentStatusController extends Controller
{
    public function __invoke(ChangeAppointmentStatusRequest $request, Appointment $appointment, ChangeAppointmentStatus $changeStatus, StopAppointmentSeries $stopSeries, MessageAboutAppointment $messageAbout): RedirectResponse
    {
        $next = AppointmentStatus::from($request->input('status'));
        $by = $request->enum('cancelled_by', CancellationParty::class);
        // the clinic calling off a session still to come: its people hear it from the clinic (a session they cancelled, they know of)
        $tellThem = $next === AppointmentStatus::Cancelled && $by === CancellationParty::Clinic
            && in_array($appointment->status, AppointmentStatus::stillToCome(), true) && $appointment->starts_at->isFuture();

        if ($next === AppointmentStatus::Cancelled && $request->boolean('whole_series') && $appointment->series) {
            $count = $stopSeries->handle($appointment, $request->input('cancellation_reason'), $by);
            if ($tellThem) {
                $messageAbout->handle($appointment->refresh(), $count > 1 ? MessageKind::SeriesCancelled : MessageKind::Cancelled);
            }

            return back()->with('success', clinic_words("Cancelled this and the later :visits ({$count})."));
        }

        $changeStatus->handle($appointment, $next, $request->input('cancellation_reason'), $by);
        if ($tellThem) {
            $messageAbout->handle($appointment, MessageKind::Cancelled);
        }

        return $appointment->is_late_cancellation
            ? back()->with('warning', 'Marked Cancelled. Late cancellation: '.OrganizationSettings::current()->late_cancel_policy)
            : back()->with('success', "Marked {$next->label()}.");
    }
}
