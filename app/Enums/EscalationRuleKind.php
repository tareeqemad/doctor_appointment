<?php

namespace App\Enums;

enum EscalationRuleKind: string
{
    case RedFlag = 'red_flag';
    case NeverAutomate = 'never_automate';
    case NeedsApproval = 'needs_approval';
}
