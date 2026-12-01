<?php

namespace App\Enums;

/** How a booked appointment happens. */
enum VisitMode: string
{
    case InPerson = 'in_person';
    case Telehealth = 'telehealth';

    public function label(): string
    {
        return match ($this) {
            self::InPerson => 'In person',
            self::Telehealth => 'Telehealth',
        };
    }
}
