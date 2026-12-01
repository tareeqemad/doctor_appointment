<?php

namespace App\Support;

/**
 * National Provider Identifier: 10 digits, the last a Luhn check digit computed with the
 * "80840" prefix (CMS). Catches a mistyped or swapped digit before it reaches a claim.
 */
final class Npi
{
    public static function isValid(string $npi): bool
    {
        return preg_match('/^\d{10}$/', $npi) === 1 && self::checkDigit(substr($npi, 0, 9)) === (int) $npi[9];
    }

    /** A valid NPI from its first 9 digits (demo data and factories). */
    public static function complete(string $firstNine): string
    {
        return $firstNine.self::checkDigit($firstNine);
    }

    private static function checkDigit(string $firstNine): int
    {
        $sum = 24; // the "80840" prefix, already Luhn-summed
        foreach (array_reverse(str_split($firstNine)) as $index => $digit) {
            $value = (int) $digit * ($index % 2 === 0 ? 2 : 1);
            $sum += intdiv($value, 10) + $value % 10;
        }

        return (10 - $sum % 10) % 10;
    }
}
