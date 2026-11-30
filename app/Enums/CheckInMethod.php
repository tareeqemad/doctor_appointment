<?php

namespace App\Enums;

enum CheckInMethod: string
{
    case FrontDesk = 'front_desk';
    case SmsKeyword = 'sms_keyword';
    case Link = 'link';
    case Kiosk = 'kiosk';
}
