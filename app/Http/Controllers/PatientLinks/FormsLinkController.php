<?php

namespace App\Http\Controllers\PatientLinks;

use App\Actions\Forms\SaveFormAnswers;
use App\Enums\PatientFormStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatientLinks\SaveFormAnswersRequest;
use App\Http\Requests\PatientLinks\UnlockFormsRequest;
use App\Models\Organization;
use App\Models\PatientAccessToken;
use App\Models\PatientForm;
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
    /** Wrong dates of birth before the link stops working. */
    public const MOST_TRIES = 5;

    public function show(Request $request): Response
    {
        $link = $this->link($request);
        $clinic = Organization::findOrFail($link->organization_id)->name;

        if (! $this->isUnlocked($request, $link)) {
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

    public function unlock(UnlockFormsRequest $request): RedirectResponse
    {
        $link = $this->link($request);

        if ($link->patient->date_of_birth->toDateString() === $request->validated('date_of_birth')) {
            $request->session()->put($this->unlockKey($link), true);
            $link->forceFill(['stepped_up_at' => now()])->save();

            return back();
        }

        $link->forceFill(['failed_step_ups' => $link->failed_step_ups + 1, 'revoked_at' => $link->failed_step_ups + 1 >= self::MOST_TRIES ? now() : null])->save();

        return back()->withErrors(['date_of_birth' => $link->revoked_at
            ? 'That doesn’t match. This link no longer works: ask the clinic for a new one.'
            : 'That doesn’t match what the clinic has. Try again.']);
    }

    public function edit(Request $request): Response
    {
        $link = $this->link($request);
        abort_unless($this->isUnlocked($request, $link), 403);
        $form = PatientForm::toFillIn($link, (string) $request->route('form'))->firstOrFail();

        return Inertia::render('forms/Fill', [
            'token' => $request->route('token'),
            'clinic' => Organization::findOrFail($link->organization_id)->name,
            'form' => [
                'ulid' => $form->ulid,
                'name' => $form->template->name,
                'fields' => $form->version->fields,
                'answers' => (object) ($form->answers ?? []),
                'needs_signature' => $form->version->needs_signature,
            ],
            'today' => now(Organization::findOrFail($link->organization_id)->timezone)->toDateString(),
        ]);
    }

    /** Saved for later: started. */
    public function save(SaveFormAnswersRequest $request, SaveFormAnswers $save): RedirectResponse
    {
        abort_unless($this->isUnlocked($request, $this->link($request)), 403);
        $save->handle($request->form(), $request->validated('answers', []), false, null, $request);

        return back()->with('success', 'Saved. You can finish it later from the same link.');
    }

    /** Sent: done, signed and sealed. */
    public function submit(SaveFormAnswersRequest $request, SaveFormAnswers $save): RedirectResponse
    {
        abort_unless($this->isUnlocked($request, $this->link($request)), 403);
        $form = $save->handle($request->form(), $request->validated('answers', []), true, $request->signed(), $request);

        return to_route('forms-link.show', $request->route('token'))->with('success', "Thank you! {$form->template->name} is done.");
    }

    private function isUnlocked(Request $request, PatientAccessToken $link): bool
    {
        return $request->session()->get($this->unlockKey($link), false) === true;
    }

    private function unlockKey(PatientAccessToken $link): string
    {
        return "forms-link.{$link->id}";
    }

    /** The link, counted as used. */
    private function link(Request $request): PatientAccessToken
    {
        $link = $request->attributes->get('patient_link');
        $link->forceFill(['use_count' => $link->use_count + 1, 'last_used_at' => now()])->save();

        return $link;
    }
}
