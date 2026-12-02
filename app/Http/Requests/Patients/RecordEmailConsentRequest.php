<?php

namespace App\Http\Requests\Patients;

use Illuminate\Foundation\Http\FormRequest;

/** A client agreed to the clinic's emails: at which address, and whether instead of texts. */
class RecordEmailConsentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email:rfc', 'max:254'],
            'agreed' => ['accepted'],   // they heard the disclosure and said yes
            'instead_of_texts' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['agreed.accepted' => 'Read them the note first, and record only a yes.'];
    }
}
