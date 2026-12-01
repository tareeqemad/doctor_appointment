<?php

namespace App\Http\Requests\Settings;

use App\Enums\IdentityCheck;
use App\Support\BlindIndex;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The clinic's own settings (organizations.settings, defaults in Organization::SETTINGS). */
class UpdateClinicSettingsRequest extends FormRequest
{
    /** Booking times can start on these steps (minutes). */
    public const SLOT_STEPS = [5, 10, 15, 20, 30, 60];

    /** Route middleware can:settings.manage. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'slot_step_minutes' => ['required', 'integer', Rule::in(self::SLOT_STEPS)],
            'late_cancel_hours' => ['required', 'integer', 'between:0,168'],
            'reminder_hours' => ['required', 'integer', 'between:0,168'],
            'urgent_alert_phone' => ['nullable', 'string', 'regex:/^\+1\d{10}$/'],
            'late_cancel_policy' => ['nullable', 'required_unless:late_cancel_hours,0', 'string', 'max:200'],
            'identity_check' => ['required', Rule::enum(IdentityCheck::class)],
            'show_caller_name' => ['required', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $phone = trim((string) $this->input('urgent_alert_phone'));

        $this->merge(['urgent_alert_phone' => $phone === '' ? null : BlindIndex::normalizePhone($phone)]);
    }

    public function messages(): array
    {
        return [
            'urgent_alert_phone.regex' => 'Enter a 10-digit US mobile number.',
            'late_cancel_policy.required_unless' => 'Say what applies to a late cancellation (e.g. "$75 fee").',
        ];
    }
}
