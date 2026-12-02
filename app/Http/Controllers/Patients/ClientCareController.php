<?php

namespace App\Http\Controllers\Patients;

use App\Actions\Clients\EndCare;
use App\Actions\Clients\ResumeCare;
use App\Enums\PatientStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patients\EndCareRequest;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;

/** A client's care ends (with why) or resumes: from their chart or Patients → Journey. */
class ClientCareController extends Controller
{
    public function destroy(EndCareRequest $request, Patient $patient, EndCare $endCare): RedirectResponse
    {
        abort_unless($patient->status === PatientStatus::Active, 409, clinic_words('Only an active :person\'s care can end.'));
        $endCare->handle($patient, $request->validated('reason'), $request->task($patient), $request->boolean('cancel_visits'));

        return back()->with('success', "{$patient->full_name}'s care ended. Their chart stays, and you can resume care anytime.");
    }

    public function store(Patient $patient, ResumeCare $resumeCare): RedirectResponse
    {
        abort_unless($patient->status === PatientStatus::Inactive, 409, 'Their care is ongoing.');
        $resumeCare->handle($patient);

        return back()->with('success', "{$patient->full_name} is back in care.");
    }
}
