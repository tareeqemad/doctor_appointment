<?php

namespace App\Enums;

use App\Contracts\HasBadge;

enum PatientStatus: string implements HasBadge
{
    case Active = 'active';
    case Inactive = 'inactive';   // no longer seen at the clinic, record kept
    case Deceased = 'deceased';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Inactive => 'Inactive',
            self::Deceased => 'Deceased',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Inactive => 'warning',
            self::Deceased => 'secondary',
        };
    }
}
