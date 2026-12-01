<?php

namespace App\Enums;

/** How a block of a schedule template can be booked. */
enum BlockType: string
{
    case Open = 'open';
    case Reserved = 'reserved';
    case SameDayHold = 'same_day_hold';
    case NonBookable = 'non_bookable';
}
