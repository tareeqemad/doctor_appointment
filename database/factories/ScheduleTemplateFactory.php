<?php

namespace Database\Factories;

use App\Models\Location;
use App\Models\Organization;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A provider's week at a location.
 *
 * @extends Factory<ScheduleTemplate>
 */
class ScheduleTemplateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => fn () => Organization::query()->value('id') ?? Organization::factory(),
            'provider_id' => fn (array $attributes) => Provider::factory()->create(['organization_id' => $attributes['organization_id']]),
            'location_id' => fn (array $attributes) => Location::factory()->create(['organization_id' => $attributes['organization_id']]),
            'name' => 'Regular week',
            'starts_on' => now()->startOfWeek()->toDateString(),
        ];
    }
}
