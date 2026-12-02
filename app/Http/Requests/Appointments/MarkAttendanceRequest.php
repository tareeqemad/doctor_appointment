<?php

namespace App\Http\Requests\Appointments;

use App\Enums\Attendance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Whether one person came to a session held with others (route middleware as for a visit's status). */
class MarkAttendanceRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'person' => ['required', 'string', Rule::exists('patients', 'ulid')->where('organization_id', tenant_id())],
            'attendance' => ['required', Rule::enum(Attendance::class)->only([Attendance::Attended, Attendance::Absent])],
        ];
    }
}
