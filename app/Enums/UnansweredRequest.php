<?php

namespace App\Enums;

/** What happens to a visit request no one answered within the clinic's approval window. */
enum UnansweredRequest: string
{
    case Decline = 'decline';
    case Approve = 'approve';

    public function label(): string
    {
        return match ($this) {
            self::Decline => 'Decline, text them to call',
            self::Approve => 'Approve it',
        };
    }
}
