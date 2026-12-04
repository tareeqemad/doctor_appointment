<?php

namespace App\Actions\Patients;

use App\Actions\Messages\ChangeEmailConsent;
use App\Actions\Messages\ChangeTextConsent;
use App\Enums\Channel;
use App\Enums\ConsentSource;
use App\Models\Patient;
use App\Models\Provider;
use App\Support\BlindIndex;
use App\Support\Patients\Mrn;
use Illuminate\Support\Facades\DB;

/**
 * Keeps a client's details as staff entered them: a new chart, or changes to one. Their numbers are
 * kept by number, so one that stays keeps what it agreed to; a new number takes texts only once they
 * agreed to it, each change of consent recorded (ChangeTextConsent::byStaff). Their home address and
 * emergency contact are one each, cleared when left empty. A new client's email is kept, and takes
 * emails only if they agreed (ChangeEmailConsent).
 */
class SaveClient
{
    public function __construct(private ChangeTextConsent $textConsent, private ChangeEmailConsent $emailConsent) {}

    /** @param  array<string, mixed>  $details  as SaveClientRequest (staff) or SavePortalDetailsRequest (the client, $source portal) validated them */
    public function handle(?Patient $patient, array $details, ConsentSource $source = ConsentSource::Staff): Patient
    {
        return DB::transaction(function () use ($patient, $details, $source) {
            $isNew = $patient === null;
            $patient ??= new Patient(['mrn' => Mrn::next(), 'preferred_contact_channel' => Channel::Sms]);
            $patient->fill([
                // what they give themselves on the portal may not be known yet: the chart keeps its defaults
                ...array_filter(array_intersect_key($details, array_flip(['sex_at_birth', 'preferred_language'])), fn ($value) => $value !== null),
                ...array_intersect_key($details, array_flip(['first_name', 'middle_name', 'last_name', 'preferred_name', 'pronouns', 'date_of_birth', 'gender_identity', 'minor_messages'])),
            ]);
            if (array_key_exists('provider', $details)) {   // staff choose it; the client's own details (the portal) never do
                $patient->primary_provider_id = $details['provider'] ? Provider::where('ulid', $details['provider'])->value('id') : null;
            }
            $patient->save();

            $this->keepPhones($patient, $details['phones'] ?? [], (int) ($details['main'] ?? 0), $source);
            $this->keepAddress($patient, $details['address'] ?? []);
            $this->keepEmergencyContact($patient, $details['emergency'] ?? []);
            if (array_key_exists('guardians', $details)) {
                $this->keepGuardians($patient, $details['guardians']);
            }
            if ($isNew && filled($details['email'] ?? null)) {
                ($details['email_agreed'] ?? false)
                    ? $this->emailConsent->agree($patient, $details['email'], insteadOfTexts: false)
                    : $patient->emails()->create(['email' => $details['email'], 'is_primary' => true]);
            }

            return $patient;
        });
    }

    /** @param  list<array{number: string, type: string, texts?: bool}>  $phones */
    private function keepPhones(Patient $patient, array $phones, int $main, ConsentSource $source): void
    {
        $kept = $patient->phones()->get()->keyBy('number_hash');
        $hashes = array_map(fn (array $phone) => BlindIndex::phone($phone['number'], $patient->organization_id), $phones);

        // gone first, and no main for a moment: a new main never meets the old one (one_primary)
        $kept->except($hashes)->each->delete();
        $patient->phones()->where('is_primary', true)->get()->each->update(['is_primary' => false]);

        foreach ($phones as $i => $row) {
            $phone = $kept->get($hashes[$i]) ?? $patient->phones()->make(['number' => $row['number'], 'can_receive_sms' => false]);
            $phone->fill(['phone_type' => $row['type'], 'is_primary' => $i === $main])->save();

            $agrees = (bool) ($row['texts'] ?? false);
            if ($agrees !== $phone->can_receive_sms) {
                $this->textConsent->byStaff($phone->setRelation('patient', $patient), $agrees, $source);
            }
        }
    }

    /** @param  array<string, ?string>  $address */
    private function keepAddress(Patient $patient, array $address): void
    {
        $home = $patient->addresses()->where('is_primary', true)->first();
        if (collect($address)->filter()->isEmpty()) {
            $home?->delete();

            return;
        }

        ($home ?? $patient->addresses()->make(['is_primary' => true]))->fill([
            'address_type' => 'home',
            'address_line1' => $address['line1'] ?? null,
            'address_line2' => $address['line2'] ?? null,
            'city' => $address['city'] ?? null,
            'state' => $address['state'] ?? null,
            'postal_code' => $address['postal_code'] ?? null,
        ])->save();
    }

    /**
     * Their guardians, in order: each keeps when they agreed to texts or emails while their number or
     * address stays; agreeing anew (or with a new number or address) is recorded as of now.
     *
     * @param  list<array{name: string, relationship: string, phone: ?string, email: ?string, texts: bool, emails: bool}>  $guardians
     */
    private function keepGuardians(Patient $patient, array $guardians): void
    {
        $kept = $patient->guardians()->get();
        $kept->slice(count($guardians))->each->delete();

        foreach ($guardians as $i => $row) {
            $guardian = $kept->get($i) ?? $patient->contacts()->make(['is_guardian' => true]);
            $samePhone = $guardian->phone === $row['phone'];
            $sameEmail = $guardian->email === $row['email'];
            $guardian->fill([
                'full_name' => $row['name'],
                'relationship' => $row['relationship'],
                'phone' => $row['phone'],
                'email' => $row['email'],
                'texts_agreed_at' => $row['texts'] ? ($samePhone ? $guardian->texts_agreed_at ?? now() : now()) : null,
                'emails_agreed_at' => $row['emails'] ? ($sameEmail ? $guardian->emails_agreed_at ?? now() : now()) : null,
            ])->save();
        }
    }

    /** @param  array<string, ?string>  $contact */
    private function keepEmergencyContact(Patient $patient, array $contact): void
    {
        $emergency = $patient->contacts()->where('is_emergency_contact', true)->where('is_guardian', false)->first();
        if (blank($contact['name'] ?? null)) {
            $emergency?->delete();

            return;
        }

        ($emergency ?? $patient->contacts()->make(['is_emergency_contact' => true, 'is_guardian' => false]))->fill([
            'full_name' => $contact['name'],
            'relationship' => $contact['relationship'],
            'phone' => $contact['phone'] ?? null,
        ])->save();
    }
}
