<?php

namespace App\Support\Patients;

use App\Models\Patient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pairs of open charts that may be one person, for a person to look at (never merged on its own):
 * the same date of birth and the same last name (a typo in the first name, a nickname), or the same
 * date of birth and a phone number in common (a new last name). Pairs someone said are different
 * people are left out (patient_duplicate_dismissals). Joined on (organization_id, date_of_birth),
 * so it stays fast as charts grow.
 */
final class PossibleDuplicates
{
    /** How many pairs a page shows. */
    public const LIMIT = 50;

    /** @return Collection<int, array{0: Patient, 1: Patient, because: string}> the older chart first */
    public static function find(int $limit = self::LIMIT): Collection
    {
        $pairs = DB::table('patients as a')
            ->join('patients as b', fn ($join) => $join
                ->on('b.organization_id', '=', 'a.organization_id')
                ->on('b.date_of_birth', '=', 'a.date_of_birth')
                ->on('b.id', '>', 'a.id'))
            ->where('a.organization_id', tenant_id())
            ->whereNull('a.deleted_at')->whereNull('b.deleted_at')
            ->where(fn ($q) => $q
                ->whereRaw('lower(a.last_name) = lower(b.last_name)')
                ->orWhereExists(fn ($phones) => $phones->from('patient_phones as pa')
                    ->join('patient_phones as pb', 'pb.number_hash', '=', 'pa.number_hash')
                    ->whereColumn('pa.patient_id', 'a.id')->whereColumn('pb.patient_id', 'b.id')))
            ->whereNotExists(fn ($dismissed) => $dismissed->from('patient_duplicate_dismissals as d')
                ->whereColumn('d.patient_id', 'a.id')->whereColumn('d.other_patient_id', 'b.id'))
            ->orderByDesc('b.id')
            ->limit($limit)
            ->get(['a.id as first', 'b.id as second', DB::raw('lower(a.last_name) = lower(b.last_name) as same_last_name')]);

        $charts = Patient::with('phones')->withCount('appointments')->whereKey($pairs->flatMap(fn ($pair) => [$pair->first, $pair->second]))->get()->keyBy('id');

        return $pairs->map(fn ($pair) => [
            $charts[$pair->first],
            $charts[$pair->second],
            'because' => $pair->same_last_name ? 'Same name and date of birth' : 'Same date of birth and phone number',
        ]);
    }

    public static function count(): int
    {
        return self::find(self::LIMIT + 1)->count();
    }

    /**
     * The open charts a new client may already have, by the same rule: their date of birth and their
     * last name, or a phone number in common.
     *
     * @param  list<string>  $phoneHashes
     * @return Collection<int, Patient>
     */
    public static function of(string $dateOfBirth, string $lastName, array $phoneHashes): Collection
    {
        return Patient::query()
            ->whereDate('date_of_birth', $dateOfBirth)
            ->where(fn ($q) => $q->whereRaw('lower(last_name) = lower(?)', [$lastName])
                ->orWhereHas('phones', fn ($phones) => $phones->whereIn('number_hash', $phoneHashes)))
            ->orderBy('id')
            ->limit(5)
            ->get();
    }
}
