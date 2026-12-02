<?php

namespace App\Support\Patients;

use App\Actions\Messages\ChangeEmailConsent;
use App\Actions\Messages\ChangeTextConsent;
use App\Enums\SexAtBirth;
use App\Models\Patient;
use App\Models\PatientPhone;
use App\Models\Provider;

/**
 * The client details form (components/patients/ClientDetailsModal): what its lists offer, the wording
 * read to a client before they agree to texts or emails, and a client's details as they are now.
 */
final class ClientForm
{
    /** @return array<string, mixed> */
    public static function options(): array
    {
        return [
            'sexes' => enum_options(SexAtBirth::class),
            'genderIdentities' => constants('gender_identities'),
            'languages' => constants('languages'),
            'phoneTypes' => constants('phone_types'),
            'relationships' => constants('contact_relationships'),
            'states' => collect(config('ui.us_states'))->map(fn (string $name, string $code) => ['value' => $code, 'label' => $name])->values()->all(),
            'providers' => Provider::options(),
            'pronouns' => ['she/her', 'he/him', 'they/them'],   // suggestions; they say their own
            'textsDisclosure' => ChangeTextConsent::STAFF_DISCLOSURE,
            'emailDisclosure' => ChangeEmailConsent::DISCLOSURE,
        ];
    }

    /** @return array<string, mixed> the form's fields for an existing client */
    public static function values(Patient $patient): array
    {
        $patient->loadMissing('phones', 'primaryProvider');
        $home = $patient->addresses()->where('is_primary', true)->first();
        $emergency = $patient->contacts()->where('is_emergency_contact', true)->first();
        $phones = $patient->phones->sortByDesc('is_primary')->values();

        return [
            'first_name' => $patient->first_name,
            'middle_name' => $patient->middle_name ?? '',
            'last_name' => $patient->last_name,
            'preferred_name' => $patient->preferred_name ?? '',
            'pronouns' => $patient->pronouns ?? '',
            'date_of_birth' => $patient->date_of_birth->toDateString(),
            'sex_at_birth' => $patient->sex_at_birth->value,
            'gender_identity' => $patient->gender_identity ?? '',
            'preferred_language' => $patient->preferred_language,
            'provider' => $patient->primaryProvider?->ulid ?? '',
            'phones' => $phones->map(fn (PatientPhone $phone) => ['number' => phone_format($phone->number), 'type' => $phone->phone_type, 'texts' => $phone->can_receive_sms])->all(),
            'main' => 0,
            'address' => ['line1' => $home?->address_line1 ?? '', 'line2' => $home?->address_line2 ?? '', 'city' => $home?->city ?? '', 'state' => $home?->state ?? '', 'postal_code' => $home?->postal_code ?? ''],
            'emergency' => ['name' => $emergency?->full_name ?? '', 'relationship' => $emergency?->relationship ?? '', 'phone' => $emergency?->phone ? phone_format($emergency->phone) : ''],
        ];
    }
}
