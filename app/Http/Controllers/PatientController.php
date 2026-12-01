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
use App\Models\Patient;
use App\Models\PatientConsent;
use App\Models\PatientMessage;
use App\Models\PatientPhone;
use App\Models\Task;
use App\Support\Patients\PossibleDuplicates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PatientController extends Controller
{
    /** Visits listed each way (upcoming, past); the counts say how many in all. */
    private const VISITS_SHOWN = 10;

    /** Visits still ahead of them: a cancelled or expired one is history. */
    private const AHEAD = [AppointmentStatus::Requested, AppointmentStatus::Pending, AppointmentStatus::Confirmed, AppointmentStatus::CheckedIn];

    /** The latest texts shown on the chart. */
    private const TEXTS_SHOWN = 30;

    public function index(): Response
    {
        $filters = PatientFilter::current();

        $query = Patient::query()
            ->with('primaryPhone')
            ->filter($filters)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id'); // stable order between scroll loads

        return Inertia::render('patients/Index', [
            // Infinite scroll asks for ?page=N and only this prop is reloaded and appended.
            'patients' => Inertia::scroll(fn () => PatientResource::collection(
                (clone $query)->simplePaginate(config('ui.index.per_page'))
            ))->matchOn('data.ulid'),
            'total' => fn () => $query->count(),
            'filters' => $filters->values(),
            'statuses' => enum_options(PatientStatus::class),
            // charts that may be one person, for someone who can merge them
            'possibleDuplicates' => fn () => request()->user()->can('patients.edit') ? PossibleDuplicates::count() : 0,
            'figures' => fn () => [
                ['label' => 'Total patients', 'value' => Patient::count()],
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
            ->where('starts_at', $ahead ? '>=' : '<', now())
            ->when($ahead, fn ($q) => $q->whereIn('status', self::AHEAD))
            ->orderBy('starts_at', $ahead ? 'asc' : 'desc')
            ->limit(self::VISITS_SHOWN)
            ->get()
            ->map(fn (Appointment $visit) => [
                'ulid' => $visit->ulid,
                'when' => $visit->starts_at->setTimezone($visit->location->timezone)->format('D, M j, Y g:i A'),
                'what' => $visit->appointmentType->name,
                'with' => "{$visit->provider->first_name} {$visit->provider->last_name}",
                'where' => $visit->visit_mode === VisitMode::Telehealth ? 'Video' : $visit->location->name,
                'status' => badge($visit->status),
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
                'provider' => $chart->primaryProvider ? "{$chart->primaryProvider->first_name} {$chart->primaryProvider->last_name}" : null,
                'since' => $chart->created_at->format('M j, Y'),
                'emails' => $chart->emails->pluck('email'),
            ],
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
            'upcoming' => $visits(true),
            'past' => $visits(false),
            'visitCounts' => ['upcoming' => $chart->appointments()->where('starts_at', '>=', now())->whereIn('status', self::AHEAD)->count(), 'past' => $chart->appointments()->where('starts_at', '<', now())->count()],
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

    /** Filter form target: remember the filters, then show the list (Post/Redirect/Get). */
    public function filter(Request $request, RecordAuditEvent $recordAuditEvent): RedirectResponse
    {
        $filters = PatientFilter::remember($request);

        if ($filters->isActive()) {
            $recordAuditEvent->handle(AuditAction::Search, changes: ['filters' => $filters->values()]);
        }

        return to_route('patients.index');
    }
}
