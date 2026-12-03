<?php

namespace App\Actions\Appointments;

use App\Actions\Clients\ReachOutToClient;
use App\Actions\Forms\SendFormsToNewClients;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\AutoApprovalReason;
use App\Enums\ConfirmationMethod;
use App\Enums\MessageKind;
use App\Enums\ReminderKind;
use App\Enums\ReminderStatus;
use App\Enums\VisitMode;
use App\Models\AgentConversation;
use App\Models\Appointment;
use App\Models\AppointmentSeries;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Models\PatientGroup;
use App\Models\Provider;
use App\Services\AvailabilityService;
use App\Support\Messaging\ClientTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Books a visit into a time AvailabilityService offers, for staff today and for Pulse and online
 * booking later. The time is checked again at the moment of booking, and the database's no-overlap
 * constraint settles a race between two people taking the same slot.
 *
 * Staff bookings are confirmed at once; Pulse's and online ones wait for staff approval when the type's
 * policy asks for it (DecideApproval: "new patients only" approves a confirmed returning caller at
 * once, by the clinic's rules). A time the clinic itself offered (texted times) is booked by the patient but under the
 * clinic's rules: `$offeredBy` = Staff, so no approval and no online-only limits.
 * A telehealth visit needs the provider licensed in the state the patient lives in (when both are
 * on file): across state lines it would be practising without a license.
 */
class BookAppointment
{
    /** How long Pulse may keep a time while the caller makes up their mind. */
    public const HOLD_MINUTES = 5;

    public function __construct(private AvailabilityService $availability, private MessageAboutAppointment $messageAbout, private DecideApproval $decideApproval, private VisitRequestTask $requestTask, private ReachOutToClient $reachOut, private SendFormsToNewClients $sendForms) {}

    /**
     * @param  array{status: AppointmentStatus, because: ?AutoApprovalReason, checks: list<array{key: string, label: string, passed: bool}>}|null  $approval  already decided by the caller (DecideApproval), else decided here
     * @param  string|null  $provenPhoneHash  online booking: the number the booker confirmed with a code (blind index)
     *
     * @throws ValidationException when the time is no longer free
     */
    public function handle(Patient $patient, AppointmentType $type, Provider $provider, Location $location, CarbonImmutable $startsAt, Actor $bookedBy, VisitMode $visitMode, ?string $patientNote = null, ?AppointmentSeries $series = null, ?AgentConversation $conversation = null, bool $hold = false, ?Appointment $replaces = null, ?Actor $offeredBy = null, ?array $approval = null, ?string $provenPhoneHash = null, ?PatientGroup $group = null): Appointment
    {
        $rulesOf = $offeredBy ?? $bookedBy;   // whose booking rules apply
        $slot = $this->availability
            ->slots($type, $startsAt, $startsAt->addDay(), $rulesOf, collect([$provider]), $location)
            ->first(fn (array $slot) => $slot['starts_at']->equalTo($startsAt));

        if ($slot === null) {
            throw ValidationException::withMessages(['starts_at' => 'That time is no longer free. Pick another one.']);
        }

        if ($visitMode === VisitMode::Telehealth) {
            $this->ensureLicensedFor($provider, $patient);
        }

        // Pulse keeps a held time while the caller decides; approval is decided when they say yes (ConfirmHold)
        // decided here, unless the caller already did (MoveAppointment decides before it frees the old visit)
        $approval = match (true) {
            $hold => ['status' => AppointmentStatus::Pending, 'because' => null, 'checks' => []],
            default => $approval ?? $this->decideApproval->handle($type, $patient, $rulesOf, $conversation, $replaces, $provider, $provenPhoneHash),
        };
        $status = $approval['status'];

        try {
            $appointment = DB::transaction(fn () => Appointment::create([
                'patient_id' => $patient->id,
                'provider_id' => $provider->id,
                'location_id' => $location->id,
                'appointment_type_id' => $type->id,
                'appointment_series_id' => $series?->id,
                'patient_group_id' => $group?->id,   // a couple or family session ($patient is one of them: the database checks)
                'agent_conversation_id' => $conversation?->id,
                'rescheduled_from_appointment_id' => $replaces?->id,
                'status' => $status,
                'visit_mode' => $visitMode,
                'starts_at' => $slot['starts_at'],
                'ends_at' => $slot['ends_at'],
                'buffer_before_minutes' => $type->buffer_before_minutes,
                'buffer_after_minutes' => $type->buffer_after_minutes,
                'concurrency_slot' => $slot['concurrency_slot'],
                'is_new_patient' => Patient::whereKey($patient->id)->notSeenYet()->exists(),   // never came to a session, alone or with others
                'patient_note' => $patientNote,
                'booked_by_type' => $bookedBy,
                'confirmed_at' => $status === AppointmentStatus::Confirmed ? now() : null,
                'approved_at' => $approval['because'] ? now() : null,
                'auto_approved_because' => $approval['because'],
                'approval_checks' => $approval['checks'] ?: null,   // what "new patients only" checked (none for the other policies)
                'hold_expires_at' => $status === AppointmentStatus::Pending ? now()->addMinutes(self::HOLD_MINUTES) : null,
                'confirmation_method' => $status === AppointmentStatus::Confirmed && $bookedBy === Actor::Staff ? ConfirmationMethod::Staff : null,
            ]));
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23P01') {
                throw ValidationException::withMessages(['starts_at' => 'Someone just booked that time. Pick another one.']);
            }

            throw $exception;
        }

        if ($hold) {
            return $appointment; // texts and the reminder come when the hold is confirmed (ConfirmHold)
        }

        // a request waits in the inbox; an approval by the clinic's rules is recorded there as done
        match (true) {
            $status === AppointmentStatus::Requested => $this->requestTask->open($appointment, $bookedBy, $this->decideApproval->deadline($appointment)),
            $approval['because'] !== null => $this->requestTask->approvedByRules($appointment, $bookedBy),
            default => null,
        };

        $this->booked($appointment);

        // A series texts once, for its first visit (BookAppointmentSeries); texts leave after the commit.
        if ($series === null) {
            DB::afterCommit(fn () => $this->messageAbout->handle($appointment, MessageKind::Booked));
        }

        return $appointment;
    }

    /** What follows a visit being booked (here, or a hold confirmed): the client's follow-up answered; once the clinic confirms it, what follows that. */
    public function booked(Appointment $appointment): void
    {
        $this->reachOut->settle($appointment);
        if ($appointment->status !== AppointmentStatus::Requested) {   // a request gets these once approved (AnswerVisitRequest)
            $this->confirmed($appointment);
        }
    }

    /** What a session the clinic confirmed gets: its reminder, and the forms its new people fill in before it. */
    public function confirmed(Appointment $appointment): void
    {
        $this->scheduleReminder($appointment);
        $this->sendForms->handle($appointment);
    }

    /**
     * A text the clinic's reminder_hours before the visit, unless that moment has already passed.
     * A moment outside the clinic's texting hours (a 2-hour reminder for an 8 AM visit) moves
     * earlier, to the end of the texting hours before it: a reminder the evening before beats one
     * at 6 AM, and one that came after the visit started.
     */
    public function scheduleReminder(Appointment $appointment): void
    {
        $settings = OrganizationSettings::for($appointment->organization_id);
        $hours = $settings->reminder_hours;
        // within the clinic's hours where its contact is (a client in another state isn't woken an hour early)
        $at = $hours > 0 ? $settings->lastTextingMoment($appointment->starts_at->copy()->subHours($hours), ClientTime::zone($appointment->patient, $appointment->location->timezone)) : null;

        $waiting = fn (ReminderKind $kind) => $appointment->reminders()->where('kind', $kind)->where('status', ReminderStatus::Scheduled)->exists();   // one of each (the database holds it)

        if ($at?->isFuture() && ! $waiting(ReminderKind::Ahead)) {
            $appointment->reminders()->create(['kind' => ReminderKind::Ahead, 'scheduled_at' => $at, 'status' => ReminderStatus::Scheduled]);
        }
        // a video session: the way in, minutes before (the session's own time: no waiting for the clinic's hours)
        $join = $appointment->starts_at->copy()->subMinutes(ReminderKind::JOIN_MINUTES);
        if ($hours > 0 && $appointment->visit_mode === VisitMode::Telehealth && $join->isFuture() && ! $waiting(ReminderKind::Join)) {   // reminders off: none of either
            $appointment->reminders()->create(['kind' => ReminderKind::Join, 'scheduled_at' => $join, 'status' => ReminderStatus::Scheduled]);
        }
    }

    /** @throws ValidationException when the provider has licenses on file and none for the patient's home state */
    private function ensureLicensedFor(Provider $provider, Patient $patient): void
    {
        if (($problem = self::licenseProblem($provider, $patient)) !== null) {
            throw ValidationException::withMessages(['visit_mode' => $problem]);
        }
    }

    /**
     * Why this provider can't see this patient by video (null: they can): across state lines, without a license
     * there, it would be practising without one. Only when both are on file.
     */
    public static function licenseProblem(Provider $provider, Patient $patient): ?string
    {
        $states = $provider->licensedStates();
        $home = $patient->addresses()->whereNotNull('state')->orderByDesc('is_primary')->orderByRaw("address_type = 'home' DESC")->value('state');

        return $states !== [] && $home !== null && ! in_array($home, $states, true)
            ? clinic_words("{$provider->full_name} isn't licensed in {$home}, where the :person lives. Book in person, or with a provider licensed there.")
            : null;
    }
}
