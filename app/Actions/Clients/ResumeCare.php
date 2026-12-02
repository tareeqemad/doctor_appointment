<?php

namespace App\Actions\Clients;

use App\Enums\PatientStatus;
use App\Models\Patient;

/** A client whose care ended comes back: the chart is active again and the ended reason is cleared. */
class ResumeCare
{
    public function handle(Patient $client): Patient
    {
        $client->update(['status' => PatientStatus::Active, 'ended_care_on' => null, 'ended_care_reason' => null]);   // audited with the chart

        return $client;
    }
}
