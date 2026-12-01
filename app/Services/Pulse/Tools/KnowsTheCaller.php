<?php

namespace App\Services\Pulse\Tools;

use App\Enums\AppointmentStatus;
use App\Enums\IdentityCheck;
use App\Enums\VerificationMethod;
use App\Models\AgentConversation;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Organization;
use App\Models\Patient;
use App\Services\Pulse\ToolDenied;
use Illuminate\Support\Str;

/** What several tools ask before acting: who the caller is, and whether a visit or type is theirs to touch. */
trait KnowsTheCaller
{
    /** Nothing about a patient before verify_identity (or before Pulse registered a new one). */
    protected function verifiedPatient(AgentConversation $conversation): Patient
    {
        return $conversation->patient ?? throw new ToolDenied('not_verified', 'Verify who is calling first (verify_identity).');
    }

    /**
     * Before a caller's visits are shown or changed: identified, and, when the clinic asks for it
     * (IdentityCheck, given the risk signals seen when they answered), proven to hold the chart's
     * phone with a texted code.
     */
    protected function confirmedPatient(AgentConversation $conversation): Patient
    {
        $patient = $this->verifiedPatient($conversation);
        $checks = $conversation->identityVerifications()->where('patient_id', $patient->id)->where('is_successful', true)->latest('id')->get();

        if ($checks->contains('method', VerificationMethod::SmsCode)) {
            return $patient;
        }

        $risky = $checks->firstWhere('method', VerificationMethod::NameAndDob)?->risk_signals?->isNotEmpty() ?? true;
        if (IdentityCheck::from(Organization::current()->setting('identity_check'))->needsCode($risky)) {
            throw new ToolDenied('code_required', 'Before their visits can be read or changed, text a code to the phone on their chart (send_code) and check it (check_code).');
        }

        return $patient;
    }

    /** One of the confirmed caller's own upcoming visits that can still change. */
    protected function ownVisit(AgentConversation $conversation, string $ulid): Appointment
    {
        $visit = $this->confirmedPatient($conversation)->appointments()->where('ulid', $ulid)->first()
            ?? throw new ToolDenied('unknown_appointment', "That visit is not one of this caller's.");

        if (! $visit->status->canBecome(AppointmentStatus::Cancelled) || $visit->starts_at->isPast()) {
            throw new ToolDenied('visit_closed', 'That visit can no longer be changed.');
        }

        return $visit;
    }

    /** A visit type Pulse may book (the clinic keeps some for staff). */
    protected function bookableType(string $code): AppointmentType
    {
        return AppointmentType::where('code', Str::upper($code))->where('is_active', true)->where('can_agent_book', true)->first()
            ?? throw new ToolDenied('type_not_bookable', "Pulse can't book that visit type. Offer a callback.");
    }
}
