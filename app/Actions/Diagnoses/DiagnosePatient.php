<?php

namespace App\Actions\Diagnoses;

use App\Models\DiagnosisCode;
use App\Models\Patient;
use App\Models\PatientDiagnosis;
use App\Models\Provider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A provider diagnoses a client: the code goes on their chart from a date. Their first current diagnosis
 * is the primary one, as is any the provider marks primary (the one before it stops being primary).
 * The database refuses the same code twice while current, and a reader outside the specialty.
 */
class DiagnosePatient
{
    public function handle(Patient $patient, Provider $provider, DiagnosisCode $code, Carbon $diagnosedOn, bool $isPrimary): PatientDiagnosis
    {
        return DB::transaction(function () use ($patient, $provider, $code, $diagnosedOn, $isPrimary) {
            $isPrimary = $isPrimary || ! $patient->diagnoses()->current()->where('is_primary', true)->lockForUpdate()->exists();
            if ($isPrimary) {
                $patient->diagnoses()->current()->where('is_primary', true)->update(['is_primary' => false]);
            }

            return $patient->diagnoses()->create([
                'diagnosis_code_id' => $code->id,
                'provider_id' => $provider->id,
                'diagnosed_on' => $diagnosedOn->toDateString(),
                'is_primary' => $isPrimary,
            ]);
        });
    }

    /** It becomes the one named first; the primary before it stays on the chart as a secondary diagnosis. */
    public function makePrimary(PatientDiagnosis $diagnosis): void
    {
        DB::transaction(function () use ($diagnosis) {
            PatientDiagnosis::query()->current()->where('patient_id', $diagnosis->patient_id)->where('is_primary', true)->update(['is_primary' => false]);
            $diagnosis->update(['is_primary' => true]);
        });
    }
}
