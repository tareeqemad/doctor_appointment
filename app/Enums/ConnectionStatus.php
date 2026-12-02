<?php

namespace App\Enums;

use App\Contracts\HasBadge;

/** Whether a clinic's own account at a provider sends for it (Settings → Connected accounts: texting, email). */
enum ConnectionStatus: string implements HasBadge
{
    /** Connected, not turned on yet: a test and the BAA first. */
    case Off = 'off';

    case On = 'on';

    /** The provider stopped sending (balance, suspended, a changed password or token): nothing goes from it meanwhile. */
    case Paused = 'paused';

    public function label(): string
    {
        return match ($this) {
            self::Off => 'Not on yet',
            self::On => 'On',
            self::Paused => 'Paused',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Off => 'secondary',
            self::On => 'success',
            self::Paused => 'danger',
        };
    }
}
