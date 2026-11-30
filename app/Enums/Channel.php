<?php

namespace App\Enums;

/** How we talk to a patient. */
enum Channel: string
{
    case Voice = 'voice';
    case Sms = 'sms';
    case Email = 'email';
    case Web = 'web';
}
