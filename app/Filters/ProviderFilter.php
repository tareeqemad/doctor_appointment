<?php

namespace App\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Filters of Providers. */
final class ProviderFilter extends QueryFilter
{
    /** Options of the "Status" filter (value → label). */
    public const STATUSES = [
        'active' => 'Active',
        'inactive' => 'Inactive',
    ];

    public static function sessionKey(): string
    {
        return 'filters.providers';
    }

    public static function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'size:26'],
            'discipline' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', Rule::in(array_keys(self::STATUSES))],
        ];
    }

    /** First or last name, or the NPI. */
    protected function search(Builder $query, string $value): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereLike('first_name', "%{$value}%")
            ->orWhereLike('last_name', "%{$value}%")
            ->orWhereRaw("first_name || ' ' || last_name ILIKE ?", ["%{$value}%"])
            ->orWhere('npi', $value));
    }

    protected function location(Builder $query, string $value): void
    {
        $query->whereHas('locations', fn (Builder $locations) => $locations->where('locations.ulid', $value));
    }

    protected function discipline(Builder $query, string $value): void
    {
        $query->where('discipline', $value);
    }

    protected function status(Builder $query, string $value): void
    {
        $query->where('is_active', $value === 'active');
    }
}
