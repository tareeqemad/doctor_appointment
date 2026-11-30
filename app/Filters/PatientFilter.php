<?php

namespace App\Filters;

use App\Enums\PatientStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

final class PatientFilter extends QueryFilter
{
    public static function sessionKey(): string
    {
        return 'filters.patients';
    }

    public static function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'status' => ['nullable', Rule::enum(PatientStatus::class)],
        ];
    }

    /** Name, MRN or phone. Every word must match, so "jane smi" finds Jane Smith. */
    protected function search(Builder $query, string $value): void
    {
        foreach (preg_split('/\s+/', trim($value)) as $word) {
            $query->where(fn (Builder $q) => $q
                ->whereLike('first_name', "%{$word}%")
                ->orWhereLike('last_name', "%{$word}%")
                ->orWhereLike('preferred_name', "%{$word}%")
                ->orWhereLike('mrn', "%{$word}%")
                ->orWhereLike('phone', "%{$word}%"));
        }
    }

    protected function dateOfBirth(Builder $query, string $value): void
    {
        $query->whereDate('date_of_birth', $value);
    }

    protected function status(Builder $query, string $value): void
    {
        $query->where('status', $value);
    }
}
