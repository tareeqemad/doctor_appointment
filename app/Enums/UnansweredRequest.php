<?php

namespace App\Enums;

/** What happens to a visit request no one answered within the clinic's approval window. */
enum UnansweredRequest: string
{
    case OfferTimes = 'offer_times';
    case Decline = 'decline';
    case Approve = 'approve';

    public function label(): string
    {
        return match ($this) {
            self::OfferTimes => 'Text them other times to pick',
            self::Decline => 'Decline, text them to call',
            self::Approve => 'Approve returning patients, text others times',
        };
    }
}
