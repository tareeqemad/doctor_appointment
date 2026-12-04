<?php

namespace App\Models;

use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * An ICD-10-CM diagnosis code (CMS), shared by every clinic and kept by the platform: the list a
 * clinician picks a client's diagnosis from.
 */
class DiagnosisCode extends Model
{
    use RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * Codes that match what was typed: the start of a code (with or without its dot: "F41", "f411") or
     * every word of the description ("generalized anxiety"), a clinician's abbreviation read as its words
     * ("ptsd", "gad"); codes before descriptions.
     *
     * @param  Builder<self>  $query
     */
    public function scopeMatching(Builder $query, string $search): Builder
    {
        $search = trim($search);
        $code = strtoupper(str_replace('.', '', $search));
        $words = array_map(fn (string $word) => self::ABBREVIATIONS[strtolower($word)] ?? $word, preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY));

        return $query->where('is_active', true)
            ->where(fn (Builder $match) => $match
                ->where(fn (Builder $byCode) => $byCode->whereRaw("replace(code, '.', '') LIKE ?", [$code.'%']))
                ->orWhere(fn (Builder $byWords) => collect($words)->each(fn (string $word) => $byWords->where('description', 'ilike', '%'.addcslashes($word, '%_\\').'%'))))
            ->orderByRaw("replace(code, '.', '') LIKE ? DESC", [$code.'%'])
            ->orderBy('code');
    }

    /**
     * The codes a clinician reaches for, offered before they type: the ones they gave most in the last
     * year (their habits now, read from an index however long they practise), then the common ones of
     * the field (COMMON) until they have habits of their own.
     *
     * @return Collection<int, self>
     */
    public static function oftenGivenBy(?Provider $provider, int $limit): Collection
    {
        $theirs = PatientDiagnosis::query()->where('provider_id', $provider?->id ?? 0)->where('diagnosed_on', '>=', now()->subYear()->toDateString())
            ->groupBy('diagnosis_code_id')->orderByRaw('count(*) DESC')->orderBy('diagnosis_code_id')
            ->limit($limit)->pluck('diagnosis_code_id');
        $common = static::query()->where('is_active', true)->whereIn('code', self::COMMON)->whereNotIn('id', $theirs)->get()
            ->sortBy(fn (self $code) => array_search($code->code, self::COMMON, true));

        return static::query()->where('is_active', true)->whereIn('id', $theirs)->get()
            ->sortBy(fn (self $code) => $theirs->search($code->id))
            ->concat($common)->take($limit)->values();
    }

    /**
     * What clinicians type for what the CMS text spells out.
     *
     * @var array<string, string>
     */
    public const ABBREVIATIONS = [
        'ptsd' => 'post-traumatic stress', 'gad' => 'generalized anxiety', 'mdd' => 'major depressive', 'adhd' => 'attention-deficit hyperactivity',
        'add' => 'attention-deficit', 'ocd' => 'obsessive-compulsive', 'bpd' => 'borderline personality', 'asd' => 'autistic', 'aud' => 'alcohol',
    ];

    /** What behavioral health diagnoses most often (anxiety, adjustment, depression, trauma, a relationship). */
    public const COMMON = ['F41.1', 'F43.23', 'F43.22', 'F32.A', 'F33.1', 'F43.10', 'F41.0', 'Z63.0'];
}
