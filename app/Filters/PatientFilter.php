<?php

namespace App\Filters;

use App\Enums\PatientStatus;
use App\Support\BlindIndex;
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

    /**
     * Name, MRN or phone. Every word must match, so "jane smi" finds Jane Smith.
     * Phone numbers are encrypted, so a phone search matches the full number only (blind index).
     */
    protected function search(Builder $query, string $value): void
    {
        if (self::looksLikePhoneNumber($value)) {
            $query->whereHas('phones', fn (Builder $q) => $q->where('number_hash', BlindIndex::phone($value)));

            return;
        }

        foreach (preg_split('/\s+/', trim($value)) as $word) {
            $query->where(fn (Builder $q) => $q
                ->whereLike('first_name', "%{$word}%")
                ->orWhereLike('last_name', "%{$word}%")
                ->orWhereLike('preferred_name', "%{$word}%")
                ->orWhereLike('mrn', "%{$word}%"));
        }
    }

    private static function looksLikePhoneNumber(string $value): bool
    {
        return preg_match('/^[\d\s().+-]+$/', $value) === 1
            && strlen(preg_replace('/\D+/', '', $value) ?? '') >= 10;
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
