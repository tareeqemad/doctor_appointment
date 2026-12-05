<?php

namespace App\Models;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\Attendance;
use App\Enums\AutoApprovalReason;
use App\Enums\CancellationParty;
use App\Enums\CheckInMethod;
use App\Enums\ConfirmationMethod;
use App\Enums\ContinuityMatch;
use App\Enums\ReminderKind;
use App\Enums\SuperbillStatus;
use App\Enums\VisitMode;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HappensAtALocation;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use App\Support\Messaging\ClientTime;
use Carbon\CarbonInterface;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/** A booked visit. Overlaps are blocked by the database (appointments_no_overlap). */
class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use BelongsToOrganization, HappensAtALocation, HasFactory, HasPublicUlid, RecordsAuditTrail, RecordsAuthors, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'confirmation_method' => ConfirmationMethod::class,
            'check_in_method' => CheckInMethod::class,
            'continuity_match' => ContinuityMatch::class,
            'cancelled_by_party' => CancellationParty::class,
            'status' => AppointmentStatus::class,
            'visit_mode' => VisitMode::class,
            'booked_by_type' => Actor::class,
            'starts_at' => 'immutable_datetime',   // immutable: showing a time in a zone never changes the visit's own
            'ends_at' => 'immutable_datetime',
            'hold_expires_at' => 'datetime',
            'approved_at' => 'datetime',
            'auto_approved_because' => AutoApprovalReason::class,
            'approval_checks' => 'array',
            'confirmed_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'is_late_cancellation' => 'boolean',
            'is_overbooked' => 'boolean',
            'is_new_patient' => 'boolean',
            'patient_note' => 'encrypted',
            'no_show_risk_score' => 'decimal:3',
        ];
    }

    /** The client's first session: they haven't come to one yet, and none of theirs still to come is earlier. */
    public function isClientsFirst(): bool
    {
        return $this->is_new_patient && ! self::where('patient_id', $this->patient_id)->whereKeyNot($this->id)
            ->whereIn('status', AppointmentStatus::stillToCome())->where('starts_at', '<', $this->starts_at)->exists();
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Provider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /** @return HasMany<AppointmentAttendee, $this> who is in the session, and whether they came */
    public function attendees(): HasMany
    {
        return $this->hasMany(AppointmentAttendee::class);
    }

    /**
     * The diagnoses this session addressed, A first (clinical: the database shows them to the specialty's clinicians).
     *
     * @return HasMany<AppointmentDiagnosis, $this>
     */
    public function diagnoses(): HasMany
    {
        return $this->hasMany(AppointmentDiagnosis::class)->orderBy('rank');
    }

    /**
     * What this session is billed for, A first: the diagnoses kept for it (PointDiagnoses), else those of the
     * people it saw in effect on its day, the primary first. Only the ones the acting user may read (clinical RLS).
     *
     * @return Collection<int, PatientDiagnosis>
     */
    public function billedDiagnoses(): Collection
    {
        $kept = $this->diagnoses()->with('patientDiagnosis.diagnosisCode')->get()->pluck('patientDiagnosis')->filter()->values();

        return $kept->isNotEmpty() ? $kept : $this->diagnosisChoices();
    }

    /**
     * The diagnoses of the people it saw that were in effect on its day, the primary first: what its provider
     * picks the session's (up to four, in order) from. Only the ones the acting user may read (clinical RLS).
     *
     * @return Collection<int, PatientDiagnosis>
     */
    public function diagnosisChoices(): Collection
    {
        return PatientDiagnosis::query()->whereIn('patient_id', $this->attendees()->select('patient_id'))
            ->inEffectOn($this->localStart()->toDateString())->with('diagnosisCode')->orderByDesc('is_primary')->orderBy('diagnosed_on')->orderBy('id')->get();
    }

    /**
     * What it is billed as: its main code, then its add-ons, each with its fee.
     *
     * @return HasMany<AppointmentProcedure, $this>
     */
    public function procedures(): HasMany
    {
        return $this->hasMany(AppointmentProcedure::class)->orderBy('position');
    }

    /** Whether it is on an issued superbill: what it is billed as is then fixed (voiding the superbill frees it). */
    public function isOnIssuedSuperbill(): bool
    {
        return $this->superbillLines()->whereHas('superbill', fn (Builder $bill) => $bill->where('status', SuperbillStatus::Issued))->exists();
    }

    /** @return HasMany<SuperbillLine, $this> the superbills it was put on (issued or voided) */
    public function superbillLines(): HasMany
    {
        return $this->hasMany(SuperbillLine::class);
    }

    /** @return BelongsTo<PatientGroup, $this> a couple or family session: the group seen together */
    public function patientGroup(): BelongsTo
    {
        return $this->belongsTo(PatientGroup::class);
    }

    /**
     * Who the session is with, as screens show it: the couple or family for a group session, else the
     * person. Load patientGroup.members (and patient) first.
     *
     * @return array{name: string, initials: string}
     */
    public function shownAs(): array
    {
        return $this->patientGroup
            ? ['name' => $this->patientGroup->name, 'initials' => $this->patientGroup->initials]
            : ['name' => $this->patient->full_name, 'initials' => $this->patient->initials];
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return BelongsTo<AppointmentType, $this> */
    public function appointmentType(): BelongsTo
    {
        return $this->belongsTo(AppointmentType::class);
    }

    /** @return BelongsTo<VisitReason, $this> */
    public function visitReason(): BelongsTo
    {
        return $this->belongsTo(VisitReason::class);
    }

    /**
     * The Pulse conversation in which it was booked, if any.
     *
     * @return BelongsTo<AgentConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AgentConversation::class, 'agent_conversation_id');
    }

    /**
     * The recurring visits this one belongs to, if any.
     *
     * @return BelongsTo<AppointmentSeries, $this>
     */
    public function series(): BelongsTo
    {
        return $this->belongsTo(AppointmentSeries::class, 'appointment_series_id');
    }

    /**
     * The appointment this one replaced.
     *
     * @return BelongsTo<Appointment, $this>
     */
    public function rescheduledFrom(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'rescheduled_from_appointment_id');
    }

    /**
     * The conversation in which the AI agent booked it.
     *
     * @return BelongsTo<AgentConversation, $this>
     */
    public function agentConversation(): BelongsTo
    {
        return $this->belongsTo(AgentConversation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }

    /** @return HasMany<AppointmentStageChange, $this> */
    public function stageChanges(): HasMany
    {
        return $this->hasMany(AppointmentStageChange::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return HasMany<AppointmentRuleOverride, $this> */
    public function ruleOverrides(): HasMany
    {
        return $this->hasMany(AppointmentRuleOverride::class);
    }

    /** @return HasMany<AppointmentReminder, $this> */
    public function reminders(): HasMany
    {
        return $this->hasMany(AppointmentReminder::class);
    }

    /** How long after its end a video session can still be joined (it ran over). */
    public const VIDEO_OPEN_AFTER_MINUTES = 30;

    /**
     * Where a video session is joined: its own link, else its provider's room. Null when it isn't by video,
     * or isn't going ahead (a request not yet confirmed, a cancelled or missed session, one that is over).
     */
    public function videoUrl(): ?string
    {
        if ($this->visit_mode !== VisitMode::Telehealth || ! in_array($this->status, [AppointmentStatus::Confirmed, AppointmentStatus::CheckedIn], true)) {
            return null;
        }

        return $this->video_url ?? $this->provider?->telehealth_url;
    }

    /** When its video opens: the join reminder's minutes before it starts. */
    public function videoOpensAt(): CarbonInterface
    {
        return $this->starts_at->copy()->subMinutes(ReminderKind::JOIN_MINUTES);
    }

    /** When its video closes: a little after it ends (it ran over). */
    public function videoClosesAt(): CarbonInterface
    {
        return $this->ends_at->copy()->addMinutes(self::VIDEO_OPEN_AFTER_MINUTES);
    }

    /** Whether its video can be joined now: it has a link, and it is between the join reminder and a little after its end. */
    public function isVideoOpen(?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return $this->videoUrl() !== null && $at->between($this->videoOpensAt(), $this->videoClosesAt());
    }

    /**
     * What a client's page needs to offer the way in: the link, whether it is open now, and the window (the
     * page opens the button itself when the time comes), with the opening in the client's own time.
     *
     * @return array{video_url: ?string, is_video_open: bool, video_opens_at: string, video_closes_at: string, video_opens: string}
     */
    public function videoForClient(Patient $client): array
    {
        return [
            'video_url' => $this->videoUrl(),
            'is_video_open' => $this->isVideoOpen(),
            'video_opens_at' => $this->videoOpensAt()->toIso8601String(),
            'video_closes_at' => $this->videoClosesAt()->toIso8601String(),
            'video_opens' => ClientTime::say($this->videoOpensAt(), $client, $this->location->timezone, 'g:i A'),
        ];
    }

    /** Statuses of a visit that took place (or is taking place): it gets a note. */
    public const HELD = [AppointmentStatus::Confirmed, AppointmentStatus::CheckedIn, AppointmentStatus::Completed];

    /** @return HasOne<ProgressNote, $this> its progress note (a draft or signed) */
    public function note(): HasOne
    {
        return $this->hasOne(ProgressNote::class);
    }

    /**
     * Visits that need a progress note from their provider: held (past, not cancelled or missed), from the
     * clinic's notes_from date, and no signed note yet. A draft still counts as due.
     */
    public function scopeNeedsNote(Builder $query, CarbonInterface $since): Builder
    {
        return $query->whereIn('status', self::HELD)
            ->where('starts_at', '<', now())
            ->where('starts_at', '>=', $since)
            ->whereDoesntHave('note', fn (Builder $q) => $q->whereNotNull('signed_at'));
    }

    /** @return HasMany<PatientForm, $this> */
    public function forms(): HasMany
    {
        return $this->hasMany(PatientForm::class);
    }

    /**
     * Sessions a person (the patient id in $patientColumn, e.g. 'patients.id' in a subquery) is in, with
     * this attendance if given: the way to ask who was seen, since patient_id is only the session's contact.
     */
    public function scopeForPerson(Builder $query, string $patientColumn, ?Attendance $attendance = null): Builder
    {
        return $query->join('appointment_attendees', fn ($join) => $join
            ->on('appointment_attendees.appointment_id', '=', 'appointments.id')
            ->whereColumn('appointment_attendees.patient_id', $patientColumn)
            ->when($attendance, fn ($join) => $join->where('appointment_attendees.attendance', $attendance->value)));
    }

    /**
     * Of a person's sessions (joined to appointment_attendees: Patient::sessions(), forPerson()), those
     * still ahead that they're expected at.
     */
    public function scopeExpectedAhead(Builder $query): Builder
    {
        return $query->ahead()->where('appointment_attendees.attendance', Attendance::Expected);
    }

    /** Visits still ahead of the patient: not yet started, and requested, pending, confirmed or checked in. */
    public function scopeAhead(Builder $query): Builder
    {
        return $query->whereIn('status', AppointmentStatus::blocking())->where('starts_at', '>=', now());
    }

    /** Appointments that hold their time: requested, pending, confirmed or checked in. */
    public function scopeBlocking(Builder $query): Builder
    {
        return $query->whereIn('status', AppointmentStatus::blocking())->where('is_overbooked', false);
    }

    /**
     * The follow-up request this visit fulfils (follow_up_requests.appointment_id).
     *
     * @return HasOne<FollowUpRequest, $this>
     */
    public function followUpRequest(): HasOne
    {
        return $this->hasOne(FollowUpRequest::class);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return HasMany<AgentToolCall, $this> */
    public function agentToolCalls(): HasMany
    {
        return $this->hasMany(AgentToolCall::class);
    }

    /** @return HasMany<PatientAccessToken, $this> */
    public function accessTokens(): HasMany
    {
        return $this->hasMany(PatientAccessToken::class);
    }

    /**
     * The appointment that replaced this one.
     *
     * @return HasOne<Appointment, $this>
     */
    public function rescheduledTo(): HasOne
    {
        return $this->hasOne(Appointment::class, 'rescheduled_from_appointment_id');
    }
}
