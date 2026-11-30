<?php

namespace App\Http\Controllers;

use App\Enums\PatientStatus;
use App\Filters\PatientFilter;
use App\Http\Responses\IndexRowsResponse;
use App\Models\Patient;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PatientController extends Controller
{
    public function index(Request $request): View|IndexRowsResponse
    {
        $filters = PatientFilter::current();

        $query = Patient::query()
            ->with('primaryPhone')
            ->filter($filters)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id'); // stable order between scroll loads

        $patients = (clone $query)->simplePaginate(config('ui.index.per_page'));

        // Infinite scroll asks for the next batch of rows only.
        if ($request->expectsJson()) {
            return new IndexRowsResponse($patients, 'patients.partials.rows');
        }

        return view('patients.index', [
            'patients' => $patients,
            'total' => $query->count(),
            'filters' => $filters,
            'figures' => [
                ['label' => 'Total patients', 'value' => Patient::count()],
                ['label' => 'Active', 'value' => Patient::where('status', PatientStatus::Active)->count(), 'tone' => 'success'],
                ['label' => 'New this month', 'value' => Patient::where('created_at', '>=', now()->startOfMonth())->count(), 'tone' => 'primary'],
            ],
        ]);
    }

    /** Filter form target: remember the filters, then show the list (Post/Redirect/Get). */
    public function filter(Request $request): RedirectResponse
    {
        PatientFilter::remember($request);

        return to_route('patients.index');
    }
}
