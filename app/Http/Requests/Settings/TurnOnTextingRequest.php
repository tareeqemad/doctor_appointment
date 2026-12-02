<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/** Texting goes on: the code from the test text (it reached a phone), and the clinic's word on its BAA. */
class TurnOnTextingRequest extends FormRequest
{
    /** Settings admins only (route middleware). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'digits:6'],
            'has_baa' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Type the code from the test text.',
            'code.digits' => 'The code has 6 digits.',
            'has_baa.accepted' => "Texts carry clients' appointments: confirm your BAA with Twilio first.",
        ];
    }
}
