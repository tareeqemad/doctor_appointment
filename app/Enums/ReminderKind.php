<?php

namespace App\Enums;

/** The reminders a session gets: ahead of it (Settings → Client texts), and for a video session, minutes before, to join. */
enum ReminderKind: string
{
    /** The clinic's reminder_hours before, within its hours where the client is. */
    case Ahead = 'ahead';

    /** A video session, JOIN_MINUTES before: the link to join, when they need it. */
    case Join = 'join';

    public const JOIN_MINUTES = 10;
}
