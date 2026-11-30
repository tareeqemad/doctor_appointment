<?php

namespace App\Enums;

enum TaskEventType: string
{
    case Created = 'created';
    case Assigned = 'assigned';
    case Claimed = 'claimed';
    case Reassigned = 'reassigned';
    case Commented = 'commented';
    case StatusChanged = 'status_changed';
    case Escalated = 'escalated';
}
