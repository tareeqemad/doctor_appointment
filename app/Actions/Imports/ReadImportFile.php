<?php

namespace App\Actions\Imports;

use App\Enums\ImportEntity;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Models\DataImport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A client list (CSV, the first line its headers) becomes an import: each line kept as a row,
 * encrypted, read a line at a time and saved in batches (a large list never sits in memory). The
 * file itself isn't kept: the rows are the copy, and they go when the import is deleted.
 */
class ReadImportFile
{
    /** Lines one import takes. */
    public const MAX_ROWS = 20000;

    private const BATCH = 500;

    public function handle(UploadedFile $file, string $sourceSystem): DataImport
    {
        $handle = fopen($file->getRealPath(), 'r');
        $headers = $this->headers(fgetcsv($handle) ?: []);
        if (count(array_filter($headers)) < 2) {
            throw ValidationException::withMessages(['file' => 'The first line should name the columns (First name, Last name, Date of birth …).']);
        }

        return DB::transaction(function () use ($handle, $headers, $file, $sourceSystem) {
            $import = DataImport::create([
                'source_system_name' => Str::squish($sourceSystem),
                'entity' => ImportEntity::Patients,
                'file_path' => Str::limit($file->getClientOriginalName(), 200),   // its name, for the history: the file isn't stored
                'status' => ImportStatus::Mapping,
            ]);

            $batch = [];
            $line = 1;
            while (($cells = fgetcsv($handle)) !== false) {
                $line++;
                if (array_filter($cells, fn ($cell) => trim((string) $cell) !== '') === []) {
                    continue;   // a blank line
                }
                if ($line - 1 > self::MAX_ROWS) {
                    throw ValidationException::withMessages(['file' => 'Up to '.number_format(self::MAX_ROWS).' clients at a time: split the list.']);
                }
                $batch[] = [
                    'organization_id' => $import->organization_id,
                    'data_import_id' => $import->id,
                    'source_row_number' => $line,
                    'raw_data' => Crypt::encryptString(json_encode(array_combine($headers, array_pad(array_slice($cells, 0, count($headers)), count($headers), '')))),
                    'status' => ImportRowStatus::Pending->value,
                    'created_by_user_id' => auth()->id(), 'updated_by_user_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
                ];
                if (count($batch) === self::BATCH) {
                    DB::table('data_import_rows')->insert($batch);
                    $batch = [];
                }
            }
            if ($batch !== []) {
                DB::table('data_import_rows')->insert($batch);
            }
            fclose($handle);

            if ($line === 1) {
                throw ValidationException::withMessages(['file' => clinic_words('The file has no :people under its first line.')]);
            }

            return $import;
        });
    }

    /** @return list<string> unique, trimmed headers (a blank or repeated one gets its position) */
    private function headers(array $cells): array
    {
        $seen = [];

        return array_map(function ($cell, int $index) use (&$seen) {
            $name = Str::squish(preg_replace('/^\xEF\xBB\xBF/', '', (string) $cell));   // Excel's byte-order mark
            $name = $name === '' || isset($seen[$name]) ? 'Column '.($index + 1) : $name;
            $seen[$name] = true;

            return $name;
        }, $cells, array_keys($cells));
    }
}
