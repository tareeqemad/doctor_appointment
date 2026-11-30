<?php

namespace Database\Factories;

use App\Models\Constant;
use App\Models\ConstantDetail;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConstantDetail>
 */
class ConstantDetailFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'constant_id' => fn () => Constant::firstOrCreate(['code' => 'test_list'], ['name' => 'Test list'])->id,
            'code' => fake()->unique()->slug(2),
            'name' => fake()->words(2, true),
            'sort_order' => 0,
        ];
    }
}
