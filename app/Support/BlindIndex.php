<?php

namespace App\Support;

/**
 * Keyed hash used to search encrypted columns by exact value (e.g. patient_phones.number_hash).
 *
 * The value is normalized first so "(555) 010-1234" and "+15550101234" match.
 */
class BlindIndex
{
    public static function phone(string $number): string
    {
        return self::hash(self::normalizePhone($number));
    }

    public static function email(string $email): string
    {
        return self::hash(mb_strtolower(trim($email)));
    }

    public static function value(string $value): string
    {
        return self::hash(mb_strtoupper(trim($value)));
    }

    /** US numbers to E.164: 10 digits get +1, 11 digits starting with 1 get +. */
    public static function normalizePhone(string $number): string
    {
        $digits = preg_replace('/\D+/', '', $number) ?? '';

        return match (true) {
            strlen($digits) === 10 => '+1'.$digits,
            strlen($digits) === 11 && str_starts_with($digits, '1') => '+'.$digits,
            default => '+'.$digits,
        };
    }

    private static function hash(string $normalized): string
    {
        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }
}
