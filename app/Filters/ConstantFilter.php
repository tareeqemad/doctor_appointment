<?php

namespace App\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Filters of Settings → Lookup lists. Values are those of the current organization. */
final class ConstantFilter extends QueryFilter
{
    /** Options of the "Values" filter (value → label). */
    public const STATES = [
        'turned_off' => 'Has turned-off values',
        'empty' => 'No active values',
    ];

    public static function sessionKey(): string
    {
        return 'filters.constants';
    }

    public static function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', Rule::in(array_keys(self::STATES))],
        ];
    }

    /** List name or code, or the name of one of its values. */
    protected function search(Builder $query, string $value): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereLike('name', "%{$value}%")
            ->orWhereLike('code', "%{$value}%")
            ->orWhereHas('details', fn (Builder $details) => $details
                ->where('organization_id', tenant_id())
                ->whereLike('name', "%{$value}%")));
    }

    protected function state(Builder $query, string $value): void
    {
        $tenantDetails = fn (bool $isActive) => fn (Builder $details) => $details
            ->where('organization_id', tenant_id())
            ->where('is_active', $isActive);

        match ($value) {
            'turned_off' => $query->whereHas('details', $tenantDetails(false)),
            'empty' => $query->whereDoesntHave('details', $tenantDetails(true)),
        };
    }
}
