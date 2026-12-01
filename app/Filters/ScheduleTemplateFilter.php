<?php

namespace App\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Filters of Schedules. */
final class ScheduleTemplateFilter extends QueryFilter
{
    /** Options of the "When" filter (value → label): where today falls in the template's dates. */
    public const PERIODS = [
        'current' => 'In use now',
        'upcoming' => 'Starts later',
        'ended' => 'Ended',
    ];

    public static function sessionKey(): string
    {
        return 'filters.schedules';
    }

    public static function rules(): array
    {
        return [
            'provider' => ['nullable', 'string', 'size:26'],
            'location' => ['nullable', 'string', 'size:26'],
            'period' => ['nullable', Rule::in(array_keys(self::PERIODS))],
        ];
    }

    protected function provider(Builder $query, string $value): void
    {
        $query->whereHas('provider', fn (Builder $q) => $q->where('ulid', $value));
    }

    protected function location(Builder $query, string $value): void
    {
        $query->whereHas('location', fn (Builder $q) => $q->where('ulid', $value));
    }

    protected function period(Builder $query, string $value): void
    {
        $today = today()->toDateString();

        match ($value) {
            'current' => $query->where('starts_on', '<=', $today)->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today)),
            'upcoming' => $query->where('starts_on', '>', $today),
            'ended' => $query->where('ends_on', '<', $today),
        };
    }
}
