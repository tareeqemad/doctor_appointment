<?php

namespace App\Enums;

enum HandoffMode: string
{
    case WarmTransfer = 'warm_transfer';
    case OnCallTransfer = 'on_call_transfer';
    case Callback = 'callback';
    case NextBusinessDay = 'next_business_day';
}
