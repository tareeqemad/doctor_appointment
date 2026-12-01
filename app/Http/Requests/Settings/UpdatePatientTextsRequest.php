<?php

namespace App\Http\Requests\Settings;

use App\Http\Controllers\Settings\PatientTextsController;

/** Settings → Patient texts. */
class UpdatePatientTextsRequest extends SettingsPageRequest
{
    public const FIELDS = ['reminder_hours', 'texts_from', 'texts_until', 'pulse_answers_texts', 'text_reply'];

    protected function fieldRules(): array
    {
        return [
            'reminder_hours' => ['required', 'integer', 'between:0,168'],
            'texts_from' => ['required', 'date_format:H:i:s'],
            'texts_until' => ['required', 'date_format:H:i:s', 'after:texts_from'],
            'pulse_answers_texts' => ['required', 'boolean', function (string $attribute, mixed $value, \Closure $fail) {
                if ($value && ($reason = PatientTextsController::pulseNotReady()) !== null) {
                    $fail($reason);
                }
            }],
            'text_reply' => ['nullable', 'string', 'max:300'],
        ];
    }

    public function messages(): array
    {
        return ['texts_until.after' => 'End after the start (the same day).'];
    }

    /** A time field sends "08:00"; the database keeps "08:00:00": compared the same way, a time left alone isn't a change. */
    protected function prepareForValidation(): void
    {
        foreach (['texts_from', 'texts_until'] as $field) {
            if (is_string($this->input($field)) && preg_match('/^\d{2}:\d{2}$/', $this->input($field))) {
                $this->merge([$field => $this->input($field).':00']);
            }
        }
    }
}
