<?php

namespace App\Enums;

use App\Contracts\HasBadge;

/** What Stripe answered when a client's saved card was charged. */
enum PatientPaymentStatus: string implements HasBadge
{
    case Succeeded = 'succeeded';

    /** Accepted, not settled yet (some banks take a moment). */
    case Processing = 'processing';

    case Failed = 'failed';

    /** The bank wants the client to approve it themselves (3-D Secure): ask them to pay another way. */
    case NeedsClient = 'needs_client';

    public function label(): string
    {
        return match ($this) {
            self::Succeeded => 'Paid',
            self::Processing => 'Processing',
            self::Failed => 'Declined',
            self::NeedsClient => 'Needs the client',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Succeeded => 'success',
            self::Processing => 'info',
            self::Failed => 'danger',
            self::NeedsClient => 'warning',
        };
    }
}
