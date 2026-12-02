<?php

namespace App\Enums;

use App\Contracts\HasBadge;

/** How one part of the system is (the scheduler, the queue worker, …): fine, worth a look, or not working. */
enum CheckState: string implements HasBadge
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Down = 'down';

    public function label(): string
    {
        return match ($this) {
            self::Ok => 'Working',
            self::Warning => 'Worth a look',
            self::Down => 'Not working',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Ok => 'success',
            self::Warning => 'warning',
            self::Down => 'danger',
        };
    }

    /** The worst of these: what the whole system is. */
    public static function worst(self ...$states): self
    {
        return collect([self::Down, self::Warning])->first(fn (self $state) => in_array($state, $states, true)) ?? self::Ok;
    }
}
