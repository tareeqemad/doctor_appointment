<?php

namespace App\Support;

/**
 * What the North American numbering plan says about a +1 number, without paying for a carrier
 * lookup: whether it can be a person's phone to text. An area code and exchange never start with 0
 * or 1, N11 codes are services (411, 911), 8XX are toll-free and 900/976 are premium: a code texted
 * to those is either undeliverable or the kind of number used to run up a clinic's texting bill.
 */
final class UsPhone
{
    /** Toll-free and premium area codes: never a patient's mobile. */
    private const NOT_PERSONAL = ['800', '833', '844', '855', '866', '877', '888', '900', '976'];

    /** @param  string  $e164  +1 and 10 digits */
    public static function canBePersonal(string $e164): bool
    {
        if (! preg_match('/^\+1([2-9]\d{2})([2-9]\d{2})\d{4}$/', $e164, $parts)) {
            return false;
        }
        [, $area, $exchange] = $parts;

        return ! in_array($area, self::NOT_PERSONAL, true)
            && ! preg_match('/^[2-9]11$/', $area)
            && ! preg_match('/^[2-9]11$/', $exchange);
    }
}
