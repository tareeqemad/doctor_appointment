<?php

namespace App\Enums;

/** How an appointment type may be booked. */
enum AllowedVisitMode: string
{
    case InPerson = 'in_person';
    case Telehealth = 'telehealth';
    case Either = 'either';

    /** How a session of this type is held: its one way, or (when it can be either) the one chosen; null when none was. */
    public function visitMode(?VisitMode $chosen): ?VisitMode
    {
        return match ($this) {
            self::InPerson => VisitMode::InPerson,
            self::Telehealth => VisitMode::Telehealth,
            self::Either => $chosen,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::InPerson => 'In person',
            self::Telehealth => 'Telehealth',
            self::Either => 'In person or telehealth',
        };
    }
}
