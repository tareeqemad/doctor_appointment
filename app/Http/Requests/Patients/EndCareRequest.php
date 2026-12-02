<?php

namespace App\Http\Requests\Patients;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Why a client's care ended: one of the clinic's reasons. */
class EndCareRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', Rule::in(constant_codes('ended_care_reasons'))]];
    }

    public function messages(): array
    {
        return ['reason.required' => 'Choose why their care ended.'];
    }
}
