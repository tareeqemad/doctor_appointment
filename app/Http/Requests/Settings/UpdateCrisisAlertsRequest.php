<?php

namespace App\Http\Requests\Settings;

use App\Support\BlindIndex;

/**
 * Settings → Crisis alerts. A new number is saved only with the code a test text sent to it
 * (CrisisAlertsController::test): a mistyped number would mean a real crisis alert reaching no one.
 */
class UpdateCrisisAlertsRequest extends SettingsPageRequest
{
    public const FIELDS = ['urgent_alert_phone'];

    protected function fieldRules(): array
    {
        return [
            'urgent_alert_phone' => ['nullable', 'string', 'regex:/^\+1\d{10}$/'],
            'code' => ['nullable', 'string'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $phone = trim((string) $this->input('urgent_alert_phone'));
        $this->merge(['urgent_alert_phone' => $phone === '' ? null : BlindIndex::normalizePhone($phone)]);
    }

    public function messages(): array
    {
        return ['urgent_alert_phone.regex' => 'Enter a 10-digit US mobile number.'];
    }
}
