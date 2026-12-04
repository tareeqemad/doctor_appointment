<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\Patient;
use App\Models\Provider;
use App\Models\Superbill;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An issued superbill for last month, with an empty snapshot. Real ones come from IssueSuperbill.
 *
 * @extends Factory<Superbill>
 */
class SuperbillFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => fn () => Organization::query()->value('id') ?? Organization::factory(),
            'patient_id' => fn (array $attributes) => Patient::factory()->create(['organization_id' => $attributes['organization_id']]),
            'provider_id' => fn (array $attributes) => Provider::factory()->create(['organization_id' => $attributes['organization_id']]),
            'starts_on' => now()->subMonth()->startOfMonth()->toDateString(),
            'ends_on' => now()->subMonth()->endOfMonth()->toDateString(),
            'total_fee_cents' => 0,
            'total_paid_cents' => 0,
            'issued_by_type' => 'staff',
            'snapshot' => [],
        ];
    }
}
