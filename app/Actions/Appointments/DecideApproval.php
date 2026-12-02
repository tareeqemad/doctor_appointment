<?php

namespace App\Actions\Appointments;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\ApprovalCheck;
use App\Enums\ApprovalPolicy;
use App\Enums\Attendance;
use App\Enums\AutoApprovalReason;
use App\Enums\HandoffReason;
use App\Enums\PatientStatus;
use App\Models\AgentConversation;
use App\Models\AgentHandoff;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\ClinicSettings;
use App\Models\Patient;
use App\Models\Provider;
use App\Services\BusinessClock;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Does a booking wait for the clinic's approval? The visit type's ApprovalPolicy says when; staff
 * bookings (and times the clinic itself texted) never wait.
 *
 * "New patients only" approves a booking at once, by the clinic's rules, only when every check passes
 * (the clinic sets the numbers: Settings → Booking → Visit requests):
 *  - the caller proved on the call to be the patient, as surely as the clinic asks
 *    (AgentConversation::hasConfirmed); online, the booker confirmed with a code the number they gave
 *    and it is the phone on the chart their details matched (details alone could be anyone's)
 *  - their chart is active
 *  - the clinic has seen them: a completed visit within returning_within_months (36: the US
 *    established-patient rule), with the same provider when returning_same_provider
 *  - no crisis call from them in crisis_pause_days, this call included
 *  - fewer visits ahead than auto_approve_upcoming_limit
 * Every check is kept on the visit (approval_checks), so a person sees why a request waits.
 *
 * Moving a visit keeps its approval: the clinic approved this patient for this visit with this
 * provider, not a time. A confirmed visit moved to another time with the same provider and type is
 * confirmed; a move to another provider is decided afresh (MoveAppointment keeps the old visit
 * until then).
 */
class DecideApproval
{
    public function __construct(private BusinessClock $clock) {}

    /**
     * Confirmed (because = null when no approval was needed), or Requested; with the checks "new
     * patients only" made (none for the other policies).
     *
     * @return array{status: AppointmentStatus, because: ?AutoApprovalReason, checks: list<array{key: string, label: string, passed: bool}>}
     */
    public function handle(AppointmentType $type, Patient $patient, Actor $rulesOf, ?AgentConversation $conversation, ?Appointment $replaces = null, ?Provider $provider = null, ?string $provenPhoneHash = null): array
    {
        $asksApproval = in_array($rulesOf, [Actor::Agent, Actor::PatientLink], true) && $type->approval_policy !== ApprovalPolicy::Never;
        $keepsApproval = $replaces?->status === AppointmentStatus::Confirmed
            && $replaces->appointment_type_id === $type->id
            && $replaces->provider_id === ($provider?->id ?? $replaces->provider_id);

        if (! $asksApproval || $keepsApproval) {
            return ['status' => AppointmentStatus::Confirmed, 'because' => null, 'checks' => []];
        }
        if ($type->approval_policy === ApprovalPolicy::Always) {
            return ['status' => AppointmentStatus::Requested, 'because' => null, 'checks' => []];
        }

        $checks = $this->checks($patient, $rulesOf, $conversation, $provider ?? $replaces?->provider, $replaces, $provenPhoneHash);
        $passed = collect($checks)->every('passed');

        return [
            'status' => $passed ? AppointmentStatus::Confirmed : AppointmentStatus::Requested,
            'because' => $passed ? AutoApprovalReason::ReturningPatient : null,
            'checks' => $checks,
        ];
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

    /** @return list<array{key: string, label: string, passed: bool}> */
    private function checks(Patient $patient, Actor $rulesOf, ?AgentConversation $conversation, ?Provider $provider, ?Appointment $replaces, ?string $provenPhoneHash): array
    {
        $settings = ClinicSettings::for($patient->organization_id);
        $months = $settings->returning_within_months;
        $withWhom = $settings->returning_same_provider && $provider ? " by {$provider->full_name}" : '';
        $ahead = $patient->sessions()   // every session they're in, alone or with others
            ->where('appointment_attendees.attendance', Attendance::Expected)
            ->whereIn('status', AppointmentStatus::stillToCome())
            ->where('starts_at', '>', now())
            ->when($replaces, fn (Builder $q) => $q->whereKeyNot($replaces->id))
            ->count();

        return [
            $this->check(ApprovalCheck::ConfirmedCaller, match (true) {
                $rulesOf === Actor::PatientLink && $provenPhoneHash === null => [false, 'Booked online: who booked it is not proven'],
                $rulesOf === Actor::PatientLink => $patient->phones()->where('number_hash', $provenPhoneHash)->exists()
                    ? [true, 'Booked online from the phone on their chart (confirmed with a code)']
                    : [false, "Booked online from a number that isn't on their chart"],
                $conversation?->hasConfirmed($patient) => [true, clinic_words('The caller proved to be the :person')],
                default => [false, "The caller's details matched the chart but weren't proven"],
            }),
            $this->check(ApprovalCheck::ActiveChart, $patient->status === PatientStatus::Active
                ? [true, 'Their chart is active']
                : [false, "Their chart is {$patient->status->value}"]),
            $this->check(ApprovalCheck::SeenRecently, $patient->sessions()
                ->where('appointment_attendees.attendance', Attendance::Attended)
                ->where('starts_at', '>=', now()->subMonths($months))
                ->when($withWhom !== '', fn (Builder $q) => $q->where('provider_id', $provider->id))
                ->exists()
                ? [true, "Seen{$withWhom} in the last {$months} months"]
                : [false, "Not seen{$withWhom} in the last {$months} months"]),
            $this->check(ApprovalCheck::NoRecentCrisis, $this->hadCrisisLately($patient, $conversation, $settings->crisis_pause_days)
                ? [false, "A crisis call in the last {$settings->crisis_pause_days} days"]
                : [true, 'No crisis call lately']),
            $this->check(ApprovalCheck::UnderUpcomingLimit, $ahead < $settings->auto_approve_upcoming_limit
                ? [true, $ahead === 0 ? 'No other visits ahead' : "{$ahead} other ".($ahead === 1 ? 'visit' : 'visits').' ahead']
                : [false, "{$ahead} visits ahead already: with {$settings->auto_approve_upcoming_limit} or more, a person approves"]),
        ];
    }

    /** @param  array{0: bool, 1: string}  $result */
    private function check(ApprovalCheck $check, array $result): array
    {
        return ['key' => $check->value, 'label' => $result[1], 'passed' => $result[0]];
    }

    /**
     * A crisis handoff on this call, or about this patient in the last `$days` days: on a call where
     * they were identified, on a task linked to their chart, or from one of their phones (a crisis
     * caller often gives no name: the number they called from, or asked to be called back on).
     */
    private function hadCrisisLately(Patient $patient, ?AgentConversation $conversation, int $days): bool
    {
        if ($conversation?->hadCrisis()) {
            return true;
        }
        $phones = $patient->phones()->pluck('number_hash');

        return $days > 0 && AgentHandoff::query()
            ->where('reason_code', HandoffReason::RedFlag)
            ->where('created_at', '>=', now()->subDays($days))
            ->where(fn (Builder $q) => $q
                ->whereHas('conversation', fn (Builder $call) => $call->where('patient_id', $patient->id)->orWhereIn('caller_phone_hash', $phones))
                ->orWhereHas('task', fn (Builder $task) => $task->where('patient_id', $patient->id)->orWhereIn('callback_phone_hash', $phones)))
            ->exists();
    }
}
