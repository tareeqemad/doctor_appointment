<?php

namespace App\Http\Requests\Patients;

use Illuminate\Foundation\Http\FormRequest;

/** Why a superbill is voided: kept with it, in the chart's history. Who may is the route's (billing.charge). */
class VoidSuperbillRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:300'],
        ];
    }

    public function messages(): array
    {
        return ['reason.required' => 'Say why it is voided.'];
    }
}
