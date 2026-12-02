<?php

namespace App\Support\Imports;

use App\Actions\Appointments\BookAppointment;
use App\Enums\AppointmentStatus;
use App\Enums\IdentifierType;
use App\Enums\ImportEntity;
use App\Enums\ImportRowStatus;
use App\Enums\PatientStatus;
use App\Enums\TypeAudience;
use App\Enums\VisitMode;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\DataImport;
use App\Models\Location;
use App\Models\Patient;
use App\Models\PatientIdentifier;
use App\Models\Provider;
use App\Support\BlindIndex;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What each session of an old calendar becomes, decided the same way when it's read, checked again, and
 * booked: a new session for one of the clinic's clients, a session imported before that moved or was
 * cancelled in the old calendar, or nothing, with why. The client must be certain, never guessed:
 *
 *  - by the old system's ID (SessionsHealth can show its Internal ID as the entry's title), only a whole
 *    word of the title, only an ID that system's client list gave (the client import keeps them); an ID
 *    of digits alone ("120") could be a length or a room as well, so it counts only with the name too;
 *  - else by name, the title itself (less the session type and dashes): a whole name, not a part of one.
 *
 * Anything else (two clients in one entry, two clients of that name, an ID and a name that disagree, a
 * client whose care ended) is left for a person, with the reason. A session already booked by an earlier
 * import is found by the entry's own key (its UID, and for a repeating one, which week), so importing the
 * calendar again follows what changed there instead of booking it twice: moved, cancelled, gone from it,
 * or now with someone else (that one waits for a person). Only the newest read of a provider's calendar
 * does any of this: an older one, booked or checked after it, would undo what the calendar says now.
 */
final class CalendarSessions
{
    /** What may surround a name in a title without being part of it. */
    private const FILLER = ['session', 'sessions', 'appt', 'appointment', 'telehealth', 'video', 'online', 'virtual', 'with', 'for', 'client'];

    /** Words that put two people in one entry. */
    private const TOGETHER = ['&', '+', ' and ', '/'];

    private Provider $provider;

    /** @var Collection<int, AppointmentType> the provider's types for one person, longest name first */
    private Collection $types;

    /** @var Collection<string, list<int>> client ids by each whole way a title may name them (a clinic's clients, read once per check) */
    private Collection $names;

    /** A later read of this provider's calendar: it, not this one, says what the calendar has now. */
    private ?int $replacedBy;

    public function __construct(private DataImport $import)
    {
        $this->provider = Provider::findOrFail($import->settings['provider_id']);
        $this->replacedBy = self::newerRead($import);
        $this->types = AppointmentType::where('is_active', true)->for(TypeAudience::Individual)
            ->whereHas('providers', fn ($q) => $q->whereKey($this->provider->id))
            ->get()->sortByDesc(fn (AppointmentType $type) => mb_strlen($type->name))->values();
        // plain rows, not models: a clinic of tens of thousands of clients stays light
        $this->names = Patient::query()->toBase()->get(['id', 'first_name', 'last_name', 'preferred_name'])
            ->flatMap(fn (object $client) => collect([
                "{$client->first_name} {$client->last_name}", "{$client->last_name} {$client->first_name}",
                ...($client->preferred_name ? ["{$client->preferred_name} {$client->last_name}"] : []),
            ])->map(fn (string $name) => [self::words($name), $client->id]))
            ->groupBy(0)->map(fn (Collection $pairs) => $pairs->pluck(1)->unique()->values()->all());
    }

    /** The newest read of the same provider's calendar after $import, if there is one. */
    public static function newerRead(DataImport $import): ?int
    {
        return DataImport::where('entity', ImportEntity::Appointments)->whereRaw("(settings->>'provider_id')::bigint = ?", [$import->settings['provider_id']])
            ->where('id', '>', $import->id)->max('id');
    }

    /** An entry's key on the session it became: importing the calendar again finds it. */
    public static function key(string $entryKey): string
    {
        return 'calendar:'.hash('sha256', $entryKey);
    }

    /**
     * @param  array<string, mixed>  $entry  as ReadCalendarFeed keeps it
     * @return array{status: ImportRowStatus, why: ?string, action: ?string, patient_id: ?int, appointment_id: ?int, appointment_type_id: ?int, visit_mode?: ?string, by: ?string, note: ?string}
     */
    public function read(array $entry): array
    {
        $result = fn (ImportRowStatus $status, ?string $why, array $more = []) => ['status' => $status, 'why' => $why, 'action' => null, 'patient_id' => null, 'appointment_id' => null, 'appointment_type_id' => null, 'by' => null, 'note' => null, ...$more];
        if ($this->replacedBy !== null) {
            return $result(ImportRowStatus::Skipped, 'A newer read of this calendar decides this');
        }
        if ($entry['problem'] !== null) {
            return $result(ImportRowStatus::Failed, $entry['problem']);
        }
        if (isset($entry['gone'])) {
            return $this->gone(Appointment::withTrashed()->find($entry['gone']), $entry, $result);
        }
        $starts = CarbonImmutable::parse($entry['starts_at']);
        $ends = CarbonImmutable::parse($entry['ends_at']);

        $before = Appointment::withTrashed()->with('patient')->where('idempotency_key', self::key($entry['key']))->first();
        if ($before !== null) {
            return $this->changed($before, $entry, $starts, $ends, $result);
        }

        return match (true) {
            $entry['is_cancelled'] => $result(ImportRowStatus::Skipped, 'Cancelled in the old calendar'),
            $starts->isPast() => $result(ImportRowStatus::Skipped, 'Already happened'),
            $ends->diffInMinutes($starts, true) > 8 * 60 => $result(ImportRowStatus::Failed, 'Longer than 8 hours: not a session'),
            default => $this->newSession($entry, $starts, $ends, $result),
        };
    }

    /** A session an earlier import booked that the old calendar no longer has: cancelled here, unless it changed here since. */
    private function gone(?Appointment $session, array $entry, \Closure $result): array
    {
        if ($session === null || ! self::isAhead($session)) {
            return $result(ImportRowStatus::Skipped, 'Gone from the old calendar, and no longer booked here');
        }
        $about = ['patient_id' => $session->patient_id, 'appointment_id' => $session->id, 'appointment_type_id' => $session->appointment_type_id];
        if (! $session->starts_at->equalTo(CarbonImmutable::parse($entry['starts_at']))) {
            return $result(ImportRowStatus::Failed, 'Gone from the old calendar, but moved here since: cancel it by hand if it should go', $about);
        }

        return $result(ImportRowStatus::Pending, null, [...$about, 'action' => 'cancel', 'note' => 'No longer in the old calendar (deleted there, or its series changed): cancels it here']);
    }

    private static function isAhead(Appointment $session): bool
    {
        return ! $session->trashed() && in_array($session->status, AppointmentStatus::stillToCome(), true) && $session->starts_at->isFuture();
    }

    /** A session an earlier import booked: unchanged, moved, cancelled, or now someone else's in the old calendar since. */
    private function changed(Appointment $before, array $entry, CarbonImmutable $starts, CarbonImmutable $ends, \Closure $result): array
    {
        $about = ['patient_id' => $before->patient_id, 'appointment_id' => $before->id, 'appointment_type_id' => $before->appointment_type_id];
        $isAhead = self::isAhead($before);
        $was = $before->starts_at->setTimezone($this->timezone())->format('D, M j g:i A');
        $now = $entry['is_cancelled'] ? null : $this->client(Str::squish($entry['summary']))['id'];   // who the entry names now, when it names one for certain

        return match (true) {
            $entry['is_cancelled'] && $isAhead => $result(ImportRowStatus::Pending, null, [...$about, 'action' => 'cancel', 'note' => 'Cancelled in the old calendar: cancels it here']),
            $entry['is_cancelled'] => $result(ImportRowStatus::Skipped, 'Cancelled in both calendars', $about),
            $isAhead && $now !== null && $now !== $before->patient_id => $result(ImportRowStatus::Failed, clinic_words('Now with another :person in the old calendar: check it by hand'), $about),
            $before->starts_at->equalTo($starts) && $before->ends_at->equalTo($ends) => $result(ImportRowStatus::Skipped, 'Already booked', $about),
            ! $isAhead => $result(ImportRowStatus::Failed, "Booked before ({$was}), changed here since, and moved in the old calendar: check it by hand", $about),
            $starts->isPast() => $result(ImportRowStatus::Failed, "Moved in the old calendar to a time that has passed: check it by hand (here it's {$was})", $about),
            $this->isTaken($starts, $ends, $before->id) => $result(ImportRowStatus::Failed, "Moved in the old calendar, but something else is booked then (here it's {$was})", $about),
            default => $result(ImportRowStatus::Pending, null, [...$about, 'action' => 'move', 'note' => "Moved in the old calendar: from {$was}"]),
        };
    }

    private function newSession(array $entry, CarbonImmutable $starts, CarbonImmutable $ends, \Closure $result): array
    {
        $title = Str::squish($entry['summary']);
        if (Str::contains(' '.Str::lower($title).' ', self::TOGETHER)) {
            return $result(ImportRowStatus::Failed, clinic_words('Two :people in one entry: a session together is booked from their couple\'s or family\'s page'));
        }

        $found = $this->client($title);
        if ($found['why'] !== null) {
            return $result(ImportRowStatus::Failed, $found['why']);
        }
        $client = Patient::with('primaryProvider')->find($found['id']);
        $about = ['patient_id' => $client->id, 'by' => $found['by']];
        if ($client->status !== PatientStatus::Active) {
            return $result(ImportRowStatus::Failed, clinic_words('Their care has ended here: resume it on their chart to book'), $about);
        }

        $type = $this->types->first(fn (AppointmentType $type) => str_contains(' '.self::words($title).' ', ' '.self::words($type->name).' '))
            ?? $this->types->firstWhere('id', $this->import->settings['appointment_type_id']);
        if ($type === null) {
            return $result(ImportRowStatus::Failed, clinic_words("{$this->provider->display_name} offers no :visit type for one person: add one in Settings"), $about);
        }
        $about['appointment_type_id'] = $type->id;
        $mode = $type->allowed_visit_mode->visitMode(VisitMode::tryFrom((string) ($this->import->settings['visit_mode'] ?? '')));
        $about['visit_mode'] = $mode?->value;

        $unlicensed = $mode === VisitMode::Telehealth ? BookAppointment::licenseProblem($this->provider, $client) : null;

        return match (true) {
            $mode === null => $result(ImportRowStatus::Failed, clinic_words("{$type->name} can be in person or telehealth: import the calendar again saying which"), $about),
            $unlicensed !== null => $result(ImportRowStatus::Failed, $unlicensed, $about),
            $this->isTaken($starts, $ends) => $result(ImportRowStatus::Failed, 'Something else is booked then', $about),
            default => $result(ImportRowStatus::Pending, null, [...$about, 'action' => 'book', 'note' => $client->primary_provider_id !== null && $client->primary_provider_id !== $this->provider->id
                ? "Their provider is {$client->primaryProvider->display_name}" : null]),
        };
    }

    /**
     * The one client a title names, and how (by ID or by name), or why it names none for certain.
     *
     * @return array{id: ?int, by: ?string, why: ?string}
     */
    private function client(string $title): array
    {
        $words = collect(preg_split('/[\s,;:()\[\]|]+/', $title))->filter();
        $ids = $words->filter(fn (string $word) => preg_match('/^[A-Za-z]{0,8}-?\d{2,}[A-Za-z0-9-]*$/', $word));
        $byId = $ids
            ->flatMap(fn (string $word) => PatientIdentifier::query()->where('identifier_type', IdentifierType::ExternalSystemId)
                ->where('source_system', $this->import->settings['source_system'])->where('value_hash', BlindIndex::value($word, tenant_id()))->pluck('patient_id'))
            ->unique()->values();
        $rest = $this->nameIn($words->reject(fn (string $word) => preg_match('/\d/', $word))->implode(' '));
        $byName = $rest === '' ? [] : ($this->names[$rest] ?? []);
        $digitsOnly = $ids->isNotEmpty() && $ids->every(fn (string $word) => ctype_digit($word));

        return match (true) {
            $byId->count() === 1 && $digitsOnly && ! in_array($byId->first(), $byName, true) => ['id' => null, 'by' => null, 'why' => clinic_words('A number alone isn\'t sure to be a :person\'s ID: book it from their chart')],
            $byId->count() > 1 => ['id' => null, 'by' => null, 'why' => 'Its IDs are two different clients\': check it by hand'],
            $byId->count() === 1 && $rest !== '' && ! in_array($byId->first(), $byName, true) => ['id' => null, 'by' => null, 'why' => clinic_words('Its ID is another :person\'s than its name: check it by hand')],
            $byId->count() === 1 && ! Patient::whereKey($byId->first())->exists() => ['id' => null, 'by' => null, 'why' => clinic_words('Its ID is a :person no longer on file')],
            $byId->count() === 1 => ['id' => $byId->first(), 'by' => 'id', 'why' => null],
            count($byName) > 1 => ['id' => null, 'by' => null, 'why' => clinic_words(count($byName).' :people have this name: book it from the right chart')],
            count($byName) === 1 => ['id' => $byName[0], 'by' => 'name', 'why' => null],
            default => ['id' => null, 'by' => null, 'why' => clinic_words('No :person by this name or ID (import them, then check again)')],
        };
    }

    /** The title's words as a name: without the session type, filler words or dashes. */
    private function nameIn(string $text): string
    {
        $words = ' '.self::words($text).' ';
        foreach ($this->types as $type) {
            $words = str_replace(' '.self::words($type->name).' ', ' ', $words);
        }

        return collect(explode(' ', $words))->reject(fn (string $word) => $word === '' || in_array($word, self::FILLER, true))->implode(' ');
    }

    /** The provider's time is taken (another session of theirs that still holds it), other than $except. */
    private function isTaken(CarbonImmutable $starts, CarbonImmutable $ends, ?int $except = null): bool
    {
        return Appointment::where('provider_id', $this->provider->id)->whereIn('status', AppointmentStatus::blocking())
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->where('starts_at', '<', $ends)->where('ends_at', '>', $starts)->exists();
    }

    private function timezone(): string
    {
        return Location::findOrFail($this->import->settings['location_id'])->timezone;
    }

    /** Lower-case letters and spaces only, single-spaced: how names are compared ("O'Brien-Lee" → "obrien lee"). */
    private static function words(string $text): string
    {
        return Str::squish(preg_replace('/[^\pL\s]+/u', ' ', str_replace("'", '', Str::lower(Str::ascii($text)))));
    }
}
