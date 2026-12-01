<?php

namespace App\Actions\Appointments;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\ApprovalPolicy;
use App\Enums\AutoApprovalReason;
use App\Models\AgentConversation;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\ClinicSettings;
use App\Models\Patient;
use App\Models\Provider;
use App\Services\BusinessClock;
use Carbon\CarbonInterface;

/**
 * Does a booking wait for the clinic's approval? The visit type's ApprovalPolicy says when; staff
 * bookings (and times the clinic itself texted) never wait.
 *
 * "New patients only" approves a booking at once, by the clinic's rules, only when all of these hold:
 *  - Pulse booked it on a call (online booking is never sure who is booking: details that match a
 *    chart prove nothing)
 *  - the caller proved to be that patient as surely as the clinic asks (AgentConversation::hasConfirmed)
 *  - the clinic has seen them: a completed visit
 *  - the call was not a crisis
 * Anything else waits for a person, who sees why on the request (InboxContext).
 *
 * Moving a visit keeps its approval: the clinic approved this patient for this visit with this
 * provider, not a time. A confirmed visit moved to another time with the same provider and type is
 * confirmed; a move to another provider is decided afresh (MoveAppointment keeps the old visit
 * until then).
 */
class DecideApproval
{
    public function __construct(private BusinessClock $clock) {}

    /** @return array{status: AppointmentStatus, because: ?AutoApprovalReason} Confirmed (because = null: no approval was needed), or Requested */
    public function handle(AppointmentType $type, Patient $patient, Actor $rulesOf, ?AgentConversation $conversation, ?Appointment $replaces = null, ?Provider $provider = null): array
    {
        $asksApproval = in_array($rulesOf, [Actor::Agent, Actor::PatientLink], true) && $type->approval_policy !== ApprovalPolicy::Never;
        $keepsApproval = $replaces?->status === AppointmentStatus::Confirmed
            && $replaces->appointment_type_id === $type->id
            && $replaces->provider_id === ($provider?->id ?? $replaces->provider_id);

        return match (true) {
            ! $asksApproval, $keepsApproval => ['status' => AppointmentStatus::Confirmed, 'because' => null],
            $type->approval_policy === ApprovalPolicy::NewPatients && $this->isKnownAndConfirmed($patient, $rulesOf, $conversation) => ['status' => AppointmentStatus::Confirmed, 'because' => AutoApprovalReason::ReturningPatient],
            default => ['status' => AppointmentStatus::Requested, 'because' => null],
        };
    }

    /**
     * By when a request needs an answer: the clinic's approval window in working hours at the visit's
     * location (BusinessClock: office hours, closures skipped), or the visit's start if that comes first.
     */
    public function deadline(Appointment $visit): CarbonInterface
    {
        $window = ClinicSettings::for($visit->organization_id)->approval_window_hours;

        return $this->clock->addWorkingHours(now(), $window, $visit->location)->min($visit->starts_at);
    }

    private function isKnownAndConfirmed(Patient $patient, Actor $rulesOf, ?AgentConversation $conversation): bool
    {
        return $rulesOf === Actor::Agent
            && $conversation !== null
            && $patient->appointments()->where('status', AppointmentStatus::Completed)->exists()
            && $conversation->hasConfirmed($patient)
            && ! $conversation->hadCrisis();
    }
}
