<?php

namespace App\Actions\Imports;

use App\Enums\ImportEntity;
use App\Enums\ImportRowStatus;
use App\Models\DataImport;
use App\Models\DataImportRow;
use App\Models\ImportColumnMapping;
use App\Models\Patient;
use App\Support\Imports\PatientImportFields;

/**
 * Before anything is created, every row is read through the column matching (kept on the import, so the
 * import reads exactly what was checked, and suggested for the next list from the same system) and marked: ready, failed (what is wrong with it), or skipped (already on
 * file: the same name and date of birth; or twice in the list). Running it again re-checks all rows.
 */
class CheckPatientImport
{
    /** @param  array<string, ?string>  $mapping  header => field (null: not imported) */
    public function handle(DataImport $import, array $mapping): void
    {
        $mapping = array_filter($mapping);
        $import->update(['settings' => [...($import->settings ?? []), 'mapping' => $mapping]]);   // this list's matching: what's checked is what's imported
        foreach ($mapping as $column => $field) {   // and remembered, to suggest for the next list from the same system
            ImportColumnMapping::updateOrCreate(
                ['source_system_name' => $import->source_system_name, 'entity' => ImportEntity::Patients, 'source_column' => $column],
                ['target_field' => $field],
            );
        }

        $seen = [];
        $import->rows()->chunkById(500, function ($rows) use ($mapping, &$seen) {
            foreach ($rows as $row) {
                /** @var DataImportRow $row */
                ['person' => $person, 'error' => $error] = PatientImportFields::read($row->raw_data, $mapping);
                if ($person === null) {
                    $row->update(['status' => ImportRowStatus::Failed, 'error_message' => $error, 'record_type' => null, 'record_id' => null]);

                    continue;
                }

                $key = mb_strtolower("{$person['first_name']}|{$person['last_name']}|{$person['date_of_birth']}");
                $onFile = self::onFile($person);

                $row->update(match (true) {
                    isset($seen[$key]) => ['status' => ImportRowStatus::Skipped, 'error_message' => clinic_words('Same :person as line ').$seen[$key], 'record_type' => null, 'record_id' => null],
                    $onFile !== null => ['status' => ImportRowStatus::Skipped, 'error_message' => "Already on file ({$onFile->mrn})", 'record_type' => 'patient', 'record_id' => $onFile->id],
                    default => ['status' => ImportRowStatus::Pending, 'error_message' => null, 'record_type' => null, 'record_id' => null],
                });
                $seen[$key] ??= $row->source_row_number;
            }
        });
    }

    /**
     * The chart already on file for this person: the same name and date of birth.
     *
     * @param  array{first_name: string, last_name: string, date_of_birth: string}  $person
     */
    public static function onFile(array $person): ?Patient
    {
        return Patient::query()
            ->whereRaw('lower(first_name) = ?', [mb_strtolower($person['first_name'])])
            ->whereRaw('lower(last_name) = ?', [mb_strtolower($person['last_name'])])
            ->whereDate('date_of_birth', $person['date_of_birth'])
            ->first();
    }

    /** @return array<string, int> rows by status */
    public static function counts(DataImport $import): array
    {
        return $import->rows()->reorder()->selectRaw('status, count(*) AS n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
    }
}
