<?php

namespace App\Actions\Imports;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentSource;
use App\Enums\ConsentType;
use App\Enums\IdentifierType;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Enums\PatientStatus;
use App\Models\DataImport;
use App\Models\DataImportRow;
use App\Models\Patient;
use App\Models\PatientIdentifier;
use App\Models\Provider;
use App\Support\BlindIndex;
use App\Support\Imports\PatientImportFields;
use App\Support\Patients\Mrn;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The checked rows become charts (CheckPatientImport left them Pending), in batches, each batch in
 * its own transaction: a failure keeps what was imported and the rest can be run again. Every chart
 * keeps its id in the old system (a patient identifier), and so does a client who was already on file.
 *
 * Texts are allowed only where the list says the client agreed (TCPA: consent isn't assumed), and
 * only on a number that can get texts; the consent is recorded as from the import.
 */
class ImportPatients
{
    private const BATCH = 200;

    /** The consent wording an imported "agreed to texts" stands for: the clinic's earlier system. */
    public const CONSENT_VERSION = 'import';

    /** @var Collection<int, list<string>>|null the clinic's providers' names, as lower-case words, by id */
    private ?Collection $providers = null;

    /** @var Collection<string, string>|null the clinic's referral sources, by lower-case name and by code */
    private ?Collection $referralSources = null;

    public function __construct(private RecordAuditEvent $audit) {}

    public function handle(DataImport $import): int
    {
        $mapping = $import->settings['mapping'];   // the matching this list was checked with, nothing else
        $import->update(['status' => ImportStatus::Importing, 'started_at' => $import->started_at ?? now()]);

        $imported = 0;
        $done = 0;
        $import->progress(0);
        DataImportRow::query()->where('data_import_id', $import->id)->where('status', ImportRowStatus::Pending)
            ->chunkById(self::BATCH, function ($rows) use ($import, $mapping, &$imported, &$done) {
                DB::transaction(function () use ($rows, $import, $mapping, &$imported) {
                    DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['mrn:'.tenant_id()]);   // chart numbers: one writer at a time
                    $number = Mrn::highest();
                    foreach ($rows as $row) {
                        $person = PatientImportFields::read($row->raw_data, $mapping)['person'];
                        // on file since the check (the same list imported twice, or a chart made by hand): linked, not made twice
                        if (($onFile = CheckPatientImport::onFile($person)) !== null) {
                            $row->update(['status' => ImportRowStatus::Skipped, 'error_message' => "Already on file ({$onFile->mrn})", 'record_type' => 'patient', 'record_id' => $onFile->id]);

                            continue;
                        }
                        $patient = $this->chart($person, Mrn::format(++$number), $import);
                        $row->update(['status' => ImportRowStatus::Imported, 'record_type' => 'patient', 'record_id' => $patient->id]);
                        $imported++;
                    }
                });
                $import->progress($done += $rows->count());
            });

        // a client already on file keeps the old system's id too, so later lists match them
        DataImportRow::query()->where('data_import_id', $import->id)->where('status', ImportRowStatus::Skipped)->whereNotNull('record_id')
            ->chunkById(self::BATCH, fn ($rows) => $rows->each(function (DataImportRow $row) use ($import, $mapping) {
                $externalId = PatientImportFields::read($row->raw_data, $mapping)['person']['external_id'] ?? null;
                $externalId && $this->reference($row->record_id, $externalId, $import);
            }));

        $import->update(['status' => ImportStatus::Done, 'finished_at' => now()]);
        $this->audit->handle(AuditAction::Create, $import, changes: ['charts' => $imported]);

        return $imported;
    }

    /** @param  array<string, mixed>  $person */
    private function chart(array $person, string $mrn, DataImport $import): Patient
    {
        $patient = Patient::create([
            'mrn' => $mrn,
            'first_name' => $person['first_name'],
            'last_name' => $person['last_name'],
            'date_of_birth' => $person['date_of_birth'],
            'sex_at_birth' => $person['sex'],
            'preferred_contact_channel' => $person['phone'] ? 'sms' : null,
            'primary_provider_id' => $this->providerNamed($person['provider'] ?? null),
            'status' => ($person['is_active'] ?? true) ? PatientStatus::Active : PatientStatus::Inactive,
            ...$this->referral($person['referral'] ?? null),
        ]);
        $takesTexts = $person['texts_allowed'] && $person['phone_is_mobile'];
        if ($person['phone']) {
            $patient->phones()->create(['phone_type' => $person['phone_is_mobile'] ? 'mobile' : 'home', 'number' => $person['phone'], 'is_primary' => true, 'can_receive_sms' => $takesTexts]);
        }
        if ($person['email']) {
            $patient->emails()->create(['email' => $person['email'], 'is_primary' => true]);
        }
        if ($person['state'] || ($person['street'] ?? null) || ($person['city'] ?? null)) {
            $patient->addresses()->create([
                'address_type' => 'home', 'address_line1' => $person['street'] ?? null, 'city' => $person['city'] ?? null,
                'state' => $person['state'], 'postal_code' => $person['zip'] ?? null, 'is_primary' => true,
            ]);
        }
        if ($takesTexts) {
            $patient->consents()->create([
                'consent_type' => ConsentType::Sms, 'purpose' => ConsentPurpose::Appointment, 'is_granted' => true,
                'disclosure_version' => self::CONSENT_VERSION, 'source' => ConsentSource::Import, 'decided_at' => now(),
            ]);
        }
        if ($person['external_id']) {
            $this->reference($patient->id, $person['external_id'], $import);
        }

        return $patient;
    }

    /**
     * The clinic's provider an old system's name means: whatever surrounds it ("Dr. Danielle Szasz", "Szasz,
     * Danielle, LMFT", "Danielle Szasz LMFT"), the one provider whose first and last names are both in it;
     * none, or two, and the chart is left without one, to set by hand.
     */
    private function providerNamed(?string $name): ?int
    {
        if ($name === null) {
            return null;
        }
        $words = fn (string $text) => array_filter(explode(' ', Str::squish(preg_replace('/[^a-z]+/', ' ', Str::lower(Str::ascii($text))))));
        $this->providers ??= Provider::all(['id', 'first_name', 'last_name'])->mapWithKeys(fn (Provider $provider) => [$provider->id => [...$words($provider->first_name), ...$words($provider->last_name)]]);
        $given = $words($name);
        $matches = $this->providers->filter(fn (array $names) => array_diff($names, $given) === []);

        return $matches->count() === 1 ? $matches->keys()->first() : null;
    }

    /**
     * "Psychology Today" in the file is the clinic's own source of that name; anything else is "Other",
     * with the file's words kept as the note.
     *
     * @return array{referral_source?: string, referral_note?: string}
     */
    private function referral(?string $text): array
    {
        if ($text === null) {
            return [];
        }
        $this->referralSources ??= collect(constants('referral_sources'))->mapWithKeys(fn (array $source) => [Str::lower($source['label']) => $source['value'], $source['value'] => $source['value']]);
        $code = $this->referralSources->get(Str::lower($text)) ?? $this->referralSources->get(Str::snake(Str::lower($text)));

        return $code !== null ? ['referral_source' => $code] : ['referral_source' => 'other', 'referral_note' => $text];
    }

    /** The client's id in the old system, kept (encrypted, searchable by its blind index) on their chart; an id already on a chart stays where it is. */
    private function reference(int $patientId, string $externalId, DataImport $import): void
    {
        $externalId = mb_substr(trim($externalId), 0, 100);
        $hash = BlindIndex::value($externalId, tenant_id());
        if (PatientIdentifier::query()->where('identifier_type', IdentifierType::ExternalSystemId)->where('source_system', $import->source_system_name)->where('value_hash', $hash)->exists()) {
            return;
        }
        PatientIdentifier::create([
            'organization_id' => tenant_id(),
            'patient_id' => $patientId,
            'identifier_type' => IdentifierType::ExternalSystemId,
            'source_system' => $import->source_system_name,
            'value' => $externalId,
        ]);
    }
}
