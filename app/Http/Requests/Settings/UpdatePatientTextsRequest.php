<?php

namespace App\Http\Requests\Settings;

use App\Enums\MessagePrivacy;
use App\Enums\MinorMessages;
use App\Http\Controllers\Settings\PatientTextsController;
use Illuminate\Validation\Rule;

/** Settings → Patient texts. */
class UpdatePatientTextsRequest extends SettingsPageRequest
{
    public const FIELDS = ['message_privacy', 'message_name', 'reminder_hours', 'texts_from', 'texts_until', 'pulse_answers_texts', 'text_reply', 'minor_messages_child', 'minor_messages_teen', 'teen_from_age'];

    protected function fieldRules(): array
    {
        return [
            'message_privacy' => ['required', Rule::enum(MessagePrivacy::class)],
            'message_name' => ['nullable', 'string', 'max:30', 'regex:/^[\pL\pN][\pL\pN .&\'-]*$/u'],   // a plain name, as carriers want it
            'reminder_hours' => ['required', 'integer', 'between:0,168'],
            'texts_from' => ['required', 'date_format:H:i:s'],
            'texts_until' => ['required', 'date_format:H:i:s', 'after:texts_from'],
            'pulse_answers_texts' => ['required', 'boolean', function (string $attribute, mixed $value, \Closure $fail) {
                if ($value && ($reason = PatientTextsController::pulseNotReady()) !== null) {
                    $fail($reason);
                }
            }],
            'text_reply' => ['nullable', 'string', 'max:300'],
            'minor_messages_child' => ['required', Rule::enum(MinorMessages::class)],
            'minor_messages_teen' => ['required', Rule::enum(MinorMessages::class)],
            'teen_from_age' => ['required', 'integer', 'between:10,17'],
        ];
    }

    public function messages(): array
    {
        return ['texts_until.after' => 'End after the start (the same day).', 'message_name.regex' => 'Letters, numbers, spaces and . & \' - only.'];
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
