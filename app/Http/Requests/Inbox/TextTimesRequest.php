<?php

namespace App\Http\Requests\Inbox;

use App\Services\TimesToOffer;
use Illuminate\Validation\Rule;

/** The exact times the front desk saw in the preview, to text. */
class TextTimesRequest extends FindTimesToTextRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'times' => ['required', 'array', 'min:1', 'max:'.TimesToOffer::COUNT],
            'times.*.starts_at' => ['required', 'date', 'distinct'],
            'times.*.provider' => ['required', 'string', Rule::exists('providers', 'ulid')->where('organization_id', tenant_id())->where('is_active', true)],
            'times.*.location' => ['required', 'string', Rule::exists('locations', 'ulid')->where('organization_id', tenant_id())->where('is_active', true)],
            'tried_calling' => ['boolean'],
        ];
    }
}
