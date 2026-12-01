<?php

namespace App\Http\Resources;

use App\Models\ScheduleTemplate;
use App\Models\ScheduleTemplateBlock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A provider's week on the Schedules page: the row (who, where, hours, dates) and the blocks to edit.
 *
 * @mixin ScheduleTemplate
 */
class ScheduleTemplateResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $blocks = $this->blocks->map(fn (ScheduleTemplateBlock $block) => [
            'day_of_week' => $block->day_of_week,
            'start_time' => substr($block->start_time, 0, 5),
            'end_time' => substr($block->end_time, 0, 5),
            'block_type' => $block->block_type->value,
            'appointment_categories' => $block->appointment_categories?->map->value->values()->all() ?? [],
            'label' => $block->label,
            'can_agent_book' => $block->can_agent_book,
            'can_patient_book' => $block->can_patient_book,
        ]);

        $bookableMinutes = $blocks->where('block_type', '!=', 'non_bookable')->sum(fn (array $block) => self::minutes($block['end_time']) - self::minutes($block['start_time']));

        return [
            'ulid' => $this->ulid,
            'name' => $this->name,
            'provider' => [
                'ulid' => $this->provider->ulid,
                'name' => trim("{$this->provider->first_name} {$this->provider->last_name}, {$this->provider->credential_suffix}", ', '),
                'initials' => mb_strtoupper(mb_substr($this->provider->first_name, 0, 1).mb_substr($this->provider->last_name, 0, 1)),
                'color' => $this->provider->color,
            ],
            'location' => $this->location->only('ulid', 'name'),
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
            'dates' => $this->starts_on->format('m/d/Y').' – '.($this->ends_on?->format('m/d/Y') ?? 'ongoing'),
            'period' => match (true) {
                $this->starts_on->isFuture() => 'upcoming',
                $this->ends_on?->lt(today()) ?? false => 'ended',
                default => 'current',
            },
            'repeat_every_weeks' => $this->repeat_every_weeks,
            'bookable_hours' => round($bookableMinutes / 60, 1),
            'working_days' => $blocks->where('block_type', '!=', 'non_bookable')->pluck('day_of_week')->unique()->values(),
            'blocks' => $blocks,
        ];
    }

    private static function minutes(string $time): int
    {
        [$hours, $minutes] = explode(':', $time);

        return (int) $hours * 60 + (int) $minutes;
    }
}
