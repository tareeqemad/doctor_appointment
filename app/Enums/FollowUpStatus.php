<?php

namespace App\Enums;

/** Life of a "come back in N months" request. */
enum FollowUpStatus: string
{
    case Open = 'open';
    case Contacted = 'contacted';
    case Scheduled = 'scheduled';
    case Completed = 'completed';
    case Declined = 'declined';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
}
