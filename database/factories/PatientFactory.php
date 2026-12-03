<?php

namespace Database\Factories;

use App\Enums\PatientStatus;
use App\Enums\SexAtBirth;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientPhone;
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
            // One clinic per test unless a test asks for another one with ->for($clinic).
            'organization_id' => fn () => Organization::query()->value('id') ?? Organization::factory(),
            'mrn' => 'MRN-'.fake()->unique()->numerify('######'),
            'first_name' => fake()->firstName($sex === SexAtBirth::Female ? 'female' : 'male'),
            'last_name' => fake()->lastName(),
            'date_of_birth' => fake()->dateTimeBetween('-90 years', '-18 years'),   // an adult: a test of a client under 18 says their birth date
            'sex_at_birth' => $sex,
            'status' => fake()->randomElement([
                PatientStatus::Active, PatientStatus::Active, PatientStatus::Active, PatientStatus::Active,
                PatientStatus::Inactive, PatientStatus::Deceased,
            ]),
            'deceased_on' => fn (array $attributes) => $attributes['status'] === PatientStatus::Deceased ? fake()->dateTimeBetween('-1 year') : null,
            'created_at' => fake()->dateTimeBetween('-2 years'),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Patient $patient): void {
            PatientPhone::factory()->for($patient)->create(['organization_id' => $patient->organization_id]);
        });
    }

    public function active(): static
    {
        return $this->state(['status' => PatientStatus::Active]);
    }

    public function deceased(): static
    {
        return $this->state(['status' => PatientStatus::Deceased, 'deceased_on' => fake()->dateTimeBetween('-1 year')]);
    }

    public function inactive(): static
    {
        return $this->state(['status' => PatientStatus::Inactive]);
    }
}
