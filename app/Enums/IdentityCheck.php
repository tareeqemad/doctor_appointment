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

    /** How much it asks of callers: lowering it lowers protection (Settings asks to confirm). */
    public function strength(): int
    {
        return match ($this) {
            self::NameAndBirthDate => 1,
            self::CodeWhenRisky => 2,
            self::CodeAlways => 3,
        };
    }

    /** What callers go through, for the settings page. */
    public function description(): string
    {
        return match ($this) {
            self::NameAndBirthDate => 'Callers who give the right name and date of birth can hear and change their visits. Quickest, but anyone with leaked details can too.',
            self::CodeWhenRisky => 'Most callers just give their name and date of birth. If the call looks off (another number, unconfirmed caller ID, the number used for someone else) they also read back a code texted to the phone on their chart.',
            self::CodeAlways => 'Every caller also reads back a code texted to the phone on their chart. Safest, one more step for everyone.',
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
