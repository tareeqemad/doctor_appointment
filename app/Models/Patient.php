<?php

namespace App\Models;

use App\Enums\Attendance;
use App\Enums\Channel;
use App\Enums\MessagePrivacy;
use App\Enums\MinorMessages;
use App\Enums\PatientStatus;
use App\Enums\SexAtBirth;
use App\Enums\TaskType;
use App\Enums\TypeAudience;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\Filterable;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use App\Services\SmsService;
use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Patient extends Model
{
    /** @use HasFactory<PatientFactory> */
    use BelongsToOrganization, Filterable, HasFactory, HasPublicUlid, RecordsAuditTrail, RecordsAuthors, SoftDeletes;

    /** The age a client acts for themselves: under it, their guardians come in (MinorMessages). */
    public const ADULT_AGE = 18;

    protected $guarded = ['id'];

    /** The database's default, on a new chart before it is read back: a chart made a moment ago is active. */
    protected $attributes = ['status' => 'active', 'message_privacy' => null];

    protected function casts(): array
    {
        return [
            'preferred_contact_channel' => Channel::class,
            'message_privacy' => MessagePrivacy::class,
            'minor_messages' => MinorMessages::class,
            'date_of_birth' => 'date',
            'has_monthly_superbill' => 'boolean',
            'sex_at_birth' => SexAtBirth::class,
            'status' => PatientStatus::class,
            'deceased_on' => 'date',
            'ended_care_on' => 'date',
            'merged_at' => 'datetime',
            'referral_note' => 'encrypted',
        ];
    }

    /** @return BelongsTo<Patient, $this> the chart this one was merged into (MergePatients), when it was a duplicate */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'merged_into_patient_id');
    }

    /** @return HasMany<PatientPhone, $this> */
    public function phones(): HasMany
    {
        return $this->hasMany(PatientPhone::class);
    }

    /** How much their messages say: what they asked for, else the clinic's way (MessagePrivacy). */
    public function messagePrivacy(): MessagePrivacy
    {
        return $this->message_privacy ?? OrganizationSettings::for($this->organization_id)->message_privacy;
    }

    /** Their time zone, from the state of their main address (config ui.us_state_timezones); null when it isn't known. Read once per chart loaded. */
    public function timezone(): ?string
    {
        return once(function () {
            $state = $this->addresses()->orderByDesc('is_primary')->value('state');

            return $state ? config("ui.us_state_timezones.{$state}") : null;
        });
    }

    /** The address the patient agreed to get the clinic's emails at (their main one first), or null. From `emails` when loaded. */
    public function emailableAddress(): ?PatientEmail
    {
        return $this->relationLoaded('emails')
            ? $this->emails->where('can_receive_email', true)->sortByDesc('is_primary')->first()
            : $this->emails()->where('can_receive_email', true)->orderByDesc('is_primary')->first();
    }

    /** The number they agreed to texts on, the primary one first: their consent, whether or not the clinic texts now. From `phones` when loaded. */
    public function textablePhone(): ?PatientPhone
    {
        return $this->relationLoaded('phones')
            ? $this->phones->where('can_receive_sms', true)->sortByDesc('is_primary')->first()
            : $this->phones()->where('can_receive_sms', true)->orderByDesc('is_primary')->first();
    }

    /** The number a text reaches them on now: one they agreed to, while the clinic's texting is on (SmsService). */
    public function reachablePhone(): ?PatientPhone
    {
        return SmsService::canText($this->organization_id) ? $this->textablePhone() : null;
    }

    /** @return HasOne<PatientPhone, $this> */
    public function primaryPhone(): HasOne
    {
        return $this->hasOne(PatientPhone::class)->where('is_primary', true);
    }

    /** @return BelongsTo<Provider, $this> */
    public function primaryProvider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'primary_provider_id');
    }

    /** @return HasMany<PatientIdentifier, $this> */
    public function identifiers(): HasMany
    {
        return $this->hasMany(PatientIdentifier::class);
    }

    /** @return HasMany<PatientEmail, $this> */
    public function emails(): HasMany
    {
        return $this->hasMany(PatientEmail::class);
    }

    /** @return HasMany<PatientAddress, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(PatientAddress::class);
    }

    /** @return HasMany<PatientContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(PatientContact::class);
    }

    /** @return HasMany<PatientContact, $this> who acts for a client under 18, the first added first */
    public function guardians(): HasMany
    {
        return $this->contacts()->where('is_guardian', true)->orderBy('id');
    }

    /** Under 18 today. */
    public function isMinor(): bool
    {
        return $this->date_of_birth !== null && $this->age < self::ADULT_AGE;
    }

    /** Who a minor's messages go to: their chart's choice, else their clinic's for their age; null for an adult (to them). */
    public function minorMessages(): ?MinorMessages
    {
        return $this->isMinor() ? $this->minor_messages ?? OrganizationSettings::for($this->organization_id)->minorMessagesAt($this->age) : null;
    }

    /**
     * Who a minor's messages go to now: as set, except to the client themselves while no guardian is on
     * file (a chart from before guardians, or one still being completed), so nothing stops silently.
     */
    public function messagesGoTo(): ?MinorMessages
    {
        $who = $this->minorMessages();

        return $who?->reachesGuardian() && $this->guardians()->doesntExist() ? MinorMessages::Client : $who;
    }

    /** @return HasMany<PatientDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(PatientDocument::class);
    }

    /** @return HasMany<PatientConsent, $this> */
    public function consents(): HasMany
    {
        return $this->hasMany(PatientConsent::class);
    }

    /** @return HasMany<InsurancePolicy, $this> */
    public function insurancePolicies(): HasMany
    {
        return $this->hasMany(InsurancePolicy::class)->orderBy('coverage_order');
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class)->orderByDesc('starts_at');
    }

    /**
     * Adds last_session_at (the latest session they came to) and next_session_at (the next one they're
     * expected at), each an index lookup per row on (organization_id, patient_id, attendance).
     */
    public function scopeWithSessionDates(Builder $query): Builder
    {
        $sessions = fn (Attendance $attendance) => Appointment::query()->select('appointments.starts_at')->forPerson('patients.id', $attendance)->limit(1);

        return $query->addSelect([
            'last_session_at' => $sessions(Attendance::Attended)->orderByDesc('appointments.starts_at'),
            'next_session_at' => $sessions(Attendance::Expected)->ahead()->orderBy('appointments.starts_at'),   // forPerson(Expected) + ahead() = expectedAhead()
        ]);
    }

    /**
     * Every session they are in, theirs alone or with a partner or family, with whether they came
     * (pivot attendance). Being seen is this, never appointments(): that's where they're the contact.
     *
     * @return BelongsToMany<Appointment, $this>
     */
    public function sessions(): BelongsToMany
    {
        return $this->belongsToMany(Appointment::class, 'appointment_attendees')->withPivot('attendance');
    }

    /** @return BelongsToMany<PatientGroup, $this> the couple or family they are seen with */
    public function patientGroups(): BelongsToMany
    {
        return $this->belongsToMany(PatientGroup::class, 'patient_group_members')->using(PatientGroupMember::class)->withTimestamps();
    }

    /** @return HasOne<Appointment, $this> their latest session alone, whatever its status (the type they usually book alone) */
    public function latestVisit(): HasOne
    {
        return $this->hasOne(Appointment::class)->ofMany(['starts_at' => 'max'], fn (Builder $q) => $q->whereNull('appointments.patient_group_id'));
    }

    /**
     * The patient as the booking form shows them: who, enough to tell them apart, and what they
     * usually book with whom, and who they're seen with, each with what they usually book together (load
     * latestVisit.appointmentType, primaryProvider and patientGroups.members, patientGroups.latestSession.appointmentType first).
     *
     * @return array{ulid: string, name: string, detail: string, provider: ?string, type: ?string, groups: list<array{ulid: string, name: string, kind: string, audience: string, type: ?string}>}
     */
    public function forBooking(): array
    {
        return [
            // the couples and families they're still seen with: a session can be for one of those
            'groups' => $this->patientGroups->whereNull('ended_on')->values()->map(fn (PatientGroup $group) => [
                'ulid' => $group->ulid,
                'name' => $group->name,
                'kind' => $group->kind->label(),
                'audience' => TypeAudience::for($group->kind)->value,   // the visit types their sessions can be
                'type' => $group->latestSession?->appointmentType?->code,
            ])->all(),
            'ulid' => $this->ulid,
            'name' => $this->full_name,
            'detail' => patient_id_line($this),
            'provider' => $this->primaryProvider?->ulid,
            'type' => $this->latestVisit?->appointmentType?->code,
            // never booked: their first session is a new client's (a consultation or intake), not a regular one
            'is_new' => $this->latestVisit === null,
        ];
    }

    /** @return HasMany<FollowUpRequest, $this> */
    public function followUpRequests(): HasMany
    {
        return $this->hasMany(FollowUpRequest::class);
    }

    /** @return HasMany<WaitlistEntry, $this> */
    public function waitlistEntries(): HasMany
    {
        return $this->hasMany(WaitlistEntry::class);
    }

    /** @return HasMany<PaymentCustomer, $this> who they are in the clinic's Stripe account (a saved card) */
    public function paymentCustomers(): HasMany
    {
        return $this->hasMany(PaymentCustomer::class);
    }

    /** Who they are in the clinic's Stripe account with a card saved (the most recently read); null: no card. */
    public function cardOnFile(): ?PaymentCustomer
    {
        return $this->paymentCustomers()->whereNotNull('external_payment_method_id')->latest('synced_at')->first();
    }

    /** @return HasMany<PatientDiagnosis, $this> current and resolved; only the specialty's clinicians read them */
    public function diagnoses(): HasMany
    {
        return $this->hasMany(PatientDiagnosis::class);
    }

    /** @return HasMany<PatientPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(PatientPayment::class);
    }

    /** @return HasMany<Superbill, $this> */
    public function superbills(): HasMany
    {
        return $this->hasMany(Superbill::class);
    }

    /** @return HasMany<PatientMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(PatientMessage::class);
    }

    /** @return HasMany<AgentConversation, $this> */
    public function agentConversations(): HasMany
    {
        return $this->hasMany(AgentConversation::class);
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => "{$this->first_name} {$this->last_name}");
    }

    protected function initials(): Attribute
    {
        return Attribute::get(fn () => mb_strtoupper(mb_substr($this->first_name, 0, 1).mb_substr($this->last_name, 0, 1)));
    }

    protected function age(): Attribute
    {
        return Attribute::get(fn () => $this->date_of_birth?->age);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return HasMany<ProgressNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(ProgressNote::class);
    }

    /**
     * The latest time the clinic reached out to them as a follow-up (open or done): Patients → Journey.
     *
     * @return HasOne<Task, $this>
     */
    public function latestFollowUp(): HasOne
    {
        return $this->hasOne(Task::class)->ofMany(['id' => 'max'], fn (Builder $q) => $q->where('task_type', TaskType::FollowUpOutreach));
    }

    /** @return HasMany<PatientForm, $this> */
    public function forms(): HasMany
    {
        return $this->hasMany(PatientForm::class);
    }

    /** @return HasMany<PatientAccessToken, $this> */
    public function accessTokens(): HasMany
    {
        return $this->hasMany(PatientAccessToken::class);
    }

    /** @return HasMany<AppointmentAttendee, $this> their place in each session, and whether they came */
    public function attendances(): HasMany
    {
        return $this->hasMany(AppointmentAttendee::class);
    }

    /** Seen at least once: they came to a session (alone or with others). Attendance alone answers it. */
    public function scopeHasBeenSeen(Builder $query): Builder
    {
        return $query->whereHas('attendances', fn (Builder $q) => $q->where('attendance', Attendance::Attended));
    }

    /** Never seen yet: no session they came to. */
    public function scopeNotSeenYet(Builder $query): Builder
    {
        return $query->whereDoesntHave('attendances', fn (Builder $q) => $q->where('attendance', Attendance::Attended));
    }

    /** With a session still ahead that they're expected at (requested, pending, confirmed or checked in). */
    public function scopeHasVisitAhead(Builder $query, bool $has = true): Builder
    {
        $ahead = fn (Builder $q) => $q->expectedAhead();

        return $has ? $query->whereHas('sessions', $ahead) : $query->whereDoesntHave('sessions', $ahead);
    }

    /**
     * Active clients due a follow-up: seen before, the last visit $days or more ago, and nothing booked
     * ahead (Settings → Booking: follow up after). They show on their chart and in Clients → Journey.
     */
    public function scopeDueFollowUp(Builder $query, int $days): Builder
    {
        return $query->where('status', PatientStatus::Active)
            ->hasBeenSeen()
            ->seenWithin($days, false)
            ->hasVisitAhead(false);
    }

    /** Under 18 today, as isMinor() says it for one chart. */
    public function scopeMinor(Builder $query): Builder
    {
        return $query->whereDate('date_of_birth', '>', now()->subYears(self::ADULT_AGE)->toDateString());
    }

    /**
     * Charts this number belongs to: one of the client's own phones, or, while they're under 18, a
     * guardian's (a parent calling or booking for their child). A guardian's number stops counting the
     * day the client turns 18.
     */
    public function scopeOnNumber(Builder $query, string $numberHash): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->whereHas('phones', fn (Builder $phones) => $phones->where('number_hash', $numberHash))
            ->orWhere(fn (Builder $minor) => $minor->minor()->whereHas('guardians', fn (Builder $guardians) => $guardians->where('phone_hash', $numberHash))));
    }

    /** The guardian this number is, while the client is under 18. */
    public function guardianOnNumber(?string $numberHash): ?PatientContact
    {
        return $numberHash !== null && $this->isMinor() ? $this->guardians()->where('phone_hash', $numberHash)->first() : null;
    }

    /** Came to a session in the last $days days (or, with $was false, didn't). */
    public function scopeSeenWithin(Builder $query, int $days, bool $was = true): Builder
    {
        $recent = fn (Builder $q) => $q->where('appointment_attendees.attendance', Attendance::Attended)->where('appointments.starts_at', '>', now()->subDays($days));

        return $was ? $query->whereHas('sessions', $recent) : $query->whereDoesntHave('sessions', $recent);
    }
}
