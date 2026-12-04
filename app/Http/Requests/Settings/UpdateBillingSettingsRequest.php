<?php

namespace App\Http\Requests\Settings;

use App\Enums\SuperbillPayTo;
use Illuminate\Validation\Rule;

/** Settings → Billing: what superbills print and how monthly ones go out. */
class UpdateBillingSettingsRequest extends SettingsPageRequest
{
    public const FIELDS = [
        'billing_email', 'billing_address_line1', 'billing_address_line2', 'billing_city', 'billing_state', 'billing_postal_code',
        'superbill_pay_to', 'superbill_footer', 'superbill_signature', 'telehealth_place_of_service',
        'superbill_monthly_day', 'superbill_share_after_hours',
    ];

    protected function fieldRules(): array
    {
        $ownAddress = 'required_with:billing_address_line1';

        return [
            'billing_email' => ['nullable', 'email', 'max:255'],
            'billing_address_line1' => ['nullable', 'string', 'max:200'],
            'billing_address_line2' => ['nullable', 'string', 'max:200'],
            'billing_city' => ['nullable', $ownAddress, 'string', 'max:100'],
            'billing_state' => ['nullable', $ownAddress, Rule::in(array_keys(config('ui.us_states')))],
            'billing_postal_code' => ['nullable', $ownAddress, 'regex:/^\d{5}(-\d{4})?$/'],
            'superbill_pay_to' => ['required', Rule::enum(SuperbillPayTo::class)],
            'superbill_footer' => ['nullable', 'string', 'max:300'],
            'superbill_signature' => ['required', 'boolean'],
            'telehealth_place_of_service' => ['required', Rule::in(['02', '10'])],
            'superbill_monthly_day' => ['required', 'integer', 'between:0,31'],
            'superbill_share_after_hours' => ['nullable', 'integer', 'between:0,168'],
        ];
    }

    /** An address without its first line is no address: the rest is cleared, and the first location's is printed. */
    protected function prepareForValidation(): void
    {
        $values = collect(['billing_email', 'billing_address_line1', 'billing_address_line2', 'billing_city', 'billing_state', 'billing_postal_code', 'superbill_footer'])
            ->mapWithKeys(fn (string $field) => [$field => trim((string) $this->input($field)) ?: null]);
        if ($values['billing_address_line1'] === null) {
            $values = $values->merge(['billing_address_line2' => null, 'billing_city' => null, 'billing_state' => null, 'billing_postal_code' => null]);
        }

        $this->merge($values->all());
    }

    public function messages(): array
    {
        return [
            'required_with' => 'Needed with the street address.',
            'billing_postal_code.regex' => 'A ZIP code: 5 digits, or 5+4.',
        ];
    }
}
