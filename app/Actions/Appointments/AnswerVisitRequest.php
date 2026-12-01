<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\CancellationParty;
use App\Models\Appointment;
use Illuminate\Support\Facades\DB;

/**
 * A visit Pulse or the booking page requested (types that need staff approval): the clinic approves
 * it (confirmed, reminder scheduled, patient texted with their link) or declines it (cancelled by the
 * clinic, patient texted to call).
 */
class AnswerVisitRequest
{
    public function __construct(
        private ChangeAppointmentStatus $changeStatus,
        private BookAppointment $bookAppointment,
        private TextAboutAppointment $textAbout,
    ) {}

    public function approve(Appointment $visit): Appointment
    {
        return DB::transaction(function () use ($visit) {
            $this->changeStatus->handle($visit, AppointmentStatus::Confirmed);
            $visit->update(['hold_expires_at' => null]);
            $this->bookAppointment->scheduleReminder($visit);
            DB::afterCommit(fn () => $this->textAbout->handle($visit, TextAboutAppointment::BOOKED));

            return $visit;
        });
    }

    public function decline(Appointment $visit): Appointment
    {
        return DB::transaction(function () use ($visit) {
            $this->changeStatus->handle($visit, AppointmentStatus::Cancelled, 'provider_unavailable', CancellationParty::Clinic);
            DB::afterCommit(fn () => $this->textAbout->handle($visit, TextAboutAppointment::DECLINED));

            return $visit;
        });
    }
}
