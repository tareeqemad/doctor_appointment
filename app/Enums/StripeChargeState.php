<?php

namespace App\Enums;

use App\Contracts\HasBadge;

/** Where a charge in the clinic's Stripe account stands now: paid, given back, disputed, or never paid. */
enum StripeChargeState: string implements HasBadge
{
    case Paid = 'paid';

    case PartlyRefunded = 'partly_refunded';

    case Refunded = 'refunded';

    /** The client asked their bank to take it back: the clinic answers in Stripe. */
    case Disputed = 'disputed';

    case Pending = 'pending';

    case Failed = 'failed';

    /**
     * @param  array{amount_cents: int, refunded_cents: int, status: string, disputed: bool}  $charge  as StripeClient::charges() gives it
     */
    public static function of(array $charge): self
    {
        return match (true) {
            $charge['disputed'] => self::Disputed,
            $charge['status'] === 'failed' => self::Failed,
            $charge['status'] === 'pending' => self::Pending,
            $charge['refunded_cents'] >= $charge['amount_cents'] && $charge['amount_cents'] > 0 => self::Refunded,
            $charge['refunded_cents'] > 0 => self::PartlyRefunded,
            default => self::Paid,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Paid => 'Paid',
            self::PartlyRefunded => 'Partly refunded',
            self::Refunded => 'Refunded',
            self::Disputed => 'Disputed',
            self::Pending => 'Pending',
            self::Failed => 'Declined',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Paid => 'success',
            self::PartlyRefunded, self::Refunded => 'secondary',
            self::Disputed => 'warning',
            self::Pending => 'info',
            self::Failed => 'danger',
        };
    }
}
