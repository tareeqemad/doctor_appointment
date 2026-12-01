<?php

namespace App\Http\Controllers;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Enums\PatientStatus;
use App\Filters\PatientFilter;
use App\Http\Resources\PatientResource;
use App\Models\Patient;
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
