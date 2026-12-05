<?php

namespace App\Http\Controllers\PatientLinks;

use App\Actions\Forms\SaveFormAnswers;
use App\Enums\PatientFormStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatientLinks\SaveFormAnswersRequest;
use App\Http\Requests\PatientLinks\UnlockLinkRequest;
use App\Models\Organization;
use App\Models\PatientAccessToken;
use App\Models\PatientForm;
use App\Support\PatientLinks\LinkStepUp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The link in a forms text (/f/{token}): the person's forms to fill in and sign. The forms hold health
 * information, so the link opens only in a browser where its person gave their date of birth; a link
 * that guesses wrong too often stops working (the clinic sends a new one).
 */
class FormsLinkController extends Controller
{
    public function show(Request $request): Response
    {
        $link = $this->link($request);
        $clinic = Organization::findOrFail($link->organization_id)->name;

        if (! LinkStepUp::isDone($request, $link)) {
            return Inertia::render('forms/Unlock', ['token' => $request->route('token'), 'clinic' => $clinic]);
        }

        return Inertia::render('forms/Show', [
            'token' => $request->route('token'),
            'clinic' => $clinic,
            'first_name' => $link->patient->preferred_name ?: $link->patient->first_name,
            // what's still to fill in first, then what they've done (most recent first)
            'forms' => $link->patient->forms()->with('template')
                ->whereIn('status', [...PatientFormStatus::open(), PatientFormStatus::Completed])
                ->orderByRaw("status = 'completed'")->orderByDesc('id')
                ->limit(30)->get()
                ->map(fn (PatientForm $form) => [
                    'ulid' => $form->ulid,
                    'name' => $form->template->name,
                    'status' => badge($form->status),
                    'is_open' => $form->status->isOpen(),
                ]),
        ]);
    }

    public function unlock(UnlockLinkRequest $request): RedirectResponse
    {
        $wrong = LinkStepUp::attempt($request, $this->link($request), $request->validated('date_of_birth'));

        return $wrong === null ? back() : back()->withErrors(['date_of_birth' => $wrong]);
    }

    public function edit(Request $request): Response
    {
        $link = $this->link($request);
        abort_unless(LinkStepUp::isDone($request, $link), 403);
        $form = PatientForm::toFillIn($link->patient_id, (string) $request->route('form'))->firstOrFail();

        return Inertia::render('forms/Fill', [
            'token' => $request->route('token'),
            'clinic' => Organization::findOrFail($link->organization_id)->name,
            'form' => [
                'ulid' => $form->ulid,
                'name' => $form->template->name,
                'fields' => $form->version->fields,
                'answers' => (object) ($form->answers ?? []),
                'needs_signature' => $form->version->needs_signature,
                'is_measure' => $form->template->isMeasure(),   // a standard questionnaire: where help is, while they answer
            ],
            // under 18: who signs, they or their guardian for them, by the name they go by
            'minor' => $link->patient->isMinor() ? ['name' => $link->patient->preferred_name ?: $link->patient->first_name] : null,
            'today' => now(Organization::findOrFail($link->organization_id)->timezone)->toDateString(),
        ]);
    }

    /** Saved for later: started. */
    public function save(SaveFormAnswersRequest $request, SaveFormAnswers $save): RedirectResponse
    {
        abort_unless(LinkStepUp::isDone($request, $this->link($request)), 403);
        $save->handle($request->form(), $request->validated('answers', []), false, null, $request);

        return back()->with('success', 'Saved. You can finish it later from the same link.');
    }

    /** Sent: done, signed and sealed. */
    public function submit(SaveFormAnswersRequest $request, SaveFormAnswers $save): RedirectResponse
    {
        abort_unless(LinkStepUp::isDone($request, $this->link($request)), 403);
        $form = $save->handle($request->form(), $request->validated('answers', []), true, $request->signed(), $request);

        return to_route('forms-link.show', $request->route('token'))->with('success', $form->template->doneMessage());
    }

    /** The link, counted as used. */
    private function link(Request $request): PatientAccessToken
    {
        $link = $request->attributes->get('patient_link');
        $link->forceFill(['use_count' => $link->use_count + 1, 'last_used_at' => now()])->save();

        return $link;
    }
}
