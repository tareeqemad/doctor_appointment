<?php

namespace App\Enums;

enum TaskStatus: string
{
    case Open = 'open';
    case Claimed = 'claimed';
    case Waiting = 'waiting';
    case Done = 'done';
    case Cancelled = 'cancelled';
}
