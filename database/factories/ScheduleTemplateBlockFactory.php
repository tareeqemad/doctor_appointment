<?php

namespace Database\Factories;

use App\Enums\BlockKind;
use App\Models\Organization;
use App\Models\ScheduleTemplate;
use App\Models\ScheduleTemplateBlock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A block of a template: Monday 9:00 to 12:00, open by default.
 *
 * @extends Factory<ScheduleTemplateBlock>
 */
class ScheduleTemplateBlockFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => fn () => Organization::query()->value('id') ?? Organization::factory(),
            'schedule_template_id' => fn (array $attributes) => ScheduleTemplate::factory()->create(['organization_id' => $attributes['organization_id']]),
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '12:00',
            'block_kind' => BlockKind::Open,
        ];
    }
}
