<?php

namespace App\Support;

use RuntimeException;

/**
 * Keyed hash used to search encrypted columns by exact value (e.g. patient_phones.number_hash).
 *
 *  - Its own key (BLIND_INDEX_KEY), not APP_KEY: rotating the encryption key must not break look-ups.
 *  - A different key per organization, so the same phone number in two clinics gives two different
 *    hashes and can't be used to link records across clinics.
 *
 * Changing BLIND_INDEX_KEY means recomputing every *_hash column.
 * The value is normalized first so "(555) 010-1234" and "+15550101234" match.
 */
class BlindIndex
{
    public static function phone(string $number, ?int $organizationId = null): string
    {
        return self::hash(self::normalizePhone($number), $organizationId);
    }

    public static function email(string $email, ?int $organizationId = null): string
    {
        return self::hash(mb_strtolower(trim($email)), $organizationId);
    }

    public static function value(string $value, ?int $organizationId = null): string
    {
        return self::hash(mb_strtoupper(trim($value)), $organizationId);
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

    private static function hash(string $normalized, ?int $organizationId): string
    {
        $organizationId ??= tenant_id() ?? throw new RuntimeException('A blind index needs an organization.');
        $key = (string) config('app.blind_index_key') ?: throw new RuntimeException('BLIND_INDEX_KEY is not set.');

        return hash_hmac('sha256', $normalized, hash_hmac('sha256', (string) $organizationId, $key, true));
    }
}
