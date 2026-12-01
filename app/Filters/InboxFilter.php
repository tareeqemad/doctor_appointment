<?php

namespace App\Filters;

use App\Enums\HandoffReason;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Filters of the Inbox's task tabs (requests use the search only). */
final class InboxFilter extends QueryFilter
{
    /** Options of the "Assigned" filter (value → label). */
    public const ASSIGNED = [
        'me' => 'Claimed by me',
        'unclaimed' => 'Not claimed',
    ];

    public static function sessionKey(): string
    {
        return 'filters.inbox';
    }

    public static function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'reason' => ['nullable', Rule::enum(HandoffReason::class)],
            'assigned' => ['nullable', Rule::in(array_keys(self::ASSIGNED))],
        ];
    }

    /** The task's words (they hold the callback number) or the patient's name. */
    protected function search(Builder $query, string $value): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereLike('title', "%{$value}%")
            ->orWhereHas('patient', fn (Builder $patient) => $patient->whereLike('first_name', "%{$value}%")->orWhereLike('last_name', "%{$value}%")));
    }

    protected function reason(Builder $query, string $value): void
    {
        $query->whereHas('agentHandoff', fn (Builder $handoff) => $handoff->where('reason_code', $value));
    }

    protected function assigned(Builder $query, string $value): void
    {
        $value === 'me' ? $query->where('claimed_by_user_id', auth()->id()) : $query->whereNull('claimed_by_user_id');
    }
}
