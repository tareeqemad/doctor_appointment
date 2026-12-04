<?php

namespace App\Http\Requests\Patients;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A current diagnosis becomes the primary one, or is resolved from a date (it stays in the history). */
class UpdatePatientDiagnosisRequest extends FormRequest
{
    /** Clinicians only: the route's notes.write, and the database's clinical policy. */
    public function authorize(): bool
    {
        return $this->user()->provider !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'change' => ['required', Rule::in(['primary', 'resolve'])],
            'resolved_on' => ['exclude_unless:change,resolve', 'required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$this->route('diagnosis')->diagnosed_on->toDateString()],
        ];
    }

    public function messages(): array
    {
        return ['resolved_on.after_or_equal' => 'It was diagnosed later than that.', 'resolved_on.before_or_equal' => 'Not in the future.'];
    }
}
