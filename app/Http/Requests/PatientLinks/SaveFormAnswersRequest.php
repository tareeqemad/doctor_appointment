<?php

namespace App\Http\Requests\PatientLinks;

use App\Enums\Signer;
use App\Models\PatientForm;
use App\Support\Forms\FormFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Answers on one of the person's own open forms, from their forms link: each answer what its question
 * takes; sent (not just saved), every required one, and their name and signature when it asks for them.
 */
class SaveFormAnswersRequest extends FormRequest
{
    /** The link (patient-link middleware) and its unlock (FormsLinkController) are checked before. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $form = $this->form();

        return [
            'answers' => ['array'],
            ...FormFields::answerRules($form->version->fields, $this->isFinal()),
            ...($this->isFinal() && $form->version->needs_signature ? [
                'signed_name' => ['required', 'string', 'max:200'],
                'signature' => ['required', 'string', 'max:60000', 'regex:/^[MLml0-9 .,\-]+$/'],   // the path of what they drew
                'agree' => ['accepted'],
                // a client under 18: whether they sign, or their guardian signs for them
                'signed_as' => [$form->patient->isMinor() ? 'required' : 'prohibited', Rule::enum(Signer::class)],
            ] : []),
        ];
    }

    public function messages(): array
    {
        return [
            'answers.*.required' => 'Please answer this one.',
            'signed_name.required' => 'Type your full name to sign.',
            'signature.required' => 'Sign in the box with your finger or mouse.',
            'agree.accepted' => 'Tick the box to sign electronically.',
            'signed_as.required' => 'Say who is signing.',
        ];
    }

    /** Sent to the clinic (done), not only saved for later. */
    public function isFinal(): bool
    {
        return $this->routeIs('forms-link.submit');
    }

    /** One of the link's person's own forms still to fill in. */
    public function form(): PatientForm
    {
        return once(fn () => PatientForm::toFillIn($this->attributes->get('patient_link'), (string) $this->route('form'))->firstOrFail());
    }

    /** @return array{name: string, signature: string, as: ?Signer}|null */
    public function signed(): ?array
    {
        return $this->filled('signed_name') && $this->form()->version->needs_signature
            ? ['name' => trim($this->input('signed_name')), 'signature' => $this->input('signature'), 'as' => Signer::tryFrom((string) $this->input('signed_as'))]
            : null;
    }
}
