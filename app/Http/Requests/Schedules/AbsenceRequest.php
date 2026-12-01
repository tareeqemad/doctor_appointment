<?php

namespace App\Http\Requests\Schedules;

use App\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A provider's time off: whole days, or from a time on the first day until a time on the last (a
 * morning off, a week from Wednesday noon). Times are told in the provider's time zone
 * (Provider::timezone: where they work). Visits already booked then are
 * listed on the Time off page to be moved (VisitsInTimeOff).
 */
class AbsenceRequest extends FormRequest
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
            'provider' => ['required', 'string', Rule::exists('providers', 'ulid')->where('organization_id', tenant_id())],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'all_day' => ['boolean'],
            'from' => ['exclude_if:all_day,true', 'required', 'date_format:H:i'],
            'until' => ['exclude_if:all_day,true', 'required', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'max:150'],
        ];
    }

    public function messages(): array
    {
        return ['ends_on.after_or_equal' => 'The last day is before the first.'];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->any() && ! $this->window()[1]->gt($this->window()[0])) {
                $validator->errors()->add('until', 'End after it starts.');
            }
        }];
    }

    public function provider(): Provider
    {
        return Provider::firstWhere('ulid', $this->input('provider'));
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} when it starts and ends, in UTC */
    public function window(): array
    {
        $zone = $this->provider()->timezone();
        $allDay = $this->boolean('all_day');

        return [
            CarbonImmutable::parse($this->input('starts_on').' '.($allDay ? '00:00' : $this->input('from')), $zone)->utc(),
            $allDay
                ? CarbonImmutable::parse($this->input('ends_on'), $zone)->addDay()->startOfDay()->utc()
                : CarbonImmutable::parse($this->input('ends_on').' '.$this->input('until'), $zone)->utc(),
        ];
    }
}
