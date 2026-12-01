<?php

namespace App\Filters;

use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Filters of Platform → Clinics. */
final class ClinicFilter extends QueryFilter
{
    /** "Suspended" is the clinic being turned off, whatever its subscription says. */
    public const SUSPENDED = 'suspended';

    public static function sessionKey(): string
    {
        return 'filters.platform.clinics';
    }

    public static function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([...array_column(SubscriptionStatus::cases(), 'value'), self::SUSPENDED])],
            'plan' => ['nullable', 'integer'],
        ];
    }

    /** @return list<array{value: string, label: string}> options of the status filter */
    public static function statusOptions(): array
    {
        return [...enum_options(SubscriptionStatus::class), ['value' => self::SUSPENDED, 'label' => 'Suspended']];
    }

    protected function search(Builder $query, string $value): void
    {
        $query->where(fn (Builder $q) => $q->whereLike('name', "%{$value}%")->orWhereLike('legal_name', "%{$value}%"));
    }

    protected function status(Builder $query, string $value): void
    {
        if ($value === self::SUSPENDED) {
            $query->where('is_active', false);

            return;
        }

        // Cancelled: no current subscription left. Any other status: the current subscription's.
        $value === SubscriptionStatus::Cancelled->value
            ? $query->whereHas('subscriptions')->whereDoesntHave('currentSubscription')
            : $query->whereHas('currentSubscription', fn (Builder $q) => $q->where('status', $value));
    }

    protected function plan(Builder $query, int|string $value): void
    {
        $query->whereHas('currentSubscription', fn (Builder $q) => $q->where('plan_id', $value));
    }
}
