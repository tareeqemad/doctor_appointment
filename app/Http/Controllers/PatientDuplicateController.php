<?php

namespace App\Http\Controllers;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Patients\MergePatients;
use App\Enums\AuditAction;
use App\Models\Patient;
use App\Models\PatientDuplicateDismissal;
use App\Support\Patients\PossibleDuplicates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Patients → Possible duplicates: pairs of charts that may be one person, side by side, for a
 * person to merge (MergePatients) or set aside as different people. Never merged on its own.
 * Showing the pairs reads patient data: audited.
 */
class PatientDuplicateController extends Controller
{
    public function index(RecordAuditEvent $recordAuditEvent): Response
    {
        $pairs = PossibleDuplicates::find();
        $recordAuditEvent->handle(AuditAction::Search, changes: ['possible_duplicates' => $pairs->count()]);

        return Inertia::render('patients/Duplicates', [
            'pairs' => $pairs->map(fn (array $pair) => [
                'because' => $pair['because'],
                'charts' => collect([$pair[0], $pair[1]])->map(fn (Patient $chart) => [
                    'ulid' => $chart->ulid,
                    'name' => $chart->full_name,
                    'mrn' => $chart->mrn,
                    'date_of_birth' => $chart->date_of_birth->format('m/d/Y'),
                    'phones' => $chart->phones->map(fn ($phone) => 'ending in '.substr($phone->number, -4))->all(),
                    'visits' => $chart->appointments_count,
                    'since' => $chart->created_at->format('M j, Y'),
                ])->all(),
            ]),
        ]);
    }

    /** The duplicate goes into the chart kept: its visits, tasks, phones... move; its history stays, linked. */
    public function merge(Request $request, MergePatients $merge): RedirectResponse
    {
        [$keep, $duplicate] = $this->pair($request, 'keep', 'duplicate');
        $merge->handle($keep, $duplicate);

        return back()->with('success', "{$duplicate->full_name} ({$duplicate->mrn}) merged into {$keep->mrn}.");
    }

    /** Not the same person: not suggested again. */
    public function dismiss(Request $request): RedirectResponse
    {
        [$first, $second] = collect($this->pair($request, 'keep', 'duplicate'))->sortBy('id')->values()->all();
        PatientDuplicateDismissal::firstOrCreate(['patient_id' => $first->id, 'other_patient_id' => $second->id]);

        return back()->with('success', 'Set aside: not suggested again.');
    }

    /** @return array{0: Patient, 1: Patient} */
    private function pair(Request $request, string $first, string $second): array
    {
        $chart = fn () => ['required', 'string', Rule::exists('patients', 'ulid')->where('organization_id', tenant_id())->whereNull('deleted_at')];
        $input = $request->validate([$first => $chart(), $second => [...$chart(), 'different:'.$first]]);

        return [Patient::firstWhere('ulid', $input[$first]), Patient::firstWhere('ulid', $input[$second])];
    }
}
