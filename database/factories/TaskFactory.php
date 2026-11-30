<?php

namespace Database\Factories;

use App\Enums\Actor;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Organization;
use App\Models\Task;
use App\Models\WorkQueue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An open callback task in a work queue.
 *
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => fn () => Organization::query()->value('id') ?? Organization::factory(),
            'work_queue_id' => fn (array $attributes) => WorkQueue::factory()->create(['organization_id' => $attributes['organization_id']]),
            'task_type' => TaskType::Callback,
            'title' => 'Call the patient back',
            'status' => TaskStatus::Open,
            'priority' => TaskPriority::Normal,
            'created_by_type' => Actor::System,
        ];
    }
}
