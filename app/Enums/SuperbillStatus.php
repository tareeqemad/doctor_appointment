<?php

namespace App\Enums;

use App\Contracts\HasBadge;

/** A superbill is issued once; a wrong one is voided (its sessions are then free for a new one). */
enum SuperbillStatus: string implements HasBadge
{
    case Issued = 'issued';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::Issued => 'Issued',
            self::Voided => 'Voided',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Issued => 'success',
            self::Voided => 'secondary',
        };
    }
}
