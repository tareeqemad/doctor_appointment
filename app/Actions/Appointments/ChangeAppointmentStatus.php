<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\CancellationParty;
use App\Enums\CheckInMethod;
use App\Enums\ConfirmationMethod;
use App\Enums\MessageKind;
use App\Models\Appointment;
use App\Models\OrganizationSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves a visit along its lifecycle (AppointmentStatus::nextStatuses) from the front desk: confirm,
 * check in, complete, no-show or cancel, stamping when and how. The change is audited like any edit
 * of an appointment (RecordsAuditTrail).
 *
 * A patient's cancellation inside the clinic's late-cancellation window is stamped as late then, so a
 * later change of the window doesn't rewrite history. A move to another time ($isMove) is not one.
 *
 * A session together its contact cancels is texted to the others in it (MessageKind::CalledOff).
 *
 * A visit that leaves "requested" any way (the patient withdraws it by link, Pulse or the front desk
 * cancels it) closes its request task, so nothing waits in the inbox for a visit that's gone. An
 * answer with its own wording (AnswerVisitRequest, OfferOtherTimes) closes the task first.
 */
class ChangeAppointmentStatus
{
    public function __construct(private VisitRequestTask $requestTask, private MessageAboutAppointment $messageAbout) {}

    /** @throws ValidationException when the visit can't go there from where it is */
    public function handle(Appointment $appointment, AppointmentStatus $next, ?string $cancellationReason = null, ?CancellationParty $cancelledBy = null, bool $isMove = false): Appointment
    {
        if (! $appointment->status->canBecome($next)) {
            throw ValidationException::withMessages(['status' => clinic_words("A {$appointment->status->label()} :visit can't be marked {$next->label()}.")]);
        }

        // Confirming a visit Pulse requested is the approval it was waiting for: a person's, or the
        // clinic's rules' when the caller set auto_approved_because (AnswerVisitRequest).
        if ($appointment->status === AppointmentStatus::Requested && $next === AppointmentStatus::Confirmed) {
            $appointment->forceFill(['approved_at' => now(), 'approved_by_user_id' => $appointment->auto_approved_because ? null : auth()->id()]);
        }
        $appointment->status = $next;

        match ($next) {
            AppointmentStatus::Confirmed => $appointment->forceFill(['confirmed_at' => now(), 'confirmation_method' => ConfirmationMethod::Staff]),
            AppointmentStatus::CheckedIn => $appointment->forceFill(['checked_in_at' => now(), 'check_in_method' => CheckInMethod::FrontDesk]),
            AppointmentStatus::Completed => $appointment->forceFill(['completed_at' => now()]),
            AppointmentStatus::Cancelled => $appointment->forceFill([
                'cancelled_at' => now(),
                'cancelled_by_party' => $cancelledBy ?? CancellationParty::Patient,
                'cancelled_by_user_id' => auth()->id(),
                'cancellation_reason' => $cancellationReason,
                'is_late_cancellation' => ! $isMove
                    && ($cancelledBy ?? CancellationParty::Patient) === CancellationParty::Patient
                    && $appointment->getOriginal('status') !== AppointmentStatus::Requested   // an unapproved request withdrawn is no visit lost
                    && OrganizationSettings::current()->isLateCancellation($appointment->starts_at),
            ]),
            default => null,
        };

        $wasRequested = $appointment->getOriginal('status') === AppointmentStatus::Requested;
        $appointment->save();

        // a session together the contact called off: the others hear it from the clinic, not by surprise
        if ($next === AppointmentStatus::Cancelled && ! $isMove && ! $wasRequested && $appointment->patient_group_id !== null && $appointment->cancelled_by_party === CancellationParty::Patient) {
            DB::afterCommit(fn () => $this->messageAbout->handle($appointment, MessageKind::CalledOff));
        }

        if ($wasRequested) {
            $this->requestTask->close($appointment, match (true) {
                $next === AppointmentStatus::Cancelled && $appointment->cancelled_by_party === CancellationParty::Patient => clinic_words('Withdrawn by the :person'),
                default => clinic_words("The :visit was {$next->label()}"),
            });
        }

        return $appointment;
    }
}
