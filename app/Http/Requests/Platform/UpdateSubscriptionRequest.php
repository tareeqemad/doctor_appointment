<?php

namespace App\Http\Requests\Platform;

use App\Enums\SubscriptionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSubscriptionRequest extends FormRequest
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
            'plan_id' => ['required', Rule::exists('plans', 'id')],
            'status' => ['required', Rule::enum(SubscriptionStatus::class)],
            'provider_seats' => ['required', 'integer', 'min:1', 'max:500'],
            'trial_ends_on' => ['nullable', 'date', Rule::requiredIf($this->input('status') === SubscriptionStatus::Trialing->value)],
            'current_period_ends_on' => ['required', 'date', 'after:today'],
            'cancellation_reason' => ['nullable', 'string', 'max:300', Rule::requiredIf($this->input('status') === SubscriptionStatus::Cancelled->value)],
        ];
    }

    public function attributes(): array
    {
        return ['plan_id' => 'plan', 'current_period_ends_on' => 'renewal date'];
    }
}
