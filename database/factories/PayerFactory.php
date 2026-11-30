<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\Payer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An insurance company.
 *
 * @extends Factory<Payer>
 */
class PayerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => fn () => Organization::query()->value('id') ?? Organization::factory(),
            'name' => fake()->randomElement(['Aetna', 'Cigna', 'UnitedHealthcare', 'Humana', 'Blue Cross']).' '.fake()->numerify('###'),
            'payer_code' => fake()->bothify('?????'),
        ];
    }
}
