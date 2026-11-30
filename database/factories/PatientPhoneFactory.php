<?php

namespace Database\Factories;

use App\Models\Patient;
use App\Models\PatientPhone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Synthetic numbers in the 555-01xx range reserved for fiction.
 *
 * @extends Factory<PatientPhone>
 */
class PatientPhoneFactory extends Factory
{
    public function definition(): array
    {
        return [
            'patient_id' => Patient::factory(),
            'organization_id' => fn (array $attributes) => Patient::withoutGlobalScopes()->find($attributes['patient_id'])->organization_id,
            'phone_type' => 'mobile',
            'number' => fake()->numerify('(###) 555-01##'),
            'is_primary' => true,
            'can_receive_sms' => true,
        ];
    }
}
