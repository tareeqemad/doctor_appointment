<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\Provider;
use App\Support\Npi;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A clinician.
 *
 * @extends Factory<Provider>
 */
class ProviderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => fn () => Organization::query()->value('id') ?? Organization::factory(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'credential_suffix' => fake()->randomElement(['MD', 'DO', 'NP', 'PA']),
            'discipline' => 'family_medicine',
            'npi' => Npi::complete(fake()->numerify('1########')),
        ];
    }
}
