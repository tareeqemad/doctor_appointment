<?php

namespace App\Actions\Billing;

use App\Models\Appointment;
use App\Models\AppointmentDiagnosis;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The provider's choice of a session's diagnoses and their order, A to D: up to four of the client's that
 * were in effect on the session's day. Every superbill line of the session points at them in this order.
 * They replace what PointDiagnoses kept. A session on an issued superbill keeps them until it is voided.
 */
class OrderSessionDiagnoses
{
    /** @param  list<int>  $patientDiagnosisIds  the first is A */
    public function handle(Appointment $session, array $patientDiagnosisIds): void
    {
        DB::transaction(function () use ($session, $patientDiagnosisIds) {
            Appointment::query()->whereKey($session->id)->lockForUpdate()->first();
            if ($session->isOnIssuedSuperbill()) {
                throw ValidationException::withMessages(['diagnoses' => clinic_words('This :visit is on an issued superbill: void that superbill first.')]);
            }
            if (array_diff($patientDiagnosisIds, $session->diagnosisChoices()->modelKeys()) !== []) {
                throw ValidationException::withMessages(['diagnoses' => clinic_words('Choose the client\'s diagnoses in effect on the day of the :visit.')]);
            }

            // ranks are unique per session: the old order goes before the new one is written
            $session->diagnoses()->delete();
            foreach (array_values($patientDiagnosisIds) as $index => $id) {
                AppointmentDiagnosis::create([
                    'organization_id' => $session->organization_id,
                    'appointment_id' => $session->id,
                    'patient_diagnosis_id' => $id,
                    'rank' => $index + 1,
                ]);
            }
        });
    }
}
