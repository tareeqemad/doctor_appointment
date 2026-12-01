<?php

namespace App\Http\Requests\Settings;

use App\Enums\UnansweredRequest;
use App\Models\ClinicSettings;
use Illuminate\Validation\Rule;

/** Settings → Booking & cancellations. */
class UpdateBookingSettingsRequest extends SettingsPageRequest
{
    public const FIELDS = ['slot_step_minutes', 'approval_window_hours', 'unanswered_request', 'late_cancel_hours', 'late_cancel_policy'];

    protected function fieldRules(): array
    {
        return [
            'slot_step_minutes' => ['required', 'integer', Rule::in(ClinicSettings::SLOT_STEPS)],
            'approval_window_hours' => ['required', 'integer', Rule::in(ClinicSettings::APPROVAL_WINDOWS)],
            'unanswered_request' => ['required', Rule::enum(UnansweredRequest::class)],
            'late_cancel_hours' => ['required', 'integer', 'between:0,168'],
            'late_cancel_policy' => ['nullable', 'required_unless:late_cancel_hours,0', 'string', 'max:200'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['late_cancel_policy' => trim((string) $this->input('late_cancel_policy')) ?: null]);
    }

    public function messages(): array
    {
        return ['late_cancel_policy.required_unless' => 'Say what applies to a late cancellation (e.g. "$75 fee").'];
    }
}
