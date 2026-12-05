<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * PHP side of clinical_pkg (docs/DATABASE.md §3, Packages): clinical records and who may read them.
 * Its triggers run on their own; this holds what policies and queries name, and the functions PHP calls.
 */
final class ClinicalPkg
{
    /** Whether the acting user may read a record of this row's specialty (RowLevelSecurity::clinical). */
    public const CAN_SEE_ROW_SPECIALTY = 'specialty_id = ANY ((SELECT clinical_pkg.visible_specialties())::bigint[])';   // a scalar sub-select: run once per query, not per row

    /** Keeps the score of a completed measure of the current clinic, once (ScoreMeasure): the client who completes it may not read clinical records. */
    public static function recordMeasureScore(int $patientFormId, int $totalScore, int $bandLevel, string $band, bool $hasCriticalAnswer): void
    {
        DB::statement('SELECT clinical_pkg.patient_measure_scores_record(?, ?::smallint, ?::smallint, ?, ?)', [$patientFormId, $totalScore, $bandLevel, $band, $hasCriticalAnswer]);
    }

    /** Moves a merged chart's diagnoses to the chart kept, unread (MergePatients); returns how many moved. */
    public static function moveDiagnoses(int $fromPatientId, int $toPatientId): int
    {
        return (int) DB::selectOne('SELECT clinical_pkg.patient_diagnoses_move(?, ?) AS moved', [$fromPatientId, $toPatientId])->moved;
    }
}
