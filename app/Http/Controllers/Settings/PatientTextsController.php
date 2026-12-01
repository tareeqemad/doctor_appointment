<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Messages\ReceiveText;
use App\Actions\Settings\SaveSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdatePatientTextsRequest;
use App\Models\ClinicSettings;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;

/** Settings → Patient texts: when reminders go out, when the clinic texts on its own, and how it answers a patient's text. */
class PatientTextsController extends Controller
{
    use RendersSettingsPage;

    public function show(): Response
    {
        return $this->settingsPage('settings/Texts', ClinicSettings::current(), UpdatePatientTextsRequest::FIELDS, ['reminder_hours' => 'Reminder before each visit (hours)', 'texts_from' => 'Texts on its own from', 'texts_until' => 'Texts on its own until', 'text_reply' => 'Reply to a patient\'s text'], [
            'clinic' => Organization::current()->name,
            'suggestedReply' => ClinicSettings::DEFAULT_TEXT_REPLY,
            'keywords' => ['stop' => ReceiveText::STOP_WORDS[0], 'start' => ReceiveText::START_WORDS[0], 'help' => ReceiveText::HELP_WORDS[0]],
        ]);
    }

    public function update(UpdatePatientTextsRequest $request, SaveSettings $save): RedirectResponse
    {
        $save->handle(ClinicSettings::current(), $request->values(), $request->input('version'));

        return back()->with('success', 'Saved. Visits booked from now on get reminders this way.');
    }
}
