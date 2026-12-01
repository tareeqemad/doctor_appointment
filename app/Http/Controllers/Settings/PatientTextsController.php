<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\SaveSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdatePatientTextsRequest;
use App\Models\ClinicSettings;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;

/** Settings → Patient texts: when reminders go out (and, later, what each text says). */
class PatientTextsController extends Controller
{
    use RendersSettingsPage;

    public function show(): Response
    {
        return $this->settingsPage('settings/Texts', ClinicSettings::current(), UpdatePatientTextsRequest::FIELDS, ['reminder_hours' => 'Reminder before each visit (hours)', 'texts_from' => 'Texts on its own from', 'texts_until' => 'Texts on its own until'], [
            'clinic' => Organization::current()->name,
        ]);
    }

    public function update(UpdatePatientTextsRequest $request, SaveSettings $save): RedirectResponse
    {
        $save->handle(ClinicSettings::current(), $request->values(), $request->input('version'));

        return back()->with('success', 'Saved. Visits booked from now on get reminders this way.');
    }
}
