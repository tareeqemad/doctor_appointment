<?php

namespace App\Enums;

enum EscalationAction: string
{
    case StopAnd911 = 'stop_and_911';
    case WarmTransfer = 'warm_transfer';
    case Callback = 'callback';
    case RequestApproval = 'request_approval';

    public function label(): string
    {
        return match ($this) {
            self::StopAnd911 => 'Stop, read the script, point to 988/911',
            self::WarmTransfer => 'Transfer to a person',
            self::Callback => 'Callback from the clinic',
            self::RequestApproval => 'Ask staff to approve',
        };
    }
}
