<?php

namespace App\Http\Controllers;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Enums\PatientStatus;
use App\Filters\PatientFilter;
use App\Http\Resources\PatientResource;
use App\Models\Organization;
use App\Models\Patient;
use App\Support\Patients\ClientForm;
use App\Support\Patients\PatientChart;
use App\Support\Patients\PossibleDuplicates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PatientController extends Controller
{
    public function index(): Response
    {
        $filters = PatientFilter::current();

        $query = Patient::query()
            ->with('primaryPhone')
            ->withSessionDates()
            ->withExists(['patientGroups as is_seen_together' => fn ($q) => $q->stillSeen()])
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
            'canAdd' => request()->user()->can('patients.edit'),
            // the new client form, when it opens
            'clientForm' => Inertia::optional(fn () => request()->user()->can('patients.edit') ? ['values' => null, ...ClientForm::options()] : null),
            'figures' => fn () => [
                ['label' => clinic_words('Total :people'), 'value' => Patient::count()],
                ['label' => 'Active', 'value' => Patient::where('status', PatientStatus::Active)->count(), 'tone' => 'success'],
                ['label' => 'New this month', 'value' => Patient::where('created_at', '>=', now()->startOfMonth())->count(), 'tone' => 'primary'],
            ],
        ]);
    }

    /**
     * One chart (PatientChart says what it shows). Seeing a chart is audited. A merged chart's address
     * leads to the chart it joined.
     */
    public function show(Request $request, string $patient, RecordAuditEvent $recordAuditEvent): Response|RedirectResponse
    {
        $chart = Patient::withTrashed()->where('ulid', $patient)->firstOrFail();
        if ($chart->trashed()) {
            abort_if($chart->mergedInto === null, 404);

            return to_route('patients.show', $chart->mergedInto->ulid)->with('warning', "{$chart->mrn} was merged into this chart.");
        }
        $recordAuditEvent->handle(AuditAction::View, $chart);

        return Inertia::render('patients/Show', (new PatientChart($chart, $request->user(), allSessions: $request->query('visits') === 'all'))->props());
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
