<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Forms\SaveFormAnswers;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatientLinks\SaveFormAnswersRequest;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\PatientAccessGrant;
use App\Models\PatientForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A form to fill in and sign, from the portal: the same form, answers and signature as the forms link
 * (forms/Fill, SaveFormAnswers), on the client's own chart, without a date-of-birth step (they signed in).
 */
class FormController extends Controller
{
    public function edit(Request $request, string $form): Response
    {
        /** @var PatientAccessGrant $grant */
        $grant = $request->attributes->get('portal_grant');
        $toFill = PatientForm::toFillIn($grant->patient_id, $form)->firstOrFail();

        return Inertia::render('forms/Fill', [
            'clinic' => OrganizationSettings::current()->messageName(),
            'form' => [
                'ulid' => $toFill->ulid,
                'name' => $toFill->template->name,
                'fields' => $toFill->version->fields,
                'answers' => (object) ($toFill->answers ?? []),
                'needs_signature' => $toFill->version->needs_signature,
                'is_measure' => $toFill->template->isMeasure(),   // a standard questionnaire: where help is, while they answer
            ],
            'minor' => $grant->patient->isMinor() ? ['name' => $grant->patient->preferred_name ?: $grant->patient->first_name] : null,
            'today' => now(Organization::findOrFail($grant->organization_id)->timezone)->toDateString(),
            // where its buttons go: the portal's own addresses
            'urls' => [
                'back' => route('portal.home'),
                'save' => route('portal.forms.save', $toFill->ulid),
                'submit' => route('portal.forms.submit', $toFill->ulid),
            ],
        ]);
    }

    /** Saved for later: started. */
    public function save(SaveFormAnswersRequest $request, SaveFormAnswers $save): RedirectResponse
    {
        $save->handle($request->form(), $request->validated('answers', []), false, null, $request);

        return back()->with('success', 'Saved. You can finish it later.');
    }

    /** Sent: done, signed and sealed. */
    public function submit(SaveFormAnswersRequest $request, SaveFormAnswers $save): RedirectResponse
    {
        $form = $save->handle($request->form(), $request->validated('answers', []), true, $request->signed(), $request);

        return to_route('portal.home')->with('success', $form->template->doneMessage());
    }
}
