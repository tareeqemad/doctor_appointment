<?php

namespace App\Support\Imports;

use App\Enums\AppointmentStatus;
use App\Enums\IdentifierType;
use App\Enums\ImportRowStatus;
use App\Enums\TypeAudience;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\DataImport;
use App\Models\Patient;
use App\Models\PatientIdentifier;
use App\Support\BlindIndex;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What each entry of an old calendar becomes: a session of one of the clinic's clients, with the
 * provider and place the import was given. The client is found by the old system's id in the entry
 * (SessionsHealth can show its Internal ID there; kept on each chart by the client import), else by
 * their name; anything uncertain is left out with why, never guessed.
 */
final class CalendarSessions
{
    /** @var Collection<string, list<int>> client ids by the lower-case ways an entry may name them */
    private Collection $names;

    /** @var Collection<int, AppointmentType> the clinic's types for one person, longest name first */
    private Collection $types;

    public function __construct(private DataImport $import)
    {
        $this->names = Patient::query()->where('status', 'active')->get(['id', 'first_name', 'last_name', 'preferred_name'])
            ->flatMap(fn (Patient $client) => collect([
                "{$client->first_name} {$client->last_name}", "{$client->last_name}, {$client->first_name}",
                ...($client->preferred_name ? ["{$client->preferred_name} {$client->last_name}"] : []),
            ])->map(fn (string $name) => [self::words($name), $client->id]))
            ->groupBy(0)->map(fn (Collection $pairs) => $pairs->pluck(1)->unique()->values()->all());
        $this->types = AppointmentType::where('is_active', true)->for(TypeAudience::Individual)->get()->sortByDesc(fn (AppointmentType $type) => mb_strlen($type->name))->values();
    }

    /** The key that keeps an entry from being booked twice (a second import of the same calendar). */
    public static function key(array $event): string
    {
        return 'calendar:'.hash('sha256', $event['uid'].'|'.$event['starts_at']);
    }

    /**
     * @param  array<string, mixed>  $event  as ReadCalendarFeed keeps it
     * @return array{status: ImportRowStatus, why: ?string, patient_id: ?int, appointment_type_id: ?int}
     */
    public function read(array $event): array
    {
        $no = fn (ImportRowStatus $status, string $why) => ['status' => $status, 'why' => $why, 'patient_id' => null, 'appointment_type_id' => null];
        $starts = CarbonImmutable::parse($event['starts_at']);
        $ends = CarbonImmutable::parse($event['ends_at']);
        $text = trim($event['summary'].' '.$event['description']);

        return match (true) {
            $event['is_cancelled'] => $no(ImportRowStatus::Skipped, 'Cancelled in the old calendar'),
            $starts->isPast() => $no(ImportRowStatus::Skipped, 'Already happened'),
            $event['repeats'] => $no(ImportRowStatus::Failed, 'A repeating entry: book it as a series by hand'),
            $ends->diffInMinutes($starts, true) > 8 * 60 => $no(ImportRowStatus::Failed, 'Longer than 8 hours: not a session'),
            Appointment::where('idempotency_key', self::key($event))->exists() => $no(ImportRowStatus::Skipped, 'Already imported'),
            default => $this->session($event, $text, $starts, $ends, $no),
        };
    }

    private function session(array $event, string $text, CarbonImmutable $starts, CarbonImmutable $ends, \Closure $no): array
    {
        $clients = $this->clientsIn($text);
        if (count($clients) !== 1) {
            return $no(ImportRowStatus::Failed, match (true) {
                $clients === [] => clinic_words('No :person by this name or ID'),
                default => clinic_words('More than one :person in it: a session together is booked from their page'),
            });
        }
        $taken = Appointment::where('provider_id', $this->import->settings['provider_id'])->whereIn('status', AppointmentStatus::blocking())
            ->where('starts_at', '<', $ends)->where('ends_at', '>', $starts)->exists();
        if ($taken) {
            return [...$no(ImportRowStatus::Failed, 'Something else is booked then'), 'patient_id' => $clients[0]];   // who it was with, to book at another time
        }

        $type = $this->types->first(fn (AppointmentType $type) => Str::contains($text, $type->name, ignoreCase: true));

        return ['status' => ImportRowStatus::Pending, 'why' => null, 'patient_id' => $clients[0], 'appointment_type_id' => $type?->id ?? $this->import->settings['appointment_type_id']];
    }

    /** @return list<int> the clients the entry names: by the old system's id first, else by name */
    private function clientsIn(string $text): array
    {
        $tokens = collect(preg_split('/[^A-Za-z0-9-]+/', $text))->filter(fn (string $token) => mb_strlen($token) >= 3 && preg_match('/\d/', $token));
        if ($tokens->isNotEmpty()) {
            $byId = PatientIdentifier::query()->where('identifier_type', IdentifierType::ExternalSystemId)
                ->whereIn('value_hash', $tokens->map(fn (string $token) => BlindIndex::value($token, tenant_id()))->all())
                ->distinct()->pluck('patient_id')->all();
            if ($byId !== []) {
                return $byId;
            }
        }

        $words = ' '.self::words($text).' ';

        return $this->names->filter(fn (array $ids, string $name) => str_contains($words, " {$name} "))->flatten()->unique()->values()->all();
    }

    /** Lower-case letters and spaces only, single-spaced: how names are compared. */
    private static function words(string $text): string
    {
        return Str::squish(preg_replace('/[^\pL\s\']+/u', ' ', Str::lower($text)));
    }
}
