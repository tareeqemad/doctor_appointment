<?php

namespace Database\Factories;

use App\Enums\PatientStatus;
use App\Enums\SexAtBirth;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Synthetic patients only: never seed real PHI.
 *
 * @extends Factory<Patient>
 */
class PatientFactory extends Factory
{
    public function definition(): array
    {
        $sex = fake()->randomElement([SexAtBirth::Female, SexAtBirth::Male]);

        return [
            'mrn' => 'MRN-'.fake()->unique()->numerify('######'),
            'first_name' => fake()->firstName($sex === SexAtBirth::Female ? 'female' : 'male'),
            'last_name' => fake()->lastName(),
            'date_of_birth' => fake()->dateTimeBetween('-90 years', '-1 year'),
            'sex_at_birth' => $sex,
            'phone' => fake()->numerify('(###) ###-####'),
            'email' => fake()->unique()->safeEmail(),
            'status' => fake()->randomElement([
                PatientStatus::Active, PatientStatus::Active, PatientStatus::Active, PatientStatus::Active,
                PatientStatus::Inactive, PatientStatus::Deceased,
            ]),
            'created_at' => fake()->dateTimeBetween('-2 years'),
        ];
    }

    public function active(): static
    {
        return $this->state(['status' => PatientStatus::Active]);
    }

    public function inactive(): static
    {
        return $this->state(['status' => PatientStatus::Inactive]);
    }
}
