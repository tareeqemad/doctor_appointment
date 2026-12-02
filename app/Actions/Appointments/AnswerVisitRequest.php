<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\AutoApprovalReason;
use App\Enums\CancellationParty;
use App\Models\Appointment;
use App\Services\AvailabilityService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
        private MessageAboutAppointment $messageAbout,
        private VisitRequestTask $requestTask,
        private AvailabilityService $availability,
    ) {}

    /**
     * Confirmed: the reminder is scheduled, new people sent their forms, the patient texted; a visit it moves (MoveAppointment) is
     * cancelled now. Only a time that can still be kept: since the request was made, the provider may
     * be off or the office closed (then: offer other times, or decline).
     *
     * @throws ValidationException why the time can't be kept
     */
    public function approve(Appointment $visit, ?AutoApprovalReason $because = null): Appointment
    {
        if (($why = $this->availability->whyNotOpen($visit)) !== null) {
            throw ValidationException::withMessages(['appointment' => "{$why}: offer other times or decline."]);
        }

        return DB::transaction(function () use ($visit, $because) {
            $visit->auto_approved_because = $because;
            $this->requestTask->close($visit, $because ? "Approved by the clinic's rules: {$because->label()}" : 'Approved');
            $this->changeStatus->handle($visit, AppointmentStatus::Confirmed);
            $this->bookAppointment->confirmed($visit);   // its reminder, and forms for anyone new
            if (($old = $this->movedFrom($visit)) !== null) {
                $this->changeStatus->handle($old, AppointmentStatus::Cancelled, 'patient_request', CancellationParty::Patient, isMove: true);
            }
            // answered by the rules, on their own: the text waits for the texting hours
            DB::afterCommit(fn () => $this->messageAbout->handle($visit, MessageAboutAppointment::BOOKED, politely: $because !== null));

            return $visit;
        });
    }

    /** Cancelled by the clinic, the patient texted: to call, or, when it was a move, that their first time stands. */
    public function decline(Appointment $visit, bool $unanswered = false): Appointment
    {
        return DB::transaction(function () use ($visit, $unanswered) {
            $old = $this->movedFrom($visit);
            $this->requestTask->close($visit, ($unanswered ? 'Declined: no one answered in time' : 'Declined').($old ? ' (their first time stands)' : ''));
            $this->changeStatus->handle($visit, AppointmentStatus::Cancelled, 'provider_unavailable', CancellationParty::Clinic);
            DB::afterCommit(fn () => $old
                ? $this->messageAbout->handle($old, MessageAboutAppointment::MOVE_DECLINED, politely: $unanswered)
                : $this->messageAbout->handle($visit, MessageAboutAppointment::DECLINED, politely: $unanswered));

            return $visit;
        });
    }

    /** A visit the clinic's rules approved that a person reviewing it turns down: cancelled by the clinic, the patient texted to call. */
    public function withdraw(Appointment $visit): Appointment
    {
        return DB::transaction(function () use ($visit) {
            $this->changeStatus->handle($visit, AppointmentStatus::Cancelled, 'provider_unavailable', CancellationParty::Clinic);
            DB::afterCommit(fn () => $this->messageAbout->handle($visit, MessageAboutAppointment::WITHDRAWN));

            return $visit;
        });
    }

    /** The confirmed visit this request would replace, while it still stands. */
    private function movedFrom(Appointment $visit): ?Appointment
    {
        $old = $visit->rescheduledFrom;

        return $old?->status === AppointmentStatus::Confirmed ? $old : null;
    }
}
