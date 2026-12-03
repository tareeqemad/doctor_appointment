<?php

namespace App\Http\Requests\Platform;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClinicRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:150'],
            'timezone' => ['required', Rule::in(array_keys(config('ui.timezones')))],
            'location_name' => ['required', 'string', 'max:150'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255'],
            'plan_id' => ['required', Rule::exists('plans', 'id')->where('is_active', true)],
            'provider_seats' => ['required', 'integer', 'min:1', 'max:500'],
            'specialties' => ['required', 'array', 'min:1'],
            'specialties.*' => ['distinct', Rule::exists('specialties', 'code')],
        ];
    }
}
