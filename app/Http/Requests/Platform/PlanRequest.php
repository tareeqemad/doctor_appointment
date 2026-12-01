<?php

namespace App\Http\Requests\Platform;

use App\Enums\Feature;
use App\Models\Plan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Create or edit a plan. Prices come in dollars from the form and are stored in cents. */
class PlanRequest extends FormRequest
{
    /** Form field => the Plan::PRICE_TERMS column it fills. */
    private const array PRICE_FIELDS = [
        'price_per_provider' => 'price_per_provider_cents',
        'included_ai_minutes' => 'included_ai_minutes',
        'included_sms_segments' => 'included_sms_segments',
        'ai_minute_overage' => 'ai_minute_overage_cents',
        'sms_segment_overage' => 'sms_segment_overage_cents',
    ];

    /** Platform staff only (route middleware 'platform'). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $plan = $this->route('plan');

        return [
            'code' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9_]+$/', Rule::unique('plans', 'code')->ignore($plan instanceof Plan ? $plan->id : null)],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:300'],
            'price_per_provider' => ['required', 'numeric', 'min:0', 'max:100000'],
            'included_ai_minutes' => ['required', 'integer', 'min:0'],
            'included_sms_segments' => ['required', 'integer', 'min:0'],
            'ai_minute_overage' => ['required', 'numeric', 'min:0', 'max:100'],
            'sms_segment_overage' => ['required', 'numeric', 'min:0', 'max:100'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:90'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['boolean'],
            'features' => ['array'],
            'features.*' => [Rule::enum(Feature::class)],
        ];
    }

    /**
     * A plan clinics have subscribed to keeps its price terms (Plan::PRICE_TERMS); a new price is a new plan.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $plan = $this->route('plan');
            if (! $plan instanceof Plan || $validator->errors()->isNotEmpty() || ! $plan->hasPricesLocked()) {
                return;
            }

            $attributes = $this->planAttributes();
            foreach (self::PRICE_FIELDS as $field => $column) {
                if ((int) $attributes[$column] !== (int) $plan->{$column}) {
                    $validator->errors()->add($field, 'Clinics are on this plan, so this can\'t change. Copy the plan with the new terms and retire this one.');
                }
            }
        }];
    }

    /** @return array<string, mixed> plan columns */
    public function planAttributes(): array
    {
        return [
            ...$this->safe()->only(['code', 'name', 'description', 'included_ai_minutes', 'included_sms_segments', 'trial_days', 'sort_order']),
            'is_active' => $this->boolean('is_active'),
            'price_per_provider_cents' => self::cents($this->input('price_per_provider')),
            'ai_minute_overage_cents' => self::cents($this->input('ai_minute_overage')),
            'sms_segment_overage_cents' => self::cents($this->input('sms_segment_overage')),
        ];
    }

    /** @return list<string> feature values */
    public function features(): array
    {
        return array_values(array_unique($this->input('features', [])));
    }

    private static function cents(string|int|float $dollars): int
    {
        return (int) round(((float) $dollars) * 100);
    }
}
