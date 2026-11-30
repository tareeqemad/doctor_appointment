<?php

namespace App\Enums;

enum ConversationOutcome: string
{
    case Booked = 'booked';
    case Rescheduled = 'rescheduled';
    case Cancelled = 'cancelled';
    case Answered = 'answered';
    case HandedOff = 'handed_off';
    case Abandoned = 'abandoned';
}
