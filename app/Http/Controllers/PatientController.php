<?php

namespace App\Http\Controllers;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Messages\ChangeEmailConsent;
use App\Actions\Messages\ChangeTextConsent;
use App\Enums\AppointmentStatus;
use App\Enums\Attendance;
use App\Enums\AuditAction;
use App\Enums\Channel;
use App\Enums\ClientGroupKind;
use App\Enums\ClientPaymentStatus;
use App\Enums\Direction;
use App\Enums\MessageAuthor;
use App\Enums\MessagePrivacy;
use App\Enums\MessageStatus;
use App\Enums\PatientFormStatus;
use App\Enums\PatientStatus;
use App\Enums\VisitMode;
use App\Filters\PatientFilter;
use App\Http\Resources\PatientResource;
use App\Models\Appointment;
use App\Models\ClientGroup;
use App\Models\ClientPayment;
use App\Models\ClinicMessagingAccount;
use App\Models\ClinicPaymentAccount;
use App\Models\ClinicSettings;
use App\Models\FormTemplate;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientConsent;
use App\Models\PatientEmail;
use App\Models\PatientForm;
use App\Models\PatientMessage;
use App\Models\PatientPhone;
use App\Models\ProgressNote;
use App\Models\Task;
use App\Support\Patients\PossibleDuplicates;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PatientController extends Controller
{
    /** Visits listed each way (upcoming, past); the counts say how many in all. */
    private const VISITS_SHOWN = 10;

    /** "Show all" on the chart: every visit, up to this many each way (years of weekly sessions). */
    private const VISITS_ALL = 500;

    /** The forms shown on the chart, latest first. */
    private const FORMS_SHOWN = 20;

    /** The latest texts shown on the chart. */
    private const TEXTS_SHOWN = 30;

    /** Charges shown on the chart, newest first. */
    private const PAYMENTS_SHOWN = 10;

    public function index(): Response
    {
        $filters = PatientFilter::current();

        $query = Patient::query()
            ->with('primaryPhone')
            ->withSessionDates()
            ->withExists(['clientGroups as is_seen_together' => fn ($q) => $q->stillSeen()])
            ->filter($filters)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id'); // stable order between scroll loads

        return Inertia::render('patients/Index', [
            // Infinite scroll asks for ?page=N and only this prop is reloaded and appended.
            'patients' => Inertia::scroll(function () use ($query) {
                $timezone = Organization::current()->timezone;

                return (clone $query)->simplePaginate(config('ui.index.per_page'))->through(fn (Patient $patient) => (new PatientResource($patient, $timezone))->resolve());
            })->matchOn('data.ulid'),
            'total' => fn () => $query->count(),
            'filters' => $filters->values(),
            'statuses' => enum_options(PatientStatus::class),
            // charts that may be one person, for someone who can merge them
            'possibleDuplicates' => fn () => request()->user()->can('patients.edit') ? PossibleDuplicates::count() : 0,
            'figures' => fn () => [
                ['label' => clinic_words('Total :people'), 'value' => Patient::count()],
                ['label' => 'Active', 'value' => Patient::where('status', PatientStatus::Active)->count(), 'tone' => 'success'],
                ['label' => 'New this month', 'value' => Patient::where('created_at', '>=', now()->startOfMonth())->count(), 'tone' => 'primary'],
            ],
        ]);
    }

    /**
     * One chart: who they are, how to reach them (and whether they take texts), their visits, the
     * texts with them, what's open for them in the inbox, their consents, and the charts merged into
     * this one. Seeing a chart is audited. A merged chart's address leads to the chart it joined.
     */
    public function show(string $patient, RecordAuditEvent $recordAuditEvent): Response|RedirectResponse
    {
        $chart = Patient::withTrashed()->where('ulid', $patient)->firstOrFail();
        if ($chart->trashed()) {
            abort_if($chart->mergedInto === null, 404);

            return to_route('patients.show', $chart->mergedInto->ulid)->with('warning', "{$chart->mrn} was merged into this chart.");
        }
        $chart->load('primaryProvider', 'phones', 'emails');
        $recordAuditEvent->handle(AuditAction::View, $chart);
        $clinicTexts = ClinicMessagingAccount::canText($chart->organization_id);

        // every session they're in: theirs alone, and those with a partner or family (marked)
        $visits = fn (bool $ahead) => $chart->sessions()
            ->with('appointmentType', 'provider', 'location', 'clientGroup.members')
            ->when($ahead, fn ($q) => $q->expectedAhead(), fn ($q) => $q->where('appointments.starts_at', '<', now()))
            ->orderBy('appointments.starts_at', $ahead ? 'asc' : 'desc')
            ->limit(request()->query('visits') === 'all' ? self::VISITS_ALL : self::VISITS_SHOWN)
            ->get()
            ->map(fn (Appointment $visit) => [
                'ulid' => $visit->ulid,
                'when' => $visit->localStart()->format('D, M j, Y g:i A'),
                'what' => $visit->appointmentType->name,
                'with' => $visit->provider_id === $chart->primary_provider_id ? null : $visit->provider->display_name,   // their own provider goes without saying (Contact shows it)
                'where' => $visit->visit_mode === VisitMode::Telehealth ? 'Video' : $visit->location->name,
                'status' => badge($visit->status),
                'is_late' => $visit->is_late_cancellation,
                // a session with others: who else ("with Jordan"), as this person's chart says it
                'together' => $visit->clientGroup ? 'with '.$visit->clientGroup->othersThan($chart) : null,
                // held with others, and this person didn't come
                'missed' => $visit->clientGroup && $visit->pivot->attendance === Attendance::Absent->value && $visit->status !== AppointmentStatus::NoShow,
            ]);

        return Inertia::render('patients/Show', [
            'patient' => [
                'ulid' => $chart->ulid,
                'name' => $chart->full_name,
                'initials' => $chart->initials,
                'mrn' => $chart->mrn,
                'born' => $chart->date_of_birth->format('m/d/Y')." ({$chart->age})",
                'sex' => $chart->sex_at_birth->label(),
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
            ],
            'privacyLevels' => fn () => request()->user()->can('patients.edit') ? collect(MessagePrivacy::cases())->map(fn (MessagePrivacy $level) => ['value' => $level->value, 'label' => $level->label(), 'description' => $level->description()]) : null,
            'emailConsent' => fn () => request()->user()->can('patients.edit') ? ['disclosure' => ChangeEmailConsent::DISCLOSURE, 'takes_texts' => $chart->textablePhone() !== null] : null,
            'referralSources' => fn () => constants('referral_sources'),
            'endedCareReasons' => fn () => constants('ended_care_reasons'),
            'endedCare' => $chart->ended_care_on ? [
                'on' => $chart->ended_care_on->format('M j, Y'),
                'why' => collect(constants('ended_care_reasons'))->firstWhere('value', $chart->ended_care_reason)['label'] ?? $chart->ended_care_reason,
            ] : null,
            'canEdit' => request()->user()->can('patients.edit'),
            // notes of their own sessions, for whoever writes notes (the front desk never sees them), latest first;
            // those of sessions with a partner or family are on that couple's or family's page
            'notes' => request()->user()->can('notes.write') ? $chart->notes()
                ->join('appointments', 'appointments.id', '=', 'progress_notes.appointment_id')
                ->whereNull('appointments.client_group_id')
                ->orderByDesc('appointments.starts_at')
                ->limit(self::VISITS_SHOWN)
                ->get(['progress_notes.format', 'progress_notes.signed_at', 'appointments.ulid as visit_ulid', 'appointments.starts_at as visit_at'])
                ->map(fn (ProgressNote $note) => [
                    'visit' => $note->visit_ulid,
                    'when' => CarbonImmutable::parse($note->visit_at)->setTimezone(Organization::current()->timezone)->format('D, M j, Y'),
                    'format' => $note->format->label(),
                    'signed' => $note->signed_at !== null,
                ]) : null,
            // their forms: what waits, what's done (the latest of each), and what can be sent
            'forms' => $chart->forms()->with('template')->where('status', '<>', PatientFormStatus::Withdrawn)->latest('id')->limit(self::FORMS_SHOWN)->get()
                ->map(fn (PatientForm $form) => [
                    'ulid' => $form->ulid,
                    'name' => $form->template->name,
                    'status' => badge($form->status),
                    'is_open' => $form->status->isOpen(),
                    'when' => ($form->completed_at ?? $form->created_at)->setTimezone(Organization::current()->timezone)->format('M j, Y'),
                ]),
            'formTemplates' => fn () => request()->user()->can('patients.edit')
                ? FormTemplate::offered()->whereHas('versions')->orderBy('name')->get(['ulid', 'name'])->map(fn (FormTemplate $template) => ['value' => $template->ulid, 'label' => $template->name])
                : [],
            'canReadForms' => request()->user()->can('notes.write'),
            'groupKinds' => fn () => ClientGroupKind::options(),
            'groups' => fn () => $chart->clientGroups()->with('members')
                ->when(request()->user()->can('notes.write'), fn ($q) => $q->withCount('notes'))
                ->get()->map(fn (ClientGroup $group) => [
                    'ulid' => $group->ulid,
                    'kind' => $group->kind->label(),
                    'name' => $group->name,
                    'ended' => $group->ended_on?->format('M j, Y'),
                    'notes' => $group->notes_count ?? null,   // only for whoever writes notes
                ]),
            'canBook' => request()->user()->can('appointments.book') && $chart->status === PatientStatus::Active,
            'phones' => $chart->phones->sortByDesc('is_primary')->values()->map(fn (PatientPhone $phone) => [
                'number' => $phone->formatted,
                'type' => ucfirst($phone->phone_type),
                'is_primary' => $phone->is_primary,
                'texts' => match (true) {
                    ChangeTextConsent::stoppedByText($phone->number_hash) => 'Texted STOP',
                    $phone->can_receive_sms && ! $clinicTexts => 'Agreed to texts · clinic texting is off',   // they'd take texts; none go until Settings → Texting is on
                    $phone->can_receive_sms => 'Takes texts',
                    default => 'No texts',
                },
            ]),
            'glance' => $this->glance($chart),
            'upcoming' => $visits(true),
            'past' => $visits(false),
            'visitCounts' => [
                'upcoming' => $chart->sessions()->expectedAhead()->count(),
                'past' => $chart->sessions()->where('appointments.starts_at', '<', now())->count(),
            ],
            // what passed between them and the clinic, texts and emails, in order
            // their card on file in the clinic's Stripe and what was charged: only for who sees billing
            'payments' => fn () => request()->user()->can('billing.view') ? $this->payments($chart) : null,
            'texts' => $chart->messages()->whereIn('channel', [Channel::Sms, Channel::Email])->latest('id')->limit(self::TEXTS_SHOWN)->get()->reverse()->values()->map(fn (PatientMessage $text) => [
                'is_email' => $text->channel === Channel::Email,
                'from' => $text->direction === Direction::Inbound ? 'patient' : ($text->author_type === MessageAuthor::Staff ? 'staff' : 'clinic'),
                'body' => $text->body,
                'at' => $text->created_at->diffForHumans(),
                'failed' => $text->status === MessageStatus::Failed,
            ]),
            'tasks' => $chart->tasks()->open()->orderBy('due_at')->get()->map(fn (Task $task) => [
                'title' => $task->title,
                'type' => $task->task_type->label(),
                'priority' => $task->priority->label(),
                'due' => $task->due_at?->diffForHumans(),
            ]),
            'consents' => $chart->consents()->orderByDesc('decided_at')->orderByDesc('id')->get()->unique(fn (PatientConsent $consent) => $consent->consent_type->value)->values()->map(fn (PatientConsent $consent) => [
                'what' => $consent->consent_type->label(),
                'granted' => $consent->is_granted,
                'how' => $consent->source->label(),
                'when' => $consent->decided_at->format('M j, Y'),
            ]),
            'mergedFrom' => Patient::onlyTrashed()->where('merged_into_patient_id', $chart->id)->orderBy('merged_at')->get()->map(fn (Patient $merged) => [
                'mrn' => $merged->mrn,
                'when' => $merged->merged_at?->format('M j, Y'),
            ]),
        ]);
    }

    /** Filter form target: remember the filters, then show the list (Post/Redirect/Get). */
    public function filter(Request $request, RecordAuditEvent $recordAuditEvent): RedirectResponse
    {
        $filters = PatientFilter::remember($request);

        if ($filters->isActive()) {
            $recordAuditEvent->handle(AuditAction::Search, changes: ['filters' => $filters->values()]);
        }

        return to_route('patients.index');
    }

    /**
     * The chart's "at a glance": what the session lists don't say on their own (they show the last and next
     * one): how many held, missed and cancelled late, and whether the client is due a follow-up.
     *
     * @return array{completed: int, no_shows: int, late_cancels: int, follow_up: ?string}
     */
    private function glance(Patient $chart): array
    {
        // over every session they're in: came, missed (a no-show, or absent from one held with others)
        $row = $chart->sessions()->toBase()->selectRaw("
            count(*) filter (where attendance = 'attended') as completed,
            count(*) filter (where attendance = 'absent') as no_shows,
            count(*) filter (where is_late_cancellation) as late_cancels,
            max(starts_at) filter (where attendance = 'attended') as last_at
        ")->first();

        $last = $row->last_at ? CarbonImmutable::parse($row->last_at) : null;
        $days = ClinicSettings::current()->follow_up_after_days;
        $isDue = $days > 0 && Patient::whereKey($chart->id)->dueFollowUp($days)->exists();   // the same rule as the follow-up list

        return [
            'completed' => (int) $row->completed,
            'no_shows' => (int) $row->no_shows,
            'late_cancels' => (int) $row->late_cancels,
            'follow_up' => $isDue ? clinic_words("Nothing booked since the last :visit {$last->diffForHumans()}.") : null,
        ];
    }

    /**
     * The chart's Payments card: the card on file, what was charged lately, and the recent sessions a
     * charge can be for (the latest past one not yet paid, first).
     *
     * @return array<string, mixed>
     */
    private function payments(Patient $chart): array
    {
        $customer = $chart->chargeableCustomer();
        $paid = $chart->payments()->where('status', ClientPaymentStatus::Succeeded)->whereNotNull('appointment_id')->pluck('appointment_id');
        $sessions = $chart->sessions()->with('location')->where('appointments.starts_at', '>', now()->subDays(60))->where('appointments.starts_at', '<', now()->addDay())
            ->orderByDesc('appointments.starts_at')->limit(12)->get();

        return [
            'connected' => ClinicPaymentAccount::exists(),
            'card' => $customer?->card(),
            'card_expired' => $customer?->hasExpiredCard() ?? false,
            'can_charge' => $customer !== null && request()->user()->can('billing.charge'),
            'sessions' => $sessions->map(fn (Appointment $session) => [
                'ulid' => $session->ulid,
                'label' => $session->starts_at->setTimezone($session->location->timezone)->format('D, M j · g:i A').($paid->contains($session->id) ? ' · paid' : ''),
                'is_paid' => $paid->contains($session->id),
            ]),
            'history' => $chart->payments()->with('appointment.location', 'createdBy:id,name')->latest('id')->limit(self::PAYMENTS_SHOWN)->get()->map(fn (ClientPayment $payment) => [
                'ulid' => $payment->ulid,
                'amount_cents' => $payment->amount_cents,
                'status' => badge($payment->status),
                'when' => $payment->created_at->diffForHumans(),
                'session' => $payment->appointment?->starts_at->setTimezone($payment->appointment->location->timezone)->format('M j'),
                'card' => $payment->card_last4 ? '···· '.$payment->card_last4 : null,
                'by' => $payment->createdBy?->name,
                'reason' => $payment->failure_reason,
            ]),
        ];
    }
}
