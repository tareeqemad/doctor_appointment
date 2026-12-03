<?php

namespace App\Http\Controllers\Patients;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Forms\SendForms;
use App\Enums\AuditAction;
use App\Enums\PatientFormStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patients\SendPatientFormsRequest;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientForm;
use App\Support\Forms\FormFields;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A person's forms from their chart: send some (one text with their link), text the link again, take
 * one back; and read a completed one (clinical: only whoever reads notes, and audited).
 */
class PatientFormController extends Controller
{
    public function store(SendPatientFormsRequest $request, Patient $patient, SendForms $sendForms): RedirectResponse
    {
        $sent = $sendForms->handle($patient, $request->templates());

        return $this->sent($patient, $sent['forms']->count(), $sent['message'] !== null);
    }

    /** The link again, for whatever they still have to fill in. */
    public function resend(Patient $patient, SendForms $sendForms): RedirectResponse
    {
        abort_unless($patient->forms()->open()->exists(), 409, 'Nothing is waiting for them.');

        return $this->sent($patient, $patient->forms()->open()->count(), $sendForms->tell($patient) !== null);
    }

    public function destroy(Patient $patient, PatientForm $form): RedirectResponse
    {
        abort_unless($form->patient_id === $patient->id && $form->status->isOpen(), 404);
        $form->update(['status' => PatientFormStatus::Withdrawn]);

        return back()->with('success', "{$form->template->name} withdrawn: it's no longer on their link.");
    }

    public function show(Patient $patient, PatientForm $form, RecordAuditEvent $recordAuditEvent): Response
    {
        abort_unless($form->patient_id === $patient->id && $form->status === PatientFormStatus::Completed, 404);
        $form->load('template', 'version');
        $recordAuditEvent->handle(AuditAction::View, $form);

        return Inertia::render('patients/Form', [
            'patient' => ['ulid' => $patient->ulid, 'name' => $patient->full_name],
            'form' => [
                'name' => $form->template->name,
                'version' => $form->version->version,
                'fields' => FormFields::readable($form->version->fields, $form->answers ?? []),
                'signed' => $form->signed_name ? ['name' => $form->signed_name, 'signature' => $form->signature, 'as' => $form->signed_as?->label()] : null,
                'completed' => $form->completed_at->setTimezone(Organization::current()->timezone)->format('M j, Y g:i A T'),
                'from' => $form->completed_from_ip,
                'device' => $form->completed_user_agent,
                // the seal still matches: nothing in it changed since they sent it
                'is_intact' => hash_equals($form->content_hash, FormFields::seal($form)),
            ],
        ]);
    }

    private function sent(Patient $patient, int $forms, bool $reached): RedirectResponse
    {
        $what = $forms === 1 ? 'One form waits' : "{$forms} forms wait";

        return $reached
            ? back()->with('success', "{$what} for {$patient->first_name}: sent them the link.")
            : back()->with('warning', "{$what} for {$patient->first_name}, but no text or email reaches them: add a mobile number, or record that they agreed to emails.");
    }
}
