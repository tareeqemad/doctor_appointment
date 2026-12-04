<?php

namespace App\Http\Controllers\Patients;

use App\Actions\Diagnoses\DiagnosePatient;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patients\StorePatientDiagnosisRequest;
use App\Http\Requests\Patients\UpdatePatientDiagnosisRequest;
use App\Models\Patient;
use App\Models\PatientDiagnosis;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * A client's diagnoses on their chart, for their clinicians (notes.write; the database lets only the
 * specialty's clinicians read or write them): added, made primary, resolved. Never deleted: a resolved
 * diagnosis stays in the history, and a mistake is resolved the day it was made.
 */
class PatientDiagnosisController extends Controller
{
    public function store(StorePatientDiagnosisRequest $request, Patient $patient, DiagnosePatient $diagnose): RedirectResponse
    {
        $code = $request->diagnosisCode();
        if ($patient->diagnoses()->current()->where('diagnosis_code_id', $code->id)->exists()) {
            throw ValidationException::withMessages(['code' => "{$code->code} is already on their chart."]);
        }
        $diagnose->handle($patient, $request->user()->provider, $code, $request->diagnosedOn(), $request->boolean('is_primary'));

        return back()->with('success', "{$code->code} added.");
    }

    public function update(UpdatePatientDiagnosisRequest $request, Patient $patient, PatientDiagnosis $diagnosis, DiagnosePatient $diagnose): RedirectResponse
    {
        abort_unless($diagnosis->patient_id === $patient->id && $diagnosis->resolved_on === null, 404);
        $code = $diagnosis->diagnosisCode->code;

        if ($request->validated('change') === 'primary') {
            $diagnose->makePrimary($diagnosis);

            return back()->with('success', "{$code} is the primary diagnosis now.");
        }
        $diagnosis->update(['resolved_on' => $request->validated('resolved_on'), 'is_primary' => false]);

        return back()->with('success', "{$code} resolved.");
    }
}
