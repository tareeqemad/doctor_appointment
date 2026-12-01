<?php

namespace App\Filters;

use App\Enums\AppointmentCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Filters of Settings → Visit types. */
final class AppointmentTypeFilter extends QueryFilter
{
    /** Options of the "Status" filter (value → label). */
    public const STATUSES = [
        'active' => 'Offered',
        'inactive' => 'Retired',
    ];

    public static function sessionKey(): string
    {
        return 'filters.visit_types';
    }

    public static function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::enum(AppointmentCategory::class)],
            'status' => ['nullable', Rule::in(array_keys(self::STATUSES))],
        ];
    }

    protected function search(Builder $query, string $value): void
    {
        $query->where(fn (Builder $q) => $q->whereLike('name', "%{$value}%")->orWhereLike('code', "%{$value}%"));
    }

    protected function category(Builder $query, string $value): void
    {
        $query->where('category', $value);
    }

    protected function status(Builder $query, string $value): void
    {
        $query->where('is_active', $value === 'active');
    }
}
