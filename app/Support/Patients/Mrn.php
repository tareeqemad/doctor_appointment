<?php

namespace App\Support\Patients;

use App\Models\Patient;
use Illuminate\Support\Facades\DB;

/** The clinic's chart numbers: MRN-000123, one more than its highest (unique per clinic in the database). */
final class Mrn
{
    /** The current clinic's highest number so far. */
    public static function highest(): int
    {
        return (int) Patient::withTrashed()->where('mrn', '~', '^MRN-[0-9]+$')->max(DB::raw('CAST(substr(mrn, 5) AS integer)'));
    }

    public static function format(int $number): string
    {
        return 'MRN-'.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
    }

    public static function next(): string
    {
        return self::format(self::highest() + 1);
    }
}
