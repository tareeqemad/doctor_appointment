<?php

namespace App\Enums;

/** Sex assigned at birth (USCDI). Gender identity is stored separately. */
enum SexAtBirth: string
{
    case Female = 'female';
    case Male = 'male';
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::Female => 'Female',
            self::Male => 'Male',
            self::Unknown => 'Unknown',
        };
    }

    /** Short form for dense tables: F / M / U. */
    public function short(): string
    {
        return strtoupper($this->value[0]);
    }
}
