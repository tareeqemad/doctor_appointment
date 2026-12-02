<?php

namespace App\Http\Controllers\Patients;

use App\Actions\Messages\ChangeEmailConsent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patients\RecordEmailConsentRequest;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;

/** A client's choice about the clinic's emails, recorded by staff on their chart. */
class EmailConsentController extends Controller
{
    public function store(RecordEmailConsentRequest $request, Patient $patient, ChangeEmailConsent $consent): RedirectResponse
    {
        $consent->agree($patient, $request->validated('email'), $request->boolean('instead_of_texts'));

        return back()->with('success', clinic_words('Recorded: the clinic\'s messages to this :person can go by email.'));
    }

    public function destroy(Patient $patient, ChangeEmailConsent $consent): RedirectResponse
    {
        $consent->stop($patient);

        return back()->with('success', 'Recorded: no more emails.');
    }
}
