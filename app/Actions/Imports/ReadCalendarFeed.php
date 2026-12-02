<?php

namespace App\Actions\Imports;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Enums\ImportEntity;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Models\Appointment;
use App\Models\DataImport;
use App\Models\DataImportRow;
use App\Models\Location;
use App\Support\Imports\CalendarSessions;
use App\Support\Imports\IcsCalendar;
use Carbon\CarbonImmutable;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * An old system's calendar (its feed link, or a downloaded .ics file) becomes an import of the sessions
 * still to come, each then checked in the background (CheckCalendarImport). Nothing is booked until someone has seen the
 * list and says so (BookImportedSessions). A session an earlier import of this provider's calendar booked
 * that the calendar no longer has (deleted there, or its series changed) comes in too, to be cancelled:
 * only up to the calendar's last session, so a shorter file can't cancel what it doesn't cover.
 *
 * A link is fetched only from the public internet, over https on its usual port, by an address checked
 * before connecting and then used for the connection itself (a name can't point elsewhere in between),
 * redirects checked the same way, and no more than a calendar's size read.
 */
class ReadCalendarFeed
{
    /** Sessions one import takes. */
    public const MOST_SESSIONS = 3000;

    /** How far ahead repeating entries are followed (the old system's feed covers six months). */
    public const MONTHS_AHEAD = 12;

    /** The largest calendar read (a feed of six months is far smaller). */
    private const MOST_BYTES = 5 * 1024 * 1024;

    private const MOST_REDIRECTS = 3;

    /** Addresses that are never the public internet, beyond what PHP's private/reserved flags cover. */
    private const NOT_PUBLIC = ['0.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '192.0.0.0/24', '198.18.0.0/15', '224.0.0.0/3',
        '::/128', '::1/128', '::ffff:0:0/96', '64:ff9b::/96', '100::/64', '2001:db8::/32', '2002::/16', 'fc00::/7', 'fe80::/10', 'ff00::/8'];

    public function __construct(private CheckCalendarImport $check, private RecordAuditEvent $audit) {}

    /** @param  array{provider_id: int, location_id: int, appointment_type_id: int, visit_mode: string, remind: bool, source_system: string}  $settings */
    public function handle(?UploadedFile $file, ?string $link, array $settings): DataImport
    {
        $ics = $file ? (string) file_get_contents($file->getRealPath()) : $this->download((string) $link);
        if (! str_contains($ics, 'BEGIN:VCALENDAR')) {
            throw ValidationException::withMessages([$file ? 'file' : 'link' => 'That isn\'t a calendar (.ics). Copy the "One-Way Sync" link again, or download the file.']);
        }
        $now = CarbonImmutable::now();
        $sessions = collect(IcsCalendar::sessions($ics, Location::findOrFail($settings['location_id'])->timezone, $now, $now->addMonths(self::MONTHS_AHEAD)));
        $ahead = $sessions->filter(fn (array $session) => $session['starts_at'] === null || $session['starts_at']->endOfDay()->isFuture());
        if ($ahead->count() > self::MOST_SESSIONS) {
            throw ValidationException::withMessages([$file ? 'file' : 'link' => 'Up to '.number_format(self::MOST_SESSIONS).' sessions at a time.']);
        }
        $ahead = $ahead->concat($this->gone($ahead, $settings['provider_id']))->sortBy(fn (array $session) => $session['starts_at']?->timestamp ?? PHP_INT_MAX)->values();

        $import = DB::transaction(function () use ($ahead, $file, $link, $settings) {
            $import = DataImport::create([
                'source_system_name' => $settings['source_system'],
                'entity' => ImportEntity::Appointments,
                'file_path' => $file ? mb_substr($file->getClientOriginalName(), 0, 200) : (parse_url((string) $link, PHP_URL_HOST) ?: 'calendar link'),
                'status' => ImportStatus::Mapping,
                'settings' => $settings,
            ]);
            $ahead->each(fn (array $session, int $index) => DataImportRow::create([
                'data_import_id' => $import->id, 'source_row_number' => $index + 1, 'status' => ImportRowStatus::Pending,
                'raw_data' => [...$session, 'starts_at' => $session['starts_at']?->toIso8601String(), 'ends_at' => $session['ends_at']?->toIso8601String()],
            ]));

            return $import;
        });
        $this->audit->handle(AuditAction::Create, $import, changes: ['sessions' => $ahead->count()]);   // clients' sessions brought in from outside

        $this->check->start($import);   // in the background: the page follows it

        return $import;
    }

    /**
     * The sessions earlier imports of this provider's calendar booked, still to come and up to the calendar's
     * last session, that the calendar no longer has: each a session to cancel here.
     *
     * @param  Collection<int, array<string, mixed>>  $sessions
     * @return Collection<int, array<string, mixed>>
     */
    private function gone(Collection $sessions, int $providerId): Collection
    {
        $last = $sessions->pluck('starts_at')->filter()->max();
        if ($last === null) {
            return collect();   // an empty calendar says nothing about what was removed from it
        }
        $keys = $sessions->pluck('key')->map(fn (string $key) => CalendarSessions::key($key))->all();

        return Appointment::where('provider_id', $providerId)->where('idempotency_key', 'like', 'calendar:%')
            ->whereIn('status', AppointmentStatus::stillToCome())->where('starts_at', '>', now())->where('starts_at', '<=', $last)
            ->whereNotIn('idempotency_key', $keys)->get()
            ->map(fn (Appointment $session) => [
                'key' => null, 'gone' => $session->id, 'starts_at' => CarbonImmutable::parse($session->starts_at), 'ends_at' => CarbonImmutable::parse($session->ends_at),
                'summary' => '', 'description' => '', 'is_cancelled' => false, 'problem' => null,
            ]);
    }

    private function download(string $link): string
    {
        $url = preg_replace('#^webcal://#i', 'https://', trim($link));
        for ($hop = 0; $hop <= self::MOST_REDIRECTS; $hop++) {
            [$host, $address] = $this->publicAddress($url);
            $response = $this->fetch($url, $host, $address);
            if (! $response->redirect()) {
                $ok = $response->successful() && in_array(strtolower($response->header('Content-Encoding')), ['', 'identity'], true);

                return $ok ? $response->body() : throw ValidationException::withMessages(['link' => 'The link didn\'t give a calendar. Check it, or download the .ics file and upload it.']);
            }
            $url = (string) UriResolver::resolve(new Uri($url), new Uri($response->header('Location')));
        }

        throw ValidationException::withMessages(['link' => 'The link sends to too many places. Download the .ics file and upload it.']);
    }

    /** One request, to the checked address only, read no further than a calendar's size, never decompressed. */
    private function fetch(string $url, string $host, string $address): Response
    {
        try {
            return Http::timeout(20)->connectTimeout(5)
                ->withHeaders(['Accept' => 'text/calendar, */*;q=0.5', 'Accept-Encoding' => 'identity'])
                ->withOptions([
                    'allow_redirects' => false,
                    'decode_content' => false,
                    'curl' => [CURLOPT_RESOLVE => [$host.':443:'.(str_contains($address, ':') ? "[{$address}]" : $address)], CURLOPT_PROTOCOLS => CURLPROTO_HTTPS],
                    'progress' => function ($expected, $received) {
                        if ($expected > self::MOST_BYTES || $received > self::MOST_BYTES) {
                            throw new RuntimeException('Larger than a calendar');
                        }
                    },
                ])->get($url);
        } catch (Throwable) {
            throw ValidationException::withMessages(['link' => 'The link didn\'t give a calendar. Check it, or download the .ics file and upload it.']);
        }
    }

    /**
     * The link's host, and a public address of it to connect to: https on its usual port, no user name
     * in it, and every address the name has (IPv4 and IPv6) on the public internet.
     *
     * @return array{0: string, 1: string}
     */
    private function publicAddress(string $url): array
    {
        $parts = parse_url($url) ?: [];
        $host = trim($parts['host'] ?? '', '[]');
        $wrong = fn () => throw ValidationException::withMessages(['link' => 'Paste the calendar\'s https:// (or webcal://) link: a public address.']);
        if (strtolower($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && (int) $parts['port'] !== 443)) {
            $wrong();
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : collect(@dns_get_record($host, DNS_A | DNS_AAAA) ?: [])
            ->map(fn (array $record) => $record['ip'] ?? $record['ipv6'] ?? null)->filter()->values()->all();
        if ($addresses === [] || collect($addresses)->contains(fn (string $address) => ! self::isPublic($address))) {
            $wrong();
        }

        return [$host, $addresses[0]];
    }

    public static function isPublic(string $address): bool
    {
        if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        $bytes = inet_pton($address);
        foreach (self::NOT_PUBLIC as $range) {
            [$network, $bits] = explode('/', $range);
            $net = inet_pton($network);
            if (strlen($net) !== strlen($bytes)) {
                continue;
            }
            $whole = intdiv((int) $bits, 8);
            $mask = $bits % 8 ? chr((0xFF << (8 - $bits % 8)) & 0xFF) : '';
            if (substr($bytes, 0, $whole) === substr($net, 0, $whole) && ($mask === '' || (($bytes[$whole] & $mask) === ($net[$whole] & $mask)))) {
                return false;
            }
        }

        return true;
    }
}
