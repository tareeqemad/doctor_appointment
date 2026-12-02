<?php

namespace App\Actions\Imports;

use App\Enums\ImportEntity;
use App\Enums\ImportStatus;
use App\Models\DataImport;
use App\Models\DataImportRow;
use App\Models\Location;
use App\Support\Imports\CalendarSessions;
use App\Support\Imports\IcsCalendar;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * An old system's calendar (its feed link, or a downloaded .ics file) becomes an import of the sessions
 * still to come, each checked at once (CalendarSessions): who it's with, and whether it can be booked.
 * Nothing is booked until someone looks at the list and says so (BookImportedSessions).
 */
class ReadCalendarFeed
{
    /** Sessions one import takes. */
    public const MOST_SESSIONS = 2000;

    /** The largest calendar read (a feed of six months is far smaller). */
    private const MOST_BYTES = 5 * 1024 * 1024;

    /** @param  array{provider_id: int, location_id: int, appointment_type_id: int, visit_mode: string, remind: bool}  $settings */
    public function handle(?UploadedFile $file, ?string $link, array $settings): DataImport
    {
        $ics = $file ? (string) file_get_contents($file->getRealPath()) : $this->download((string) $link);
        if (! str_contains($ics, 'BEGIN:VCALENDAR')) {
            throw ValidationException::withMessages([$file ? 'file' : 'link' => 'That isn\'t a calendar (.ics). Copy the "One-Way Sync" link again, or download the file.']);
        }
        $events = collect(IcsCalendar::events($ics, Location::findOrFail($settings['location_id'])->timezone))
            ->filter(fn (array $event) => $event['starts_at']->isFuture())   // only what's still to come
            ->sortBy('starts_at')->values();
        if ($events->count() > self::MOST_SESSIONS) {
            throw ValidationException::withMessages(['file' => 'Up to '.self::MOST_SESSIONS.' sessions at a time.']);
        }

        return DB::transaction(function () use ($events, $file, $link, $settings) {
            $import = DataImport::create([
                'source_system_name' => 'Calendar',
                'entity' => ImportEntity::Appointments,
                'file_path' => $file ? mb_substr($file->getClientOriginalName(), 0, 200) : (parse_url((string) $link, PHP_URL_HOST) ?: 'calendar link'),
                'status' => ImportStatus::Mapping,
                'settings' => $settings,
            ]);
            $sessions = new CalendarSessions($import);
            $events->each(function (array $event, int $index) use ($import, $sessions) {
                $kept = [...$event, 'starts_at' => $event['starts_at']->toIso8601String(), 'ends_at' => $event['ends_at']->toIso8601String()];
                $read = $sessions->read($kept);
                DataImportRow::create([
                    'data_import_id' => $import->id, 'source_row_number' => $index + 1, 'raw_data' => $kept,
                    'status' => $read['status'], 'error_message' => $read['why'],
                ]);
            });

            return $import;
        });
    }

    /**
     * The feed behind its link: https only, and only a public address (the server never fetches its own
     * network for someone's link), small enough to be a calendar.
     */
    private function download(string $link): string
    {
        $url = preg_replace('#^webcal://#i', 'https://', trim($link));
        $host = parse_url($url, PHP_URL_HOST);
        $addresses = $host ? (gethostbynamel($host) ?: []) : [];
        $public = $addresses !== [] && collect($addresses)->every(fn (string $ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ! $public) {
            throw ValidationException::withMessages(['link' => 'Paste the calendar\'s https:// (or webcal://) link.']);
        }

        try {
            $response = Http::timeout(20)->withOptions(['allow_redirects' => false])->get($url);
        } catch (Throwable) {
            $response = null;
        }
        if ($response === null || ! $response->successful() || strlen($response->body()) > self::MOST_BYTES) {
            throw ValidationException::withMessages(['link' => 'The link didn\'t give a calendar. Check it, or download the .ics file and upload it.']);
        }

        return $response->body();
    }
}
