<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/** The Twilio number the clinic's texts go from (its PN… id). */
class ChooseTextingNumberRequest extends FormRequest
{
    /** Settings admins only (route middleware). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['number_sid' => ['required', 'string', 'regex:/^PN[0-9a-f]{32}$/']];
    }

    public function messages(): array
    {
        return ['number_sid.required' => 'Choose the number texts go from.'];
    }
}
