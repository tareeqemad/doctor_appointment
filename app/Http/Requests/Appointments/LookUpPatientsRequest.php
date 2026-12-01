<?php

namespace App\Http\Requests\Appointments;

use Illuminate\Foundation\Http\FormRequest;

/** A quick patient search while booking (name, MRN or a full phone number). */
class LookUpPatientsRequest extends FormRequest
{
    /** Route middleware can:appointments.book and can:patients.view. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'search' => ['required', 'string', 'min:2', 'max:100'],
        ];
    }
}
