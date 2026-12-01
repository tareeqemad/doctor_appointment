<?php

namespace App\Enums;

/** A scheduling rule staff chose to break for one appointment. */
enum OverriddenRule: string
{
    case BlockType = 'block_type';
    case MaxPerPeriod = 'max_per_period';
    case MinNotice = 'min_notice';
    case Overbook = 'overbook';
    case PayerNotAccepted = 'payer_not_accepted';
}
