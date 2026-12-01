<?php

namespace Database\Factories;

use App\Models\AppointmentSeries;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Weekly visits for one patient with one provider.
 *
 * @extends Factory<AppointmentSeries>
 */
class AppointmentSeriesFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => fn () => Organization::query()->value('id') ?? Organization::factory(),
            'patient_id' => fn (array $attributes) => Patient::factory()->create(['organization_id' => $attributes['organization_id']]),
            'provider_id' => fn (array $attributes) => Provider::factory()->create(['organization_id' => $attributes['organization_id']]),
            'repeat_every_weeks' => 1,
            'planned_visits' => 8,
        ];
    }
}
