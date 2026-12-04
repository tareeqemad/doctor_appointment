<?php

namespace App\Enums;

use App\Contracts\HasBadge;

/** A client's way into the portal for one chart: invited, in use, or turned off by the clinic. */
enum GrantStatus: string implements HasBadge
{
    case Invited = 'invited';
    case Active = 'active';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Invited => 'Invited',
            self::Active => 'Active',
            self::Revoked => 'Turned off',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Invited => 'warning',
            self::Active => 'success',
            self::Revoked => 'secondary',
        };
    }
}
