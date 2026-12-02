<?php

namespace App\Enums;

use App\Contracts\HasBadge;

/** A form sent to someone: waiting, begun, done (sealed), or taken back by the clinic. */
enum PatientFormStatus: string implements HasBadge
{
    case Sent = 'sent';
    case Started = 'started';
    case Completed = 'completed';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Waiting',
            self::Started => 'Started',
            self::Completed => 'Done',
            self::Withdrawn => 'Withdrawn',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Sent => 'warning',
            self::Started => 'info',
            self::Completed => 'success',
            self::Withdrawn => 'secondary',
        };
    }

    /** Still to fill in. */
    public function isOpen(): bool
    {
        return $this === self::Sent || $this === self::Started;
    }

    /** @return list<self> */
    public static function open(): array
    {
        return [self::Sent, self::Started];
    }
}
