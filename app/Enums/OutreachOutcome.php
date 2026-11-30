<?php

namespace App\Enums;

enum OutreachOutcome: string
{
    case Reached = 'reached';
    case NoAnswer = 'no_answer';
    case LeftMessage = 'left_message';
    case Declined = 'declined';
    case Booked = 'booked';
}
