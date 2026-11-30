<?php

namespace App\Enums;

enum EscalationAction: string
{
    case StopAnd911 = 'stop_and_911';
    case WarmTransfer = 'warm_transfer';
    case Callback = 'callback';
    case RequestApproval = 'request_approval';
}
