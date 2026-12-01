<?php

namespace App\Http\Requests\Settings;

use App\Models\Location;
use App\Support\BlindIndex;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Add or edit one of the clinic's locations. */
class LocationRequest extends FormRequest
{
    /** Clinic admins only (route middleware can:settings.manage). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $location = $this->route('location');

        return [
            'name' => ['required', 'string', 'max:150', Rule::unique('locations')->where('organization_id', tenant_id())->ignore($location instanceof Location ? $location->id : null)],
            'phone' => ['nullable', 'string', 'regex:/^\+1\d{10}$/'],
            'address_line1' => ['nullable', 'string', 'max:200'],
            'address_line2' => ['nullable', 'string', 'max:200'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', Rule::in(array_keys(config('ui.us_states')))],
            'postal_code' => ['nullable', 'string', 'regex:/^\d{5}(-\d{4})?$/'],
            'timezone' => ['required', Rule::in(array_keys(config('ui.timezones')))],
            'is_active' => ['boolean'],
            // the front desk's week, Sunday first: when requests count working time (BusinessClock); left out, it stays as it is
            'hours' => ['sometimes', 'array', 'size:7'],
            'hours.*.day' => ['required', 'integer', 'between:0,6', 'distinct'],
            'hours.*.open' => ['boolean'],
            'hours.*.opens' => ['exclude_unless:hours.*.open,true', 'required', 'date_format:H:i'],
            'hours.*.closes' => ['exclude_unless:hours.*.open,true', 'required', 'date_format:H:i', 'after:hours.*.opens'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'Another location already has this name.',
            'phone.regex' => 'Enter a 10-digit US phone number.',
            'postal_code.regex' => 'Enter a 5-digit ZIP code.',
            'hours.*.closes.after' => 'Close after opening.',
        ];
    }

    /** Phone numbers are stored in E.164 (+15550101234), whatever way they were typed. */
    protected function prepareForValidation(): void
    {
        $phone = trim((string) $this->input('phone'));

        $this->merge(['phone' => $phone === '' ? null : BlindIndex::normalizePhone($phone)]);
    }

    /**
     * A clinic always keeps one open location: patients are booked into one.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $location = $this->route('location');

            if ($location instanceof Location && $location->is_active && ! $this->boolean('is_active')
                && ! Location::where('is_active', true)->whereKeyNot($location->id)->exists()) {
                $validator->errors()->add('is_active', 'This is the only open location. Open another one before closing it.');
            }
        }];
    }

    /** @return array<string, mixed> location columns */
    public function locationAttributes(): array
    {
        return [...$this->safe()->except('is_active', 'hours'), 'is_active' => $this->boolean('is_active', true)];
    }

    /** @return list<array{day_of_week: int, opens_at: string, closes_at: string}>|null the open days; null when the week wasn't sent */
    public function officeHours(): ?array
    {
        if (! $this->has('hours')) {
            return null;
        }

        return collect($this->input('hours'))
            ->filter(fn (array $day) => filter_var($day['open'] ?? false, FILTER_VALIDATE_BOOLEAN))
            ->map(fn (array $day) => ['day_of_week' => (int) $day['day'], 'opens_at' => $day['opens'], 'closes_at' => $day['closes']])
            ->values()->all();
    }
}
