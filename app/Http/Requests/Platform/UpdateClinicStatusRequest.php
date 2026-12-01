<?php

namespace App\Http\Requests\Platform;

use Illuminate\Foundation\Http\FormRequest;

/** Suspend a clinic (its staff can no longer sign in to it) or reactivate it. */
class UpdateClinicStatusRequest extends FormRequest
{
    /** Platform staff only (route middleware 'platform'). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'is_active' => ['required', 'boolean'],
        ];
    }
}
