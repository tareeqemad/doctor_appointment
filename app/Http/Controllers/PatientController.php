<?php

namespace App\Http\Controllers;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Messages\ChangeTextConsent;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Enums\Channel;
use App\Enums\Direction;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Enums\PatientStatus;
use App\Enums\VisitMode;
use App\Filters\PatientFilter;
use App\Http\Resources\PatientResource;
use App\Models\Appointment;
use App\Models\ClientGroup;
use App\Models\ClinicSettings;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientConsent;
use App\Models\PatientMessage;
use App\Models\PatientPhone;
use App\Models\ProgressNote;
use App\Models\Task;
use App\Support\Patients\PossibleDuplicates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class PatientController extends Controller
{
    /** Visits listed each way (upcoming, past); the counts say how many in all. */
    private const VISITS_SHOWN = 10;

    /** "Show all" on the chart: every visit, up to this many each way (years of weekly sessions). */
    private const VISITS_ALL = 500;

    /** The latest texts shown on the chart. */
    private const TEXTS_SHOWN = 30;

    public function index(): Response
    {
        $filters = PatientFilter::current();

        $query = Patient::query()
            ->with('primaryPhone')
            ->withSessionDates()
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

        $visits = fn (bool $ahead) => $chart->appointments()
            ->with('appointmentType', 'provider', 'location')
            ->when($ahead, fn ($q) => $q->ahead(), fn ($q) => $q->where('starts_at', '<', now()))
            ->orderBy('starts_at', $ahead ? 'asc' : 'desc')
            ->limit(request()->query('visits') === 'all' ? self::VISITS_ALL : self::VISITS_SHOWN)
            ->get()
            ->map(fn (Appointment $visit) => [
                'ulid' => $visit->ulid,
                'when' => $visit->localStart()->format('D, M j, Y g:i A'),
                'what' => $visit->appointmentType->name,
                'with' => $visit->provider->display_name,
                'where' => $visit->visit_mode === VisitMode::Telehealth ? 'Video' : $visit->location->name,
                'status' => badge($visit->status),
                'is_late' => $visit->is_late_cancellation,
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
                'emails' => $chart->emails->pluck('email'),
                'referral_source' => $chart->referral_source,
                'referral' => $chart->referral_source ? collect(constants('referral_sources'))->firstWhere('value', $chart->referral_source)['label'] ?? $chart->referral_source : null,
                'referral_note' => $chart->referral_note,
            ],
            'referralSources' => fn () => constants('referral_sources'),
            'endedCareReasons' => fn () => constants('ended_care_reasons'),
            'endedCare' => $chart->ended_care_on ? [
                'on' => $chart->ended_care_on->format('M j, Y'),
                'why' => collect(constants('ended_care_reasons'))->firstWhere('value', $chart->ended_care_reason)['label'] ?? $chart->ended_care_reason,
            ] : null,
            'canEdit' => request()->user()->can('patients.edit'),
            // their notes, for whoever writes notes (the front desk never sees them): the latest first
            // their individual sessions' notes; those of sessions with a partner or family are under "Seen together"
            'notes' => request()->user()->can('notes.write') ? $this->notesOf($chart->notes()->whereNull('appointments.client_group_id')) : null,
            'groups' => fn () => $chart->clientGroups()->with('members')->get()->map(fn (ClientGroup $group) => [
                'ulid' => $group->ulid,
                'kind' => $group->kind->label(),
                'name' => $group->name,
                'ended' => $group->ended_on?->format('M j, Y'),
                'members' => $group->members->map(fn (Patient $person) => [
                    'ulid' => $person->ulid,
                    'name' => $person->full_name,
                    'is_main' => $person->id === $group->primary_patient_id,
                    'is_this' => $person->id === $chart->id,
                ]),
                'last' => $group->appointments()->whereIn('status', Appointment::HELD)->where('starts_at', '<', now())->first()?->localStart()->format('M j, Y'),
                'next' => $group->appointments()->ahead()->reorder('starts_at')->first()?->localStart()->format('D, M j · g:i A'),
                'notes' => request()->user()->can('notes.write')
                    ? $this->notesOf(ProgressNote::query()->where('appointments.client_group_id', $group->id))
                    : null,
            ]),
            'canBook' => request()->user()->can('appointments.book') && $chart->status === PatientStatus::Active,
            'phones' => $chart->phones->sortByDesc('is_primary')->values()->map(fn (PatientPhone $phone) => [
                'number' => $phone->formatted,
                'type' => ucfirst($phone->phone_type),
                'is_primary' => $phone->is_primary,
                'texts' => match (true) {
                    ChangeTextConsent::stoppedByText($phone->number_hash) => 'Texted STOP',
                    $phone->can_receive_sms => 'Takes texts',
                    default => 'No texts',
                },
            ]),
            'glance' => $this->glance($chart),
            'upcoming' => $visits(true),
            'past' => $visits(false),
            'visitCounts' => ['upcoming' => $chart->appointments()->ahead()->count(), 'past' => $chart->appointments()->where('starts_at', '<', now())->count()],
            'texts' => $chart->messages()->where('channel', Channel::Sms)->latest('id')->limit(self::TEXTS_SHOWN)->get()->reverse()->values()->map(fn (PatientMessage $text) => [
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

    /**
     * Notes as the chart lists them, latest session first.
     *
     * @param  Builder<ProgressNote>|HasMany<ProgressNote, Patient>  $notes
     * @return Collection<int, array{visit: string, when: string, format: string, signed: bool}>
     */
    private function notesOf(Builder|HasMany $notes): Collection
    {
        $timezone = Organization::current()->timezone;

        return $notes->join('appointments', 'appointments.id', '=', 'progress_notes.appointment_id')
            ->orderByDesc('appointments.starts_at')
            ->limit(self::VISITS_SHOWN)
            ->get(['progress_notes.format', 'progress_notes.signed_at', 'appointments.ulid as visit_ulid', 'appointments.starts_at as visit_at'])
            ->map(fn (ProgressNote $note) => [
                'visit' => $note->visit_ulid,
                'when' => CarbonImmutable::parse($note->visit_at)->setTimezone($timezone)->format('D, M j, Y'),
                'format' => $note->format->label(),
                'signed' => $note->signed_at !== null,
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
     * The chart's "at a glance": sessions held, missed and cancelled late (as stamped when it happened),
     * the last and next session, and whether the client is due a follow-up. One query over their visits.
     *
     * @return array{completed: int, no_shows: int, late_cancels: int, cancels: int, last: ?string, next: ?string, follow_up: ?string}
     */
    private function glance(Patient $chart): array
    {
        $ahead = collect(AppointmentStatus::blocking())->map(fn (AppointmentStatus $s) => "'{$s->value}'")->implode(',');
        $row = $chart->appointments()->reorder()->toBase()->selectRaw("
            count(*) filter (where status = 'completed') as completed,
            count(*) filter (where status = 'no_show') as no_shows,
            count(*) filter (where is_late_cancellation) as late_cancels,
            count(*) filter (where status = 'cancelled' and cancelled_by_party = 'patient' and not is_late_cancellation) as cancels,
            max(starts_at) filter (where status = 'completed') as last_at,
            min(starts_at) filter (where status in ({$ahead}) and starts_at >= now()) as next_at
        ")->first();

        $last = $row->last_at ? CarbonImmutable::parse($row->last_at) : null;
        $timezone = Organization::current()->timezone;   // the date as the clinic sees it
        $days = ClinicSettings::current()->follow_up_after_days;
        $isDue = $days > 0 && Patient::whereKey($chart->id)->dueFollowUp($days)->exists();   // the same rule as the follow-up list

        return [
            'completed' => (int) $row->completed,
            'no_shows' => (int) $row->no_shows,
            'late_cancels' => (int) $row->late_cancels,
            'cancels' => (int) $row->cancels,
            'last' => $last?->diffForHumans(),
            'next' => $row->next_at ? CarbonImmutable::parse($row->next_at)->setTimezone($timezone)->format('D, M j') : null,
            'follow_up' => $isDue ? "Nothing booked since the last session {$last->diffForHumans()}." : null,
        ];
    }
}
