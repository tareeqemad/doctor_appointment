<?php

namespace App\Actions\Forms;

use App\Models\Appointment;
use App\Models\FormTemplate;
use App\Models\Patient;
use App\Models\PatientForm;
use Illuminate\Support\Facades\DB;

/**
 * A session is confirmed: each of its people the clinic hasn't seen yet gets the forms marked "for new
 * clients" they never had (a partner too, each their own), texted once the booking is saved. Not for a
 * type that says otherwise (`has_new_patient_forms` off: a free consultation, before they are a client).
 */
class SendFormsToNewClients
{
    public function __construct(private SendForms $sendForms) {}

    public function handle(Appointment $appointment): void
    {
        if (! $appointment->appointmentType->has_new_patient_forms) {
            return;
        }

        $templates = FormTemplate::offered()->where('is_for_new_patients', true)->whereHas('versions')->with('latestVersion')->get();
        if ($templates->isEmpty()) {
            return;
        }

        $appointment->loadMissing('attendees.patient');
        $newPeople = Patient::whereIn('id', $appointment->attendees->pluck('patient_id'))->notSeenYet()->get();

        foreach ($newPeople as $person) {
            $had = PatientForm::where('patient_id', $person->id)->where('status', '<>', 'withdrawn')->pluck('form_template_id');
            $missing = $templates->whereNotIn('id', $had);
            if ($missing->isNotEmpty()) {
                DB::afterCommit(fn () => $this->sendForms->handle($person, $missing->values(), $appointment));
            }
        }
    }
}
