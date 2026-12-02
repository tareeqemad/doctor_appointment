<?php

namespace App\Actions\Imports;

use App\Enums\ImportRowStatus;
use App\Models\DataImport;
use App\Models\DataImportRow;
use App\Support\Imports\CalendarSessions;

/**
 * Decides (again) what each session of a calendar import becomes (CalendarSessions), and keeps it on its
 * row: the status and why, and what it found (the client, how, the session type, what booking will do).
 * The page shows exactly that, and Book does exactly that once more; run again after a missing client is
 * imported or a clash is cleared. Sessions already brought over stay as they are.
 */
class CheckCalendarImport
{
    public function handle(DataImport $import): DataImport
    {
        $sessions = new CalendarSessions($import);
        $import->rows()->reorder()->where('status', '<>', ImportRowStatus::Imported)->chunkById(200, fn ($rows) => $rows->each(function (DataImportRow $row) use ($sessions) {
            $read = $sessions->read($row->raw_data);
            $row->update([
                'status' => $read['status'],
                'error_message' => $read['why'],
                'raw_data' => [...$row->raw_data, 'checked' => collect($read)->except('status', 'why')->all()],
            ]);
        }));

        return $import;
    }
}
