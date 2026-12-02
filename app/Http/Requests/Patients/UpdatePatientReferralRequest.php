<?php

namespace App\Http\Requests\Patients;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** How a client found the clinic (one of its referral sources) and, optionally, who sent them. */
class UpdatePatientReferralRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'referral_source' => ['nullable', Rule::in(constant_codes('referral_sources'))],
            'referral_note' => ['nullable', 'string', 'max:200'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'referral_source' => $this->input('referral_source') ?: null,
            'referral_note' => trim((string) $this->input('referral_note')) ?: null,
        ]);
    }
}
