<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\Specialty;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    /** Every clinic offers a specialty; behavioral health unless offering() says otherwise. */
    public function configure(): static
    {
        return $this->afterCreating(function (Organization $organization) {
            if (! $organization->specialties()->exists()) {
                $organization->offerSpecialty('behavioral_health');
            }
        });
    }

    /** A clinic offering these specialties instead (codes from the specialties table). */
    public function offering(string ...$codes): static
    {
        return $this->afterCreating(function (Organization $organization) use ($codes) {
            foreach ($codes as $code) {
                $organization->offerSpecialty($code);
            }
            if (! in_array('behavioral_health', $codes, true)) {
                $organization->specialties()->detach(Specialty::idFor('behavioral_health'));   // configure()'s default ran first
            }
        });
    }

    public function definition(): array
    {
        return [
            'name' => fake()->company().' Clinic',
            'timezone' => 'America/New_York',
        ];
    }
}
