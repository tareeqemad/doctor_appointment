<?php

namespace App\Support\Patients;

use App\Actions\Messages\ChangeEmailConsent;
use App\Actions\Messages\ChangeTextConsent;
use App\Actions\Notes\NoteAuthor;
use App\Enums\AppointmentStatus;
use App\Enums\Attendance;
use App\Enums\Channel;
use App\Enums\Direction;
use App\Enums\Feature;
use App\Enums\GrantStatus;
use App\Enums\MessageAuthor;
use App\Enums\MessagePrivacy;
use App\Enums\MessageStatus;
use App\Enums\NoteState;
use App\Enums\PatientFormStatus;
use App\Enums\PatientGroupKind;
use App\Enums\PatientPaymentStatus;
use App\Enums\PatientStatus;
use App\Enums\SuperbillStatus;
use App\Enums\VisitMode;
use App\Models\Appointment;
use App\Models\AppointmentProcedure;
use App\Models\FormTemplate;
use App\Models\Organization;
use App\Models\OrganizationPaymentAccount;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Models\PatientAccessGrant;
use App\Models\PatientConsent;
use App\Models\PatientContact;
use App\Models\PatientDiagnosis;
use App\Models\PatientEmail;
use App\Models\PatientForm;
use App\Models\PatientGroup;
use App\Models\PatientMessage;
use App\Models\PatientPayment;
use App\Models\PatientPhone;
use App\Models\ProgressNoteAddendum;
use App\Models\Superbill;
use App\Models\Task;
use App\Models\User;
use App\Services\SmsService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Inertia\Inertia;

/**
 * What a client's chart shows, section by section, for the person looking (what they may see and do):
 * who the client is, their sessions (the next one first, each past one with its note), how to reach
 * them and what they agreed to, the texts and emails with them, their forms, couples or families,
 * payments, and what's open for them in the inbox.
 */
final class PatientChart
{
    /** Sessions listed each way (ahead, past); the counts say how many in all. */
    private const SESSIONS_SHOWN = 10;

    /** "Show all": every session, up to this many each way (years of weekly sessions). */
    private const SESSIONS_ALL = 500;

    private const FORMS_SHOWN = 20;

    private const MESSAGES_SHOWN = 30;

    private const PAYMENTS_SHOWN = 10;

    private const SUPERBILLS_SHOWN = 10;

    /** Resolved diagnoses shown on the chart, the latest first (with how many there are in all). */
    private const RESOLVED_SHOWN = 10;

    private bool $clinicTexts;

    private string $timezone;

    public function __construct(private Patient $chart, private User $viewer, private bool $allSessions = false)
    {
        $chart->loadMissing('primaryProvider', 'phones', 'emails');
        $this->clinicTexts = SmsService::canText($chart->organization_id);
        $this->timezone = Organization::current()->timezone;
    }

    /** @return array<string, mixed> the page's props: the lighter sections at once, the rest as Inertia loads them */
    public function props(): array
    {
        $canEdit = $this->viewer->can('patients.edit');

        return [
            'patient' => $this->patient(),
            'glance' => $this->glance(),
            ...$this->sessions(),
            'notes' => $this->notes(),
            'diagnoses' => $this->diagnoses(),
            'phones' => $this->phones(),
            'consents' => $this->consents(),
            'tasks' => $this->tasks(),
            'forms' => $this->forms(),
            // the client portal: their way in (invited, in use, turned off), where the clinic has it
            'portal' => fn () => clinic_has(Feature::ClientPortal) ? $this->portal() : null,
            // couples and families: only where the clinic's specialty sees people together
            'groups' => fn () => clinic_has(Feature::SeeingTogether) ? $this->groups() : null,
            'texts' => $this->messages(),
            'payments' => fn () => $this->viewer->can('billing.view') ? $this->payments() : null,
            'superbills' => fn () => $this->viewer->can('billing.view') ? $this->superbills() : null,
            // their whole history in the clinic's Stripe, read from Stripe after the chart shows (it takes a moment)
            'stripeHistory' => Inertia::defer(fn () => $this->viewer->can('billing.view') && ($account = OrganizationPaymentAccount::first())
                ? [...StripeHistory::for($this->chart, $account), 'can_fix' => $this->viewer->can('settings.manage')] : null),
            'mergedFrom' => Patient::onlyTrashed()->where('merged_into_patient_id', $this->chart->id)->orderBy('merged_at')->get()
                ->map(fn (Patient $merged) => ['mrn' => $merged->mrn, 'when' => $merged->merged_at?->format('M j, Y')]),
            'endedCare' => $this->chart->ended_care_on ? [
                'on' => $this->chart->ended_care_on->format('M j, Y'),
                'why' => collect(constants('ended_care_reasons'))->firstWhere('value', $this->chart->ended_care_reason)['label'] ?? $this->chart->ended_care_reason,
            ] : null,
            'canEdit' => $canEdit,
            // the details form, when it opens (Edit)
            'clientForm' => Inertia::optional(fn () => $canEdit ? ClientForm::forClient($this->chart) : null),
            'canBook' => $this->viewer->can('appointments.book') && $this->chart->status === PatientStatus::Active,
            'canReadForms' => $this->viewer->can('notes.write'),
            // what the chart's own dialogs offer, for whoever may change it
            'privacyLevels' => fn () => $canEdit ? MessagePrivacy::options() : null,
            'emailConsent' => fn () => $canEdit ? ['disclosure' => ChangeEmailConsent::DISCLOSURE, 'takes_texts' => $this->clinicTexts && $this->chart->phones->contains('can_receive_sms', true)] : null,
            'referralSources' => fn () => constants('referral_sources'),
            'endedCareReasons' => fn () => constants('ended_care_reasons'),
            'groupKinds' => fn () => PatientGroupKind::options(),
            'formTemplates' => fn () => $canEdit
                ? FormTemplate::offered()->whereHas('versions')->orderBy('name')->get(['ulid', 'name'])->map(fn (FormTemplate $template) => ['value' => $template->ulid, 'label' => $template->name])
                : [],
        ];
    }

    /** @return array<string, mixed> */
    private function patient(): array
    {
        $chart = $this->chart;

        return [
            'ulid' => $chart->ulid,
            'name' => $chart->full_name,
            'mrn' => $chart->mrn,
            'age' => $chart->age,
            'born' => $chart->date_of_birth?->format('m/d/Y'),
            'sex' => $chart->sex_at_birth->label(),
            'gender' => constant_name('gender_identities', $chart->gender_identity),
            'preferred_name' => $chart->preferred_name,
            'pronouns' => $chart->pronouns,
            'language' => $chart->preferred_language === 'en' ? null : constant_name('languages', $chart->preferred_language),   // English goes without saying
            'address' => $this->address(),
            'emergency' => $this->emergencyContact(),
            // under 18: who acts for them, and who their messages go to
            'minor' => $chart->isMinor() ? ['value' => 'minor', 'label' => 'Under '.Patient::ADULT_AGE, 'color' => 'warning'] : null,
            'minor_messages' => match (true) {
                ! $chart->isMinor() => null,
                $chart->messagesGoTo() !== $chart->minorMessages() => 'Them, until a guardian is added',
                default => $chart->minorMessages()->label().($chart->minor_messages ? '' : " (the clinic's way)"),
            },
            'guardians' => $chart->guardians()->get()->map(fn (PatientContact $guardian) => [
                'name' => $guardian->full_name,
                'relationship' => constant_name('contact_relationships', $guardian->relationship),
                'phone' => $guardian->phone ? phone_format($guardian->phone) : null,
                'email' => $guardian->email,
                'reached_by' => collect([$guardian->takesTexts() ? 'texts' : null, $guardian->takesEmails() ? 'emails' : null])->filter()->join(' and ') ?: null,
            ]),
            'status' => badge($chart->status),
            'provider' => $chart->primaryProvider?->display_name,
            'since' => $chart->created_at->format('M j, Y'),
            // each address, and whether they agreed to the clinic's emails there; how messages reach them
            'emails' => $chart->emails->sortByDesc('is_primary')->values()->map(fn (PatientEmail $email) => ['email' => $email->email, 'takes_email' => $email->can_receive_email]),
            'prefers_email' => $chart->preferred_contact_channel === Channel::Email,
            // what their messages say: their own choice, or the clinic's way
            'message_privacy' => $chart->message_privacy?->value,
            'message_privacy_label' => $chart->messagePrivacy()->label().($chart->message_privacy ? '' : " (the clinic's way)"),
            'referral_source' => $chart->referral_source,
            'referral' => $chart->referral_source ? collect(constants('referral_sources'))->firstWhere('value', $chart->referral_source)['label'] ?? $chart->referral_source : null,
            'referral_note' => $chart->referral_note,
        ];
    }

    /** Their home address on one line, or null. */
    private function address(): ?string
    {
        $home = $this->chart->addresses()->where('is_primary', true)->first();
        $place = $home ? trim(collect([$home->city, trim("{$home->state} {$home->postal_code}")])->filter()->join(', ')) : '';

        return $home ? collect([$home->address_line1, $home->address_line2, $place])->filter()->join(', ') ?: null : null;
    }

    /** @return ?array{name: string, relationship: ?string, phone: ?string} who to call in an emergency */
    private function emergencyContact(): ?array
    {
        $contact = $this->chart->contacts()->where('is_emergency_contact', true)->where('is_guardian', false)->first();

        return $contact ? [
            'name' => $contact->full_name,
            'relationship' => constant_name('contact_relationships', $contact->relationship),
            'phone' => $contact->phone ? phone_format($contact->phone) : null,
        ] : null;
    }

    /**
     * What the session list doesn't say on its own: how many held, missed and cancelled late, and whether
     * they're due a follow-up (the same rule as the follow-up list).
     *
     * @return array{completed: int, no_shows: int, late_cancels: int, follow_up: ?string}
     */
    private function glance(): array
    {
        $row = $this->chart->sessions()->toBase()->selectRaw("
            count(*) filter (where attendance = 'attended') as completed,
            count(*) filter (where attendance = 'absent') as no_shows,
            count(*) filter (where is_late_cancellation) as late_cancels,
            max(starts_at) filter (where attendance = 'attended') as last_at
        ")->first();

        $days = OrganizationSettings::current()->follow_up_after_days;
        $isDue = $row->last_at !== null && $days > 0 && Patient::whereKey($this->chart->id)->dueFollowUp($days)->exists();

        return [
            'completed' => (int) $row->completed,
            'no_shows' => (int) $row->no_shows,
            'late_cancels' => (int) $row->late_cancels,
            'follow_up' => $isDue ? clinic_words('Nothing booked since the last :visit '.CarbonImmutable::parse($row->last_at)->diffForHumans().'.') : null,
        ];
    }

    /**
     * Every session they're in (theirs alone, and those with a partner or family, marked), ahead and past;
     * each past one of their own with where its note stands, for whoever writes notes (the front desk
     * never sees notes). The next one says when, and opens in the calendar.
     *
     * @return array{upcoming: Collection, past: Collection, visitCounts: array{upcoming: int, past: int}}
     */
    private function sessions(): array
    {
        $notesFrom = $this->viewer->can('notes.write') ? OrganizationSettings::current()->notes_from : null;
        $list = fn (bool $ahead) => $this->chart->sessions()
            ->with('appointmentType', 'provider', 'location', 'patientGroup.members', 'note:id,appointment_id,signed_at')
            ->when($ahead, fn ($q) => $q->expectedAhead(), fn ($q) => $q->where('appointments.starts_at', '<', now()))
            ->orderBy('appointments.starts_at', $ahead ? 'asc' : 'desc')
            ->limit($this->allSessions ? self::SESSIONS_ALL : self::SESSIONS_SHOWN)
            ->get()
            ->map(fn (Appointment $session) => [
                'ulid' => $session->ulid,
                'date' => $session->localStart()->format('D, M j, Y'),
                'time' => $session->localStart()->format('g:i A'),
                'what' => $session->appointmentType->name,
                'with' => $session->provider_id === $this->chart->primary_provider_id ? null : $session->provider->display_name,   // their own provider goes without saying (the header shows it)
                'where' => $session->visit_mode === VisitMode::Telehealth ? 'Video' : $session->location->name,
                'status' => badge($session->status),
                'is_late' => $session->is_late_cancellation,
                // a session with others: who else ("with Jordan"), as this person's chart says it; its note is on their shared page
                'together' => $session->patientGroup ? 'with '.$session->patientGroup->othersThan($this->chart) : null,
                'group' => $session->patientGroup?->ulid,
                // held with others, and this person didn't come
                'missed' => $session->patientGroup && $session->pivot->attendance === Attendance::Absent->value && $session->status !== AppointmentStatus::NoShow,
                'note' => ! $ahead && $notesFrom && ! $session->patientGroup && ($state = NoteState::of($session, $notesFrom)) ? badge($state) : null,
                'starts_in' => $ahead ? $session->starts_at->diffForHumans(['parts' => 1]) : null,
                'calendar' => route('appointments.calendar', ['view' => 'day', 'date' => $session->localStart()->toDateString(), 'location' => $session->location->ulid, 'provider' => $session->provider->ulid]),   // the calendar shows one location at a time
            ]);

        return [
            'upcoming' => $list(true),
            'past' => $list(false),
            'visitCounts' => [
                'upcoming' => $this->chart->sessions()->expectedAhead()->count(),
                'past' => $this->chart->sessions()->where('appointments.starts_at', '<', now())->count(),
            ],
        ];
    }

    /**
     * Where their care stands, for whoever reads notes (null for the front desk): the last signed note in
     * full, so the session ahead starts where the last one left off, and the next note this person owes
     * (with how many). The sessions list is the history (each past session with its note), so this repeats
     * none of it. Their sessions alone: a couple's or family's notes are on that group's page (ClientNotes).
     *
     * @return ?array{latest: ?array<string, mixed>, due: array{count: int, next: ?array{ulid: string, when: string}}}
     */
    private function notes(): ?array
    {
        if (! NoteAuthor::readsNotes($this->viewer)) {
            return null;
        }
        $notes = ClientNotes::of($this->viewer, $this->chart);
        $latest = $notes->latest();
        $toWrite = $notes->due()->with('provider', 'location')->get()->filter(fn (Appointment $visit) => NoteAuthor::canWrite($this->viewer, $visit))->values();

        return [
            'latest' => $latest ? [
                'visit' => $latest->visit_ulid,
                'when' => CarbonImmutable::parse($latest->visit_at)->setTimezone($this->timezone)->format('D, M j, Y'),
                'format' => $latest->format->label(),
                'by' => $latest->provider_id === $this->chart->primary_provider_id ? null : $latest->provider->display_name,   // their own provider goes without saying
                'sections' => collect($latest->format->sections())->map(fn (array $section, string $key) => ['label' => $section['label'], 'text' => $latest->content[$key] ?? ''])->values(),
                'addenda' => $latest->addenda->map(fn (ProgressNoteAddendum $addendum) => ['body' => $addendum->body, 'at' => $addendum->created_at->setTimezone($this->timezone)->format('M j, Y')]),
            ] : null,
            // the notes this person owes for them, the oldest first
            'due' => [
                'count' => $toWrite->count(),
                'next' => $toWrite->isEmpty() ? null : ['ulid' => $toWrite[0]->ulid, 'when' => $toWrite[0]->localStart()->format('D, M j')],
            ],
        ];
    }

    /** @return Collection<int, array<string, mixed>> each number, the main one first, and whether texts reach it */
    private function phones(): Collection
    {
        return $this->chart->phones->sortByDesc('is_primary')->values()->map(fn (PatientPhone $phone) => [
            'number' => $phone->formatted,
            'type' => ucfirst($phone->phone_type),
            'is_primary' => $phone->is_primary,
            ...match (true) {
                ChangeTextConsent::stoppedByText($phone->number_hash) => ['texts' => 'Texted STOP', 'texts_blocked' => true],
                $phone->can_receive_sms && ! $this->clinicTexts => ['texts' => 'Agreed to texts · clinic texting is off', 'texts_blocked' => true],   // none go until Settings → Texting is on
                $phone->can_receive_sms => ['texts' => 'Takes texts', 'texts_blocked' => false],
                default => ['texts' => 'No texts', 'texts_blocked' => false],
            },
        ]);
    }

    /** @return Collection<int, array<string, mixed>> the latest word on each kind of consent */
    private function consents(): Collection
    {
        return $this->chart->consents()->orderByDesc('decided_at')->orderByDesc('id')->get()
            ->unique(fn (PatientConsent $consent) => $consent->consent_type->value)->values()
            ->map(fn (PatientConsent $consent) => [
                'what' => $consent->consent_type->label(),
                'granted' => $consent->is_granted,
                'how' => $consent->source->label(),
                'when' => $consent->decided_at->format('M j, Y'),
            ]);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function tasks(): Collection
    {
        return $this->chart->tasks()->open()->orderBy('due_at')->get()->map(fn (Task $task) => [
            'title' => $task->title,
            'type' => $task->task_type->label(),
            'priority' => $task->priority->label(),
            'due' => $task->due_at?->diffForHumans(),
        ]);
    }

    /** @return Collection<int, array<string, mixed>> their forms: what waits, what's done, latest first */
    private function forms(): Collection
    {
        return $this->chart->forms()->with('template')->where('status', '<>', PatientFormStatus::Withdrawn)->latest('id')->limit(self::FORMS_SHOWN)->get()
            ->map(fn (PatientForm $form) => [
                'ulid' => $form->ulid,
                'name' => $form->template->name,
                'status' => badge($form->status),
                'is_open' => $form->status->isOpen(),
                'when' => ($form->completed_at ?? $form->created_at)->setTimezone($this->timezone)->format('M j, Y'),
            ]);
    }

    /**
     * Their way into the client portal: the latest grant (a live one, or the last turned off), the address
     * an invitation goes to, and whether they still owe their details (invited with only a name and an email).
     *
     * @return array{status: array<string, string>|null, email: string|null, invited: string|null, since: string|null, off: string|null, needs_details: bool}
     */
    private function portal(): array
    {
        $grant = PatientAccessGrant::where('patient_id', $this->chart->id)->with('email')->orderByRaw("status = 'revoked'")->latest('id')->first();
        $day = fn (?CarbonInterface $at) => $at?->copy()->setTimezone($this->timezone)->format('M j, Y');

        return [
            'status' => $grant ? badge($grant->status) : null,
            'email' => $grant && $grant->status !== GrantStatus::Revoked ? $grant->email?->email : $this->chart->emails->sortByDesc('is_primary')->first()?->email,
            'invited' => $day($grant?->invited_at),
            'since' => $day($grant?->accepted_at),
            'off' => $day($grant?->revoked_at),
            'needs_details' => $this->chart->date_of_birth === null,
        ];
    }

    /**
     * Their superbills, the latest first (issued or voided, never deleted), and what this user may do with them.
     *
     * @return array{list: Collection<int, array<string, mixed>>, count: int, can_issue: bool, can_share: bool}
     */
    private function superbills(): array
    {
        $canCharge = $this->viewer->can('billing.charge');
        $usesPortal = clinic_has(Feature::ClientPortal) && PatientAccessGrant::where('patient_id', $this->chart->id)->live()->exists();

        return [
            'list' => $this->chart->superbills()->latest('id')->limit(self::SUPERBILLS_SHOWN)->get()->map(fn (Superbill $superbill) => [
                'ulid' => $superbill->ulid,
                'number' => $superbill->number(),
                'period' => $superbill->starts_on->format('M j').' – '.$superbill->ends_on->format('M j, Y'),
                'total_cents' => $superbill->total_fee_cents,
                'status' => badge($superbill->status),
                'is_voided' => $superbill->status === SuperbillStatus::Voided,
                'void_reason' => $superbill->void_reason,
                'shared' => $superbill->shared_at?->copy()->setTimezone($this->timezone)->format('M j, Y'),
            ]),
            'count' => $this->chart->superbills()->count(),
            'can_issue' => $canCharge,
            'can_share' => $canCharge && $usesPortal,
            'monthly' => $this->chart->has_monthly_superbill,
            // the clinic's day for monthly superbills (0: the clinic doesn't make them)
            'monthly_day' => OrganizationSettings::current()->superbill_monthly_day,
        ];
    }

    /** @return Collection<int, array<string, mixed>> the couples and families they're seen in */
    private function groups(): Collection
    {
        return $this->chart->patientGroups()->with('members')
            ->when($this->viewer->can('notes.write'), fn ($q) => $q->withCount('notes'))
            ->get()->map(fn (PatientGroup $group) => [
                'ulid' => $group->ulid,
                'kind' => $group->kind->label(),
                'name' => $group->name,
                'ended' => $group->ended_on?->format('M j, Y'),
                'notes' => $group->notes_count ?? null,   // only for whoever writes notes
            ]);
    }

    /** @return Collection<int, array<string, mixed>> what passed between them and the clinic, texts and emails, in order */
    private function messages(): Collection
    {
        return $this->chart->messages()->with('contact')->whereIn('channel', [Channel::Sms, Channel::Email])->latest('id')->limit(self::MESSAGES_SHOWN)->get()->reverse()->values()
            ->map(function (PatientMessage $text) {
                $inbound = $text->direction === Direction::Inbound;
                $guardian = $text->contact ? "{$text->contact->full_name} (guardian)" : null;   // a minor's message to or from their guardian

                return [
                    'is_email' => $text->channel === Channel::Email,
                    'from' => $inbound ? 'patient' : ($text->author_type === MessageAuthor::Staff ? 'staff' : 'clinic'),
                    'by' => $inbound ? ($guardian ?? clinic_words(':Person')) : ($text->author_type === MessageAuthor::Staff ? 'Staff' : 'Clinic'),
                    'to' => $inbound ? null : $guardian,
                    'body' => $text->body,
                    'at' => $text->created_at->diffForHumans(),
                    'failed' => $text->status === MessageStatus::Failed,
                ];
            });
    }

    /**
     * What they owe: the fees of the sessions they were seen in, as the session's contact (a couple's or
     * family's main contact pays for the session), less what they paid. Never below nothing.
     */
    private function balanceCents(): int
    {
        $fees = (int) AppointmentProcedure::query()
            ->whereIn('appointment_id', $this->chart->appointments()->reorder()->where('status', AppointmentStatus::Completed)->select('appointments.id'))
            ->sum('fee_cents');
        $paid = (int) $this->chart->payments()->where('status', PatientPaymentStatus::Succeeded)->sum('amount_cents');

        return max(0, $fees - $paid);
    }

    /**
     * Their diagnoses, for their clinicians (whoever reads notes; the database shows the specialty's
     * clinicians only): every current one, the primary first, then the latest resolved ones and how many
     * there are in all (a long history stays one index read, never the whole of it). Null for anyone else.
     *
     * @return ?array{current: list<array<string, mixed>>, resolved: list<array<string, mixed>>, resolved_count: int, can_add: bool}
     */
    private function diagnoses(): ?array
    {
        if (! NoteAuthor::readsNotes($this->viewer)) {
            return null;
        }
        $row = fn (PatientDiagnosis $diagnosis) => [
            'ulid' => $diagnosis->ulid,
            'code' => $diagnosis->diagnosisCode->code,
            'description' => $diagnosis->diagnosisCode->description,
            'is_primary' => $diagnosis->is_primary,
            'since' => $diagnosis->diagnosed_on->format('M j, Y'),
            'since_date' => $diagnosis->diagnosed_on->toDateString(),
            'until' => $diagnosis->resolved_on?->format('M j, Y'),
            'by' => $diagnosis->provider->display_name,
        ];
        $resolved = $this->chart->diagnoses()->whereNotNull('resolved_on');

        return [
            'current' => $this->chart->diagnoses()->current()->with('diagnosisCode', 'provider')->orderByDesc('is_primary')->orderBy('diagnosed_on')->orderBy('id')->get()->map($row)->all(),
            'resolved' => (clone $resolved)->with('diagnosisCode', 'provider')->orderByDesc('resolved_on')->orderByDesc('id')->limit(self::RESOLVED_SHOWN)->get()->map($row)->all(),
            'resolved_count' => $resolved->count(),
            'can_add' => $this->viewer->provider !== null,
        ];
    }

    /**
     * Their card on file in the clinic's own Stripe, what was charged lately, and the recent sessions a
     * charge can be for (the latest past one not yet paid, first). Null while Stripe isn't connected:
     * Settings says how, the chart has nothing to show.
     *
     * @return ?array<string, mixed>
     */
    private function payments(): ?array
    {
        if (! OrganizationPaymentAccount::exists()) {
            return null;
        }
        $customer = $this->chart->cardOnFile();
        // a session owes the fees of what it is billed as (its codes), null while it has none
        $sessions = $this->chart->sessions()->with('location')->withSum('procedures as fee_cents', 'fee_cents')->where('appointments.starts_at', '>', now()->subDays(60))->where('appointments.starts_at', '<', now()->addDay())
            ->orderByDesc('appointments.starts_at')->limit(12)->get();
        $paid = $this->chart->payments()->where('status', PatientPaymentStatus::Succeeded)->whereIn('appointment_id', $sessions->modelKeys())
            ->groupBy('appointment_id')->selectRaw('appointment_id, sum(amount_cents) AS paid_cents')->pluck('paid_cents', 'appointment_id');
        $due = fn (Appointment $session) => $session->fee_cents === null ? null : max(0, $session->fee_cents - (int) ($paid[$session->id] ?? 0));

        return [
            'balance_cents' => $this->balanceCents(),
            'card' => $customer?->card(),
            'card_expired' => $customer?->hasExpiredCard() ?? false,
            'can_charge' => $customer !== null && $this->viewer->can('billing.charge'),
            'sessions' => $sessions->map(fn (Appointment $session) => [
                'ulid' => $session->ulid,
                'label' => $session->localStart()->format('D, M j · g:i A').match (true) {
                    $due($session) === 0, $due($session) === null && $paid->has($session->id) => ' · paid',
                    $due($session) !== null => ' · '.money($due($session)).' due',
                    default => '',
                },
                'is_paid' => $due($session) === 0 || ($due($session) === null && $paid->has($session->id)),
                'due_cents' => $due($session),   // what the charge starts at
            ]),
            'history' => $this->chart->payments()->with('appointment.location', 'createdBy:id,name')->latest('id')->limit(self::PAYMENTS_SHOWN)->get()->map(fn (PatientPayment $payment) => [
                'ulid' => $payment->ulid,
                'amount_cents' => $payment->amount_cents,
                'status' => badge($payment->status),
                'when' => $payment->created_at->diffForHumans(),
                'session' => $payment->appointment?->localStart()->format('M j'),
                'card' => $payment->card(),
                'by' => $payment->createdBy?->name,
                'reason' => $payment->failure_reason,
            ]),
        ];
    }
}
