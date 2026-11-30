<?php

namespace App\Enums;

enum RulePeriod: string
{
    case Session = 'session';
    case Day = 'day';
    case Week = 'week';
}
