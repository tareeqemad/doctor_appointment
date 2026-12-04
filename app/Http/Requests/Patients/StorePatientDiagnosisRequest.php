<?php

namespace App\Http\Requests\Patients;

use App\Models\DiagnosisCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** A diagnosis for a client: an active ICD-10-CM code, since when, and whether it is the primary one. */
class StorePatientDiagnosisRequest extends FormRequest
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
            'code' => ['required', 'string', Rule::exists('diagnosis_codes', 'code')->where('is_active', true)],
            'diagnosed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'is_primary' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return ['code.exists' => 'Pick a code from the list.', 'diagnosed_on.before_or_equal' => 'A diagnosis can not be in the future.'];
    }

    public function diagnosisCode(): DiagnosisCode
    {
        return DiagnosisCode::query()->where('code', $this->input('code'))->firstOrFail();
    }

    public function diagnosedOn(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $this->input('diagnosed_on'));
    }
}
