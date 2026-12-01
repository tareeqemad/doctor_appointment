<?php

namespace App\Http\Requests\Schedules;

use App\Enums\AppointmentCategory;
use App\Enums\BlockType;
use App\Models\Location;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use App\Models\ScheduleTemplateBlock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A provider's week at one location: the template and its blocks of time.
 * Times are local to the location, HH:MM; day_of_week 0 = Sunday … 6 = Saturday.
 */
class ScheduleTemplateRequest extends FormRequest
{
    /** Route middleware can:schedules.manage. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', Rule::exists('providers', 'ulid')->where('organization_id', tenant_id())],
            'location' => ['required', 'string', Rule::exists('locations', 'ulid')->where('organization_id', tenant_id())],
            'name' => ['required', 'string', 'max:100'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'repeat_every_weeks' => ['required', 'integer', 'min:1', 'max:4'],
            'blocks' => ['required', 'array', 'min:1', 'max:70'],
            'blocks.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'blocks.*.start_time' => ['required', 'date_format:H:i'],
            'blocks.*.end_time' => ['required', 'date_format:H:i', 'after:blocks.*.start_time'],
            'blocks.*.block_type' => ['required', Rule::enum(BlockType::class)],
            'blocks.*.appointment_categories' => ['nullable', 'array', 'required_if:blocks.*.block_type,reserved'],
            'blocks.*.appointment_categories.*' => [Rule::enum(AppointmentCategory::class)],
            'blocks.*.label' => ['nullable', 'string', 'max:50'],
            'blocks.*.can_agent_book' => ['boolean'],
            'blocks.*.can_patient_book' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'blocks.required' => 'Add the hours this provider works.',
            'blocks.*.end_time.after' => 'Ends before it starts.',
            'blocks.*.appointment_categories.required_if' => 'Choose what this time is reserved for.',
            'ends_on.after_or_equal' => 'The end date is before the start date.',
        ];
    }

    /**
     * The provider works at the location; blocks of a day don't overlap, here or in another of the
     * provider's templates in force on the same dates (at any location: one person, one place).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $provider = Provider::firstWhere('ulid', $this->input('provider'));
            if (! $provider->locations()->where('locations.ulid', $this->input('location'))->exists()) {
                $validator->errors()->add('location', "{$provider->first_name} {$provider->last_name} doesn't work at this location. Add it on the Providers page first.");

                return;
            }

            foreach ($this->clashes($this->blocks()) as $index) {
                $validator->errors()->add("blocks.{$index}.start_time", 'Overlaps other hours on this day.');
            }

            $template = $this->route('scheduleTemplate');
            $others = ScheduleTemplate::query()
                ->with('location', 'blocks')
                ->where('provider_id', $provider->id)
                ->when($template instanceof ScheduleTemplate, fn ($q) => $q->whereKeyNot($template->id))
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $this->input('starts_on')))
                ->when($this->input('ends_on'), fn ($q, string $endsOn) => $q->where('starts_on', '<=', $endsOn))
                ->get();

            foreach ($others as $other) {
                $theirs = $other->blocks->map(fn (ScheduleTemplateBlock $block) => [
                    'day_of_week' => $block->day_of_week,
                    'start_time' => substr($block->start_time, 0, 5),
                    'end_time' => substr($block->end_time, 0, 5),
                ]);
                foreach ($this->blocks() as $index => $block) {
                    if ($theirs->contains(fn (array $their) => self::overlap($block, $their))) {
                        $validator->errors()->add("blocks.{$index}.start_time", "Overlaps {$other->name} at {$other->location->name}.");
                    }
                }
            }
        }];
    }

    /** @return array<string, mixed> schedule_templates columns */
    public function templateAttributes(): array
    {
        return [
            'provider_id' => Provider::where('ulid', $this->input('provider'))->value('id'),
            'location_id' => Location::where('ulid', $this->input('location'))->value('id'),
            ...$this->safe()->only(['name', 'starts_on', 'ends_on', 'repeat_every_weeks']),
        ];
    }

    /** @return Collection<int, array<string, mixed>> the blocks as typed, one array each */
    public function blocks(): Collection
    {
        return collect($this->input('blocks'))->map(fn (array $block) => [
            'day_of_week' => (int) $block['day_of_week'],
            'start_time' => $block['start_time'],
            'end_time' => $block['end_time'],
            'block_type' => $block['block_type'],
            'appointment_categories' => $block['block_type'] === BlockType::Reserved->value ? array_values($block['appointment_categories'] ?? []) : null,
            'label' => $block['label'] ?? null,
            'can_agent_book' => filter_var($block['can_agent_book'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'can_patient_book' => filter_var($block['can_patient_book'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ]);
    }

    /**
     * Indexes of blocks that overlap another block of the same list.
     *
     * @param  Collection<int, array<string, mixed>>  $blocks
     * @return list<int>
     */
    private function clashes(Collection $blocks): array
    {
        return $blocks
            ->filter(fn (array $block, int $index) => $blocks->contains(fn (array $other, int $otherIndex) => $otherIndex !== $index && self::overlap($block, $other)))
            ->keys()
            ->all();
    }

    /** Same weekday and the times cross (touching ends don't count: 12:00–13:00 then 13:00–17:00 is fine). */
    private static function overlap(array $a, array $b): bool
    {
        return $a['day_of_week'] === $b['day_of_week'] && $a['start_time'] < $b['end_time'] && $b['start_time'] < $a['end_time'];
    }
}
