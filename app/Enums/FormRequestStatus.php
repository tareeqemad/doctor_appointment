<?php

namespace App\Enums;

enum FormRequestStatus: string
{
    case Sent = 'sent';
    case Started = 'started';
    case Completed = 'completed';
    case Expired = 'expired';
}
