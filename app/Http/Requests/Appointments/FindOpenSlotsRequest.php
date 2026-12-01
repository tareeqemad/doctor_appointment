<?php

namespace App\Http\Requests\Appointments;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Open times for a visit type on one day at one location (one provider, or any who offers it). */
class FindOpenSlotsRequest extends FormRequest
{
    /** Route middleware can:appointments.book. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::exists('appointment_types', 'code')->where('organization_id', tenant_id())->where('is_active', true)],
            'location' => ['required', 'string', Rule::exists('locations', 'ulid')->where('organization_id', tenant_id())],
            'provider' => ['nullable', 'string', Rule::exists('providers', 'ulid')->where('organization_id', tenant_id())],
            'date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
