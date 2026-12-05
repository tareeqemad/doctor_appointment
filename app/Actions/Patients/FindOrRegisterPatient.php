<?php

namespace App\Actions\Patients;

use App\Enums\ConsentPurpose;
use App\Enums\ConsentSource;
use App\Enums\ConsentType;
use App\Models\Patient;
use App\Support\BlindIndex;
use App\Support\Patients\Mrn;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The patient someone describes when they book themselves: an existing chart when the name, date of
 * birth and phone number all match one (never a looser match: a wrong chart is worse than a duplicate
 * staff can merge), otherwise a new patient with that phone, email and home state. Text-message
 * consent is recorded with the wording version they agreed to.
 *
 * A client under 18 is booked by their parent or guardian: the phone, email and consent given are the
 * guardian's, kept on the guardian (who then gets the clinic's messages as the clinic sets it for the
 * client's age), never as the child's own.
 */
class FindOrRegisterPatient
{
    /** Version of the text-message consent wording shown on the booking page. */
    public const SMS_DISCLOSURE_VERSION = 'booking-2026-12';

    /** @param  array{first_name: string, last_name: string, date_of_birth: string, phone: string, email: ?string, state: ?string, sms_consent: bool, referral_source?: ?string, guardian?: ?array{name: string, relationship: string}}  $person */
    public function handle(array $person, ConsentSource $source): Patient
    {
        return DB::transaction(function () use ($person, $source) {
            $patient = $this->find($person) ?? $this->register($person);

            if (isset($person['guardian'])) {
                $this->keepGuardian($patient, $person);
            } elseif ($person['sms_consent']) {
                $patient->consents()->create([
                    'consent_type' => ConsentType::Sms,
                    'purpose' => ConsentPurpose::Appointment,
                    'is_granted' => true,
                    'disclosure_version' => self::SMS_DISCLOSURE_VERSION,
                    'source' => $source,
                    'decided_at' => now(),
                ]);
            }

            return $patient;
        });
    }

    /**
     * The chart whose name, date of birth and phone all match, if there is one (for a client under 18,
     * the phone may be their guardian's).
     *
     * @param  array{first_name: string, last_name: string, date_of_birth: string, phone: string}  $person
     */
    public function find(array $person): ?Patient
    {
        return Patient::query()
            ->whereDate('date_of_birth', $person['date_of_birth'])
            ->whereRaw('lower(last_name) = ?', [Str::lower($person['last_name'])])
            ->whereRaw('lower(first_name) = ?', [Str::lower($person['first_name'])])
            ->onNumber(BlindIndex::phone($person['phone']))
            ->first();
    }

    private function register(array $person): Patient
    {
        $patient = Patient::create([
            'mrn' => Mrn::next(),
            'first_name' => $person['first_name'],
            'last_name' => $person['last_name'],
            'date_of_birth' => $person['date_of_birth'],
            'preferred_contact_channel' => 'sms',
            'referral_source' => $person['referral_source'] ?? null,   // only a new chart: an existing client's story stays theirs
        ]);

        if (isset($person['guardian'])) {
            return $patient;   // the number and the address are the guardian's: keepGuardian()
        }
        $patient->phones()->create(['phone_type' => 'mobile', 'number' => $person['phone'], 'is_primary' => true, 'can_receive_sms' => $person['sms_consent']]);
        if ($person['email']) {
            $patient->emails()->create(['email' => $person['email'], 'is_primary' => true]);
        }
        if ($person['state']) {
            $patient->addresses()->create(['address_type' => 'home', 'state' => $person['state'], 'is_primary' => true]);
        }

        return $patient;
    }

    /**
     * The guardian who booked: added when this number isn't one of the client's guardians yet; agreeing
     * to texts now counts from now, and an earlier yes is kept (a later no comes by STOP or from staff).
     *
     * @param  array{phone: string, email: ?string, sms_consent: bool, guardian: array{name: string, relationship: string}}  $person
     */
    private function keepGuardian(Patient $patient, array $person): void
    {
        $guardian = $patient->guardians()->where('phone_hash', BlindIndex::phone($person['phone'], $patient->organization_id))->first()
            ?? $patient->contacts()->make(['is_guardian' => true, 'full_name' => Str::squish($person['guardian']['name']), 'relationship' => $person['guardian']['relationship'], 'phone' => $person['phone']]);

        $guardian->email ??= $person['email'];
        if ($person['sms_consent']) {
            $guardian->texts_agreed_at ??= now();
        }
        $guardian->save();
    }
}
