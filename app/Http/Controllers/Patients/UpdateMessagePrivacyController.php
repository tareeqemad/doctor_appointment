<?php

namespace App\Http\Controllers\Patients;

use App\Http\Controllers\Controller;
use App\Http\Requests\Patients\UpdateMessagePrivacyRequest;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;

/** A client asked for their messages to say more, or less (HIPAA: a request for confidential communications). */
class UpdateMessagePrivacyController extends Controller
{
    public function __invoke(UpdateMessagePrivacyRequest $request, Patient $patient): RedirectResponse
    {
        $patient->update($request->validated());   // audited with the chart (RecordsAuditTrail)

        return back()->with('success', "Saved: their messages are {$patient->messagePrivacy()->label()} from now on.");
    }
}
