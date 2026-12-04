<?php

namespace App\Http\Requests\Settings;

use Illuminate\Validation\Rule;

/** Settings → Clinic profile: who the clinic is. */
class UpdateClinicProfileRequest extends SettingsPageRequest
{
    public const FIELDS = ['name', 'legal_name', 'npi', 'ein', 'timezone'];

    protected function fieldRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'legal_name' => ['nullable', 'string', 'max:200'],
            'npi' => ['nullable', 'regex:/^\d{10}$/'],
            'ein' => ['nullable', 'regex:/^\d{2}-\d{7}$/'],
            'timezone' => ['required', Rule::in(array_keys(config('ui.timezones')))],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['npi' => preg_replace('/\D/', '', (string) $this->input('npi')) ?: null, 'legal_name' => trim((string) $this->input('legal_name')) ?: null, 'ein' => self::ein($this->input('ein'))]);
    }

    public function messages(): array
    {
        return ['npi.regex' => 'An NPI is 10 digits.', 'ein.regex' => 'A tax id (EIN) is 9 digits, like 12-3456789.'];
    }

    /** 123456789 or 12 3456789 → 12-3456789, as insurers print it; anything else is left for the rule to refuse. */
    private static function ein(mixed $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        return $digits === '' ? null : (strlen($digits) === 9 ? substr($digits, 0, 2).'-'.substr($digits, 2) : (string) $value);
    }
}
