<?php

namespace App\Enums;

/** One person in one session: still to come, came, or didn't (appointment_attendees). */
enum Attendance: string
{
    case Expected = 'expected';
    case Attended = 'attended';
    case Absent = 'absent';

    public function label(): string
    {
        return match ($this) {
            self::Expected => 'Expected',
            self::Attended => 'Came',
            self::Absent => "Didn't come",
        };
    }
}
