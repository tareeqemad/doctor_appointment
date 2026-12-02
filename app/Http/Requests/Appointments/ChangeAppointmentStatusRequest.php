<?php

namespace App\Http\Requests\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\CancellationParty;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeAppointmentStatusRequest extends FormRequest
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
            'status' => ['required', Rule::enum(AppointmentStatus::class)],
            'cancellation_reason' => ['nullable', 'required_if:status,cancelled', Rule::in(constant_codes('cancellation_reasons'))],
            'cancelled_by' => ['nullable', 'required_if:status,cancelled', Rule::enum(CancellationParty::class)],
            'whole_series' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'cancellation_reason.required_if' => clinic_words('Choose why the :visit is cancelled.'),
            'cancelled_by.required_if' => 'Choose who cancelled.',
        ];
    }
}
