<?php

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->lexify('plan_????'),
            'name' => fake()->randomElement(['Starter', 'Growth', 'Practice']),
            'price_per_provider_cents' => 14900,
            'included_ai_minutes' => 300,
            'included_sms_segments' => 500,
            'ai_minute_overage_cents' => 25,
            'sms_segment_overage_cents' => 3,
            'trial_days' => 14,
        ];
    }
}
