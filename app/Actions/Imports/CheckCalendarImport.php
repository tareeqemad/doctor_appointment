<?php

namespace App\Actions\Imports;

use App\Enums\ImportRowStatus;
use App\Jobs\RunImportCheck;
use App\Models\DataImport;
use App\Models\DataImportRow;
use App\Models\PatientPhone;
use App\Support\Imports\CalendarSessions;

/**
 * Decides (again) what each session of a calendar import becomes (CalendarSessions), and keeps it on its
 * row: the status and why, and what it found (the client, how, the session type, what booking will do).
 * The page shows exactly that, and Book does exactly that once more; run again after a missing client is
 * imported or a clash is cleared. Sessions already brought over stay as they are. It runs in the
 * background (thousands of sessions take a while); the page follows how far it is, and keeps what Book
 * will do in sum, so it needn't read every session again to say so.
 */
class CheckCalendarImport
{
    private const CHUNK = 200;

    /** The check starts in the background: false when one is already running or it is booking. */
    public function start(DataImport $import): bool
    {
        if (! $import->startChecking()) {
            return false;
        }
        RunImportCheck::dispatch(tenant_id(), $import->id);

        return true;
    }

    public function handle(DataImport $import): DataImport
    {
        $sessions = new CalendarSessions($import);
        $actions = [];
        $clients = [];
        $decided = 0;
        $import->rows()->reorder()->where('status', '<>', ImportRowStatus::Imported)->chunkById(self::CHUNK, function ($rows) use ($sessions, $import, &$actions, &$clients, &$decided) {
            $rows->each(function (DataImportRow $row) use ($sessions, &$actions, &$clients) {
                $read = $sessions->read($row->raw_data);
                $row->update([
                    'status' => $read['status'],
                    'error_message' => $read['why'],
                    'raw_data' => [...$row->raw_data, 'checked' => collect($read)->except('status', 'why')->all()],
                ]);
                if ($read['status'] === ImportRowStatus::Pending) {
                    $actions[$read['action']] = ($actions[$read['action']] ?? 0) + 1;
                    $clients[$read['patient_id']] = true;
                }
            });
            $import->progress($decided += $rows->count());
        });

        // reminders reach only those with a number that takes texts (a list from another system says none agreed)
        $texted = PatientPhone::whereIn('patient_id', array_keys($clients))->where('can_receive_sms', true)->distinct()->count('patient_id');
        $import->doneChecking(['summary' => ['actions' => $actions, 'clients' => count($clients), 'cannot_text' => count($clients) - $texted]]);

        return $import;
    }
}
