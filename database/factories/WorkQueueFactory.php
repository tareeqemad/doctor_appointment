<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\WorkQueue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A shared pool of tasks.
 *
 * @extends Factory<WorkQueue>
 */
class WorkQueueFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => fn () => Organization::query()->value('id') ?? Organization::factory(),
            'name' => 'Front desk',
        ];
    }
}
