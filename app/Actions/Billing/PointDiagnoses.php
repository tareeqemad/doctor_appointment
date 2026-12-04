<?php

namespace App\Actions\Billing;

use App\Models\Appointment;
use App\Models\AppointmentDiagnosis;
use App\Models\PatientDiagnosis;

/**
 * Records which diagnoses a session addressed, A to D: those in effect on the session's day for the people
 * it saw, primary first, then the oldest. Done once (when the note is signed, or when a superbill first needs
 * them), so a later change to the chart never rewrites what a session was billed for.
 */
class PointDiagnoses
{
    public const MAX = 4;

    public function handle(Appointment $appointment): void
    {
        if ($appointment->diagnoses()->exists()) {
            return;
        }

        $appointment->billedDiagnoses()->take(self::MAX)->values()
            ->each(fn (PatientDiagnosis $diagnosis, int $index) => AppointmentDiagnosis::create([
                'organization_id' => $appointment->organization_id,
                'appointment_id' => $appointment->id,
                'patient_diagnosis_id' => $diagnosis->id,
                'rank' => $index + 1,
            ]));
    }
}
