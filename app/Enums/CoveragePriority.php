<?php

namespace App\Enums;

/** Order in which insurance policies pay. */
enum CoveragePriority: string
{
    case Primary = 'primary';
    case Secondary = 'secondary';
    case Tertiary = 'tertiary';
}
