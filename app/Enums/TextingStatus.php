<?php

namespace App\Enums;

use App\Contracts\HasBadge;

/** Whether a clinic's texts go out (Settings → Texting): from its own provider account. */
enum TextingStatus: string implements HasBadge
{
    /** Connected, not turned on yet: a number, the BAA and a test text first. */
    case Off = 'off';

    case On = 'on';

    /** The provider stopped sending (balance, suspended, a changed token): messages go by email or a call meanwhile. */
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
