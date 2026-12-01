<?php

namespace App\Http\Requests\Settings;

use Illuminate\Validation\Rule;

/** Settings → Clinic profile: who the clinic is. */
class UpdateClinicProfileRequest extends SettingsPageRequest
{
    public const FIELDS = ['name', 'legal_name', 'npi', 'timezone'];

    protected function fieldRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'legal_name' => ['nullable', 'string', 'max:200'],
            'npi' => ['nullable', 'regex:/^\d{10}$/'],
            'timezone' => ['required', Rule::in(array_keys(config('ui.timezones')))],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['npi' => preg_replace('/\D/', '', (string) $this->input('npi')) ?: null, 'legal_name' => trim((string) $this->input('legal_name')) ?: null]);
    }

    public function messages(): array
    {
        return ['npi.regex' => 'An NPI is 10 digits.'];
    }
}
