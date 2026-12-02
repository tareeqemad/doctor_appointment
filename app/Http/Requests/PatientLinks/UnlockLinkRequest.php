<?php

namespace App\Http\Requests\PatientLinks;

use Illuminate\Foundation\Http\FormRequest;

/** The date of birth that opens what a private link holds (LinkStepUp). */
class UnlockLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['date_of_birth' => ['required', 'date_format:Y-m-d']];
    }

    public function messages(): array
    {
        return ['date_of_birth.required' => 'Enter your date of birth.'];
    }
}
