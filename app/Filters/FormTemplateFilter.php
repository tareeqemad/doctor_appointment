<?php

namespace App\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Filters of Settings → Forms. */
final class FormTemplateFilter extends QueryFilter
{
    /** Options of the "Status" filter (value → label). */
    public const STATUSES = [
        'active' => 'In use',
        'inactive' => 'Retired',
    ];

    public static function sessionKey(): string
    {
        return 'filters.forms';
    }

    public static function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(self::STATUSES))],
        ];
    }

    protected function search(Builder $query, string $value): void
    {
        $query->whereLike('name', "%{$value}%");
    }

    protected function status(Builder $query, string $value): void
    {
        $query->where('is_active', $value === 'active');
    }
}
