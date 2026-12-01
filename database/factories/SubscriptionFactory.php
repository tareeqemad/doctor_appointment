<?php

namespace Database\Factories;

use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    /** An active (paying) subscription; trialing() and cancelled() for the others. */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'plan_id' => Plan::factory(),
            'status' => SubscriptionStatus::Active,
            'provider_seats' => 3,
            'current_period_starts_on' => today()->subDays(10),
            'current_period_ends_on' => today()->addDays(20),
        ];
    }

    public function trialing(int $daysLeft = 10): static
    {
        return $this->state(fn () => [
            'status' => SubscriptionStatus::Trialing,
            'trial_ends_on' => today()->addDays($daysLeft),
            'current_period_ends_on' => today()->addDays($daysLeft),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => [
            'status' => SubscriptionStatus::Cancelled,
            'cancelled_at' => now()->subDays(3),
            'cancellation_reason' => 'Closed the practice',
        ]);
    }
}
