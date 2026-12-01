<?php

namespace App\Enums;

/** How an appointment type may be booked. */
enum AllowedVisitMode: string
{
    case InPerson = 'in_person';
    case Telehealth = 'telehealth';
    case Either = 'either';

    public function label(): string
    {
        return match ($this) {
            self::InPerson => 'In person',
            self::Telehealth => 'Telehealth',
            self::Either => 'In person or telehealth',
        };
    }
}
