<?php

namespace App\Enums;

/** How a block of a schedule template can be booked. */
enum BlockType: string
{
    case Open = 'open';
    case Reserved = 'reserved';
    case SameDayHold = 'same_day_hold';
    case NonBookable = 'non_bookable';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Reserved => 'Reserved',
            self::SameDayHold => 'Same-day hold',
            self::NonBookable => 'Not bookable',
        };
    }
}
