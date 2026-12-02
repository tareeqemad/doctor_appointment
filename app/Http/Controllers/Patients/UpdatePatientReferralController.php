<?php

namespace App\Http\Controllers\Patients;

use App\Http\Controllers\Controller;
use App\Http\Requests\Patients\UpdatePatientReferralRequest;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;

/** The chart's "How they found you": where the client came from, for Clients → Journey. */
class UpdatePatientReferralController extends Controller
{
    public function __invoke(UpdatePatientReferralRequest $request, Patient $patient): RedirectResponse
    {
        $patient->update($request->validated());   // audited with the chart (RecordsAuditTrail)

        return back()->with('success', 'Saved how they found you.');
    }
}
