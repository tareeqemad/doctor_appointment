<?php

namespace App\Enums;

/** A session's reminder: still to go, sent (to each person expected then), or skipped (the session was off by then). */
enum ReminderStatus: string
{
    case Scheduled = 'scheduled';
    case Sent = 'sent';
    case Skipped = 'skipped';
}
