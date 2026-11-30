<?php

namespace App\Enums;

enum SchedulingRuleType: string
{
    case MaxPerPeriod = 'max_per_period';
    case OnlyBetween = 'only_between';
    case NotAfter = 'not_after';
    case MinGap = 'min_gap';
}
