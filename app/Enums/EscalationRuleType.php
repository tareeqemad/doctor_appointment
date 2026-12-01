<?php

namespace App\Enums;

enum EscalationRuleType: string
{
    case RedFlag = 'red_flag';
    case NeverAutomate = 'never_automate';
    case NeedsApproval = 'needs_approval';
}
