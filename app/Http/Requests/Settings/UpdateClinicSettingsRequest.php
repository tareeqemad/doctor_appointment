<?php

namespace App\Http\Requests\Settings;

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
            'late_cancel_policy' => ['nullable', 'required_unless:late_cancel_hours,0', 'string', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'late_cancel_policy.required_unless' => 'Say what applies to a late cancellation (e.g. "$75 fee").',
        ];
    }
}
