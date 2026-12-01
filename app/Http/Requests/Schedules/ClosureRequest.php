<?php

namespace App\Http\Requests\Schedules;

use App\Models\Location;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A day or days the clinic is closed: every location, or one. Visits already booked then are listed
 * on the Time off page to be moved (VisitsInTimeOff); saving never cancels one.
 */
class ClosureRequest extends FormRequest
{
    /** Route middleware can:schedules.manage. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'location' => ['nullable', 'string', Rule::exists('locations', 'ulid')->where('organization_id', tenant_id())],
        ];
    }

    public function messages(): array
    {
        return ['ends_on.after_or_equal' => 'The last day is before the first.'];
    }

    public function location(): ?Location
    {
        return $this->input('location') ? Location::firstWhere('ulid', $this->input('location')) : null;
    }

    /** @return array<string, mixed> location_closures columns */
    public function closureAttributes(): array
    {
        return [...$this->safe()->only('name', 'starts_on', 'ends_on'), 'location_id' => $this->location()?->id];
    }
}
