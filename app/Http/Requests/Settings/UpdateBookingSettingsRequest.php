<?php

namespace App\Http\Requests\Settings;

use App\Enums\UnansweredRequest;
use App\Models\OrganizationSettings;
use App\Support\BlindIndex;
use Illuminate\Validation\Rule;

/** Settings → Booking & cancellations. */
class UpdateBookingSettingsRequest extends SettingsPageRequest
{
    public const FIELDS = ['slot_step_minutes', 'approval_window_hours', 'unanswered_request', 'returning_within_months', 'returning_same_provider', 'crisis_pause_days', 'auto_approve_upcoming_limit', 'online_request_limit', 'request_alert_phone', 'request_alert_minutes', 'late_cancel_hours', 'late_cancel_policy', 'follow_up_after_days', 'follow_up_to_inbox'];

    protected function fieldRules(): array
    {
        return [
            'slot_step_minutes' => ['required', 'integer', Rule::in(OrganizationSettings::SLOT_STEPS)],
            'approval_window_hours' => ['required', 'integer', Rule::in(OrganizationSettings::APPROVAL_WINDOWS)],
            'unanswered_request' => ['required', Rule::enum(UnansweredRequest::class)],
            'returning_within_months' => ['required', 'integer', Rule::in(OrganizationSettings::RETURNING_WINDOWS)],
            'returning_same_provider' => ['required', 'boolean'],
            'crisis_pause_days' => ['required', 'integer', Rule::in(OrganizationSettings::CRISIS_PAUSES)],
            'auto_approve_upcoming_limit' => ['required', 'integer', 'between:1,10'],
            'online_request_limit' => ['required', 'integer', 'between:1,10'],
            'request_alert_phone' => ['nullable', 'string', 'regex:/^\+1\d{10}$/'],
            'request_alert_minutes' => ['required', 'integer', Rule::in(OrganizationSettings::REQUEST_ALERT_LEADS)],
            'late_cancel_hours' => ['required', 'integer', 'between:0,168'],
            'late_cancel_policy' => ['nullable', 'required_unless:late_cancel_hours,0', 'string', 'max:200'],
            'follow_up_after_days' => ['required', 'integer', Rule::in(OrganizationSettings::FOLLOW_UP_AFTER)],
            'follow_up_to_inbox' => ['required', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $alertPhone = trim((string) $this->input('request_alert_phone'));
        $this->merge([
            'late_cancel_policy' => trim((string) $this->input('late_cancel_policy')) ?: null,
            'request_alert_phone' => $alertPhone === '' ? null : BlindIndex::normalizePhone($alertPhone),   // stored E.164, whichever way it was typed
        ]);
    }

    public function messages(): array
    {
        return [
            'late_cancel_policy.required_unless' => 'Say what applies to a late cancellation (e.g. "$75 fee").',
            'request_alert_phone.regex' => 'Enter a 10-digit US mobile number.',
        ];
    }
}
