<?php

namespace App\Http\Controllers\Appointments;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Enums\PatientStatus;
use App\Filters\PatientFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointments\LookUpPatientsRequest;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;

/** Finds a patient to book (a few matches, as JSON; the search terms are POSTed, never in a URL). */
class LookUpPatientsController extends Controller
{
    private const MAX_MATCHES = 8;

    public function __invoke(LookUpPatientsRequest $request, RecordAuditEvent $recordAuditEvent): JsonResponse
    {
        $recordAuditEvent->handle(AuditAction::Search, changes: ['filters' => ['search']]);

        $patients = Patient::query()
            ->filter(new PatientFilter(['search' => $request->input('search')]))
            ->where('status', '<>', PatientStatus::Deceased)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(self::MAX_MATCHES)
            ->with('primaryProvider', 'latestVisit.appointmentType', 'patientGroups.members', 'patientGroups.latestSession.appointmentType')
            ->get();

        return response()->json($patients->map(fn (Patient $patient) => $patient->forBooking()));
    }
}
