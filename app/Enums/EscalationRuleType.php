<?php

namespace App\Enums;

enum EscalationRuleType: string
{
    case RedFlag = 'red_flag';
    case NeverAutomate = 'never_automate';
    case NeedsApproval = 'needs_approval';

    public function label(): string
    {
        return match ($this) {
            self::RedFlag => 'Crisis or emergency',
            self::NeverAutomate => 'Pulse never handles',
            self::NeedsApproval => 'Needs staff approval',
        };
    }
}
