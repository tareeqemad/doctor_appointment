<?php

namespace App\Enums;

/** One person in one session (appointment_attendees): expected, came, didn't, or the session was called off. */
enum Attendance: string
{
    case Expected = 'expected';
    case Attended = 'attended';
    case Absent = 'absent';
    case Cancelled = 'cancelled';   // the session was cancelled or expired

    public function label(): string
    {
        return match ($this) {
            self::Expected => 'Expected',
            self::Attended => 'Came',
            self::Absent => "Didn't come",
            self::Cancelled => 'Cancelled',
        };
    }
}
