<?php

namespace Database\Factories;

use App\Enums\AppointmentCategory;
use App\Enums\ApprovalPolicy;
use App\Enums\TypeAudience;
use App\Models\AppointmentType;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * What is booked.
 *
 * @extends Factory<AppointmentType>
 */
class AppointmentTypeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => fn () => Organization::query()->value('id') ?? Organization::factory(),
            'name' => 'Follow-up',
            'code' => fn () => fake()->unique()->bothify('FU-###'),
            'category' => AppointmentCategory::FollowUp,
            'default_duration_minutes' => 30,
            'approval_policy' => ApprovalPolicy::Never,   // a test about approval sets its own policy
        ];
    }

    /** A type for a couple's sessions together (or a family's). */
    public function forPeople(TypeAudience $audience): static
    {
        return $this->state(['audience' => $audience, ...($audience === TypeAudience::Individual ? [] : ['name' => ucfirst($audience->value).'s session'])]);
    }
}
