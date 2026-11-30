<?php

namespace App\Enums;

use App\Contracts\HasBadge;

/**
 * trialing ──► active ◄──► past_due
 *    │            │  ▲
 *    │            ▼  │
 *    │          paused
 *    └──────────► canceled  (from any status)
 */
enum SubscriptionStatus: string implements HasBadge
{
    case Trialing = 'trialing';
    case Active = 'active';
    case PastDue = 'past_due';    // a payment failed; the clinic keeps working while it is retried
    case Paused = 'paused';
    case Canceled = 'canceled';

    public function label(): string
    {
        return match ($this) {
            self::Trialing => 'Trial',
            self::Active => 'Active',
            self::PastDue => 'Past due',
            self::Paused => 'Paused',
            self::Canceled => 'Canceled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Trialing => 'info',
            self::Active => 'success',
            self::PastDue => 'danger',
            self::Paused => 'warning',
            self::Canceled => 'secondary',
        };
    }

    /** Statuses that bring in monthly revenue. */
    public static function paying(): array
    {
        return [self::Active, self::PastDue];
    }
}
