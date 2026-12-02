<?php

namespace App\Enums;

use App\Models\Location;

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

    /** Where the visit happens, as staff say it: "Telehealth" or the location. */
    public function place(Location $location): string
    {
        return $this === self::Telehealth ? $this->label() : $location->name;
    }

    /** Where the visit happens, in a patient's words: staff say Telehealth, a patient reads "Video visit". */
    public function placeForPatients(Location $location): string
    {
        return $this === self::Telehealth ? 'Video visit' : $location->name;
    }
}
