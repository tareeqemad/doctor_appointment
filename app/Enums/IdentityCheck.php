<?php

namespace App\Enums;

/**
 * How sure the clinic wants to be of a caller before Pulse shows or changes their visits
 * (Organization setting 'identity_check'). Name and date of birth identify a caller but can be
 * bought from a data breach; a code texted to the phone on their chart proves they hold it.
 */
enum IdentityCheck: string
{
    case NameAndBirthDate = 'name_and_dob';
    case CodeWhenRisky = 'code_when_risky';
    case CodeAlways = 'code_always';

    public function label(): string
    {
        return match ($this) {
            self::NameAndBirthDate => 'Name and birth date only',
            self::CodeWhenRisky => 'A texted code if something looks off',
            self::CodeAlways => 'A texted code every time',
        };
    }

    /** Whether a caller with these risk signals must also enter a code before seeing or changing visits. */
    public function needsCode(bool $risky): bool
    {
        return match ($this) {
            self::NameAndBirthDate => false,
            self::CodeWhenRisky => $risky,
            self::CodeAlways => true,
        };
    }
}
