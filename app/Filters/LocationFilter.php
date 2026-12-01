<?php

namespace App\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Filters of Settings → Locations. */
final class LocationFilter extends QueryFilter
{
    /** Options of the "Status" filter (value → label). */
    public const STATUSES = [
        'active' => 'Open',
        'inactive' => 'Closed',
    ];

    public static function sessionKey(): string
    {
        return 'filters.locations';
    }

    public static function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(self::STATUSES))],
        ];
    }

    /** Name, city or ZIP code. */
    protected function search(Builder $query, string $value): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereLike('name', "%{$value}%")
            ->orWhereLike('city', "%{$value}%")
            ->orWhereLike('postal_code', "{$value}%"));
    }

    protected function status(Builder $query, string $value): void
    {
        $query->where('is_active', $value === 'active');
    }
}
