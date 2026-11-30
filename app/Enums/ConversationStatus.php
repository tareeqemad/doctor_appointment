<?php

namespace App\Enums;

enum ConversationStatus: string
{
    case Active = 'active';
    case Ended = 'ended';
    case HandedOff = 'handed_off';
}
