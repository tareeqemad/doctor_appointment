<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\AutoApprovalReason;
use App\Enums\CancellationParty;
use App\Models\Appointment;
use Illuminate\Support\Facades\DB;

/**
 * A visit Pulse or the booking page requested (its type's ApprovalPolicy asked for approval): the clinic
 * approves it (confirmed, reminder scheduled, patient texted with their link) or declines it (cancelled
 * by the clinic, patient texted to call). A person does it from the inbox; the clinic's rules do it
 * when no one answered in time (appointments:answer-overdue-requests), with `$because`.
 */
class AnswerVisitRequest
{
    public function __construct(
        private ChangeAppointmentStatus $changeStatus,
        private BookAppointment $bookAppointment,
        private TextAboutAppointment $textAbout,
    ) {}

    public function approve(Appointment $visit, ?AutoApprovalReason $because = null): Appointment
    {
        return DB::transaction(function () use ($visit, $because) {
            $visit->auto_approved_because = $because;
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

    /** A visit the clinic's rules approved that a person reviewing it turns down: cancelled by the clinic, the patient texted to call. */
    public function withdraw(Appointment $visit): Appointment
    {
        return DB::transaction(function () use ($visit) {
            $this->changeStatus->handle($visit, AppointmentStatus::Cancelled, 'provider_unavailable', CancellationParty::Clinic);
            DB::afterCommit(fn () => $this->textAbout->handle($visit, TextAboutAppointment::WITHDRAWN));

            return $visit;
        });
    }
}
