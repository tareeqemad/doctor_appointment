<?php

namespace App\Http\Requests\Appointments;

use App\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A new time for a booked visit (MoveAppointment), from the calendar: same patient, type and place; the time, and maybe the provider. */
class MoveVisitRequest extends FormRequest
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
            'starts_at' => ['required', 'date'],
            'provider' => ['required', 'string', Rule::exists('providers', 'ulid')->where('organization_id', tenant_id())->where('is_active', true)],
        ];
    }

    public function provider(): Provider
    {
        return Provider::firstWhere('ulid', $this->input('provider'));
    }

    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->input('starts_at'))->utc();
    }
}
