<?php

namespace App\Http\Requests\Booking;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Open times on one day, on the public booking page. */
class FindBookingSlotsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::exists('appointment_types', 'code')->where('organization_id', tenant_id())->where('is_active', true)->where('can_patient_book', true)],
            'location' => ['required', 'string', Rule::exists('locations', 'ulid')->where('organization_id', tenant_id())->where('is_active', true)],
            'date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
