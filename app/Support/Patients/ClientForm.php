<?php

namespace App\Support\Patients;

use App\Actions\Messages\ChangeEmailConsent;
use App\Actions\Messages\ChangeTextConsent;
use App\Enums\Feature;
use App\Enums\MinorMessages;
use App\Enums\Permission;
use App\Enums\SexAtBirth;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Models\PatientContact;
use App\Models\PatientPhone;
use App\Models\Provider;

/**
 * The client details form (components/patients/ClientDetailsModal): what its lists offer, the wording
 * read to a client before they agree to texts or emails, and a client's details as they are now.
 */
final class ClientForm
{
    /**
     * The form for an existing client: their values, and the lists with any choice of theirs the clinic
     * since took off them (still theirs, shown as no longer listed).
     *
     * @return array<string, mixed>
     */
    public static function forClient(Patient $patient): array
    {
        $values = self::values($patient);
        $options = self::options();
        $keep = fn (array $list, string $name, array $codes) => [...$list, ...collect($codes)->filter()->unique()->reject(fn (string $code) => collect($list)->contains('value', $code))
            ->map(fn (string $code) => ['value' => $code, 'label' => constant_name($name, $code).' (no longer listed)'])->values()->all()];

        return [
            ...$options,
            'values' => $values,
            'genderIdentities' => $keep($options['genderIdentities'], 'gender_identities', [$values['gender_identity']]),
            'languages' => $keep($options['languages'], 'languages', [$values['preferred_language']]),
            'phoneTypes' => $keep($options['phoneTypes'], 'phone_types', array_column($values['phones'], 'type')),
            'relationships' => $keep($options['relationships'], 'contact_relationships', [$values['emergency']['relationship'], ...array_column($values['guardians'], 'relationship')]),
        ];
    }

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
            // a therapist adding a client: theirs by default (the front desk picks)
            'me' => auth('web')->user()?->provider?->ulid,
            // "Create and book": the booking opens with the new client picked
            'canBook' => (bool) auth('web')->user()?->can(Permission::AppointmentsBook->value),
            // a new client with only a name and an email: invited to the client portal, they give the rest themselves
            'canInvite' => clinic_has(Feature::ClientPortal),
            'pronouns' => ['she/her', 'he/him', 'they/them'],   // suggestions; they say their own
            // a client under 18: who their messages go to, as the clinic sets it for their age (the form shows it as the default)
            'minorChoices' => MinorMessages::options(),
            'adultAge' => Patient::ADULT_AGE,
            'minorDefaults' => ['child' => OrganizationSettings::current()->minor_messages_child->value, 'teen' => OrganizationSettings::current()->minor_messages_teen->value, 'teen_from_age' => OrganizationSettings::current()->teen_from_age],
            'textsDisclosure' => ChangeTextConsent::STAFF_DISCLOSURE,
            'emailDisclosure' => ChangeEmailConsent::DISCLOSURE,
        ];
    }

    /**
     * The form's fields for an existing client, with `version`: what they were as it opened, so a save
     * over someone else's changes since is refused (fingerprint) rather than undoing them.
     *
     * @return array<string, mixed>
     */
    public static function values(Patient $patient): array
    {
        $values = self::fields($patient);

        return [...$values, 'version' => self::hash($values)];
    }

    /** What the client's details are now, as the form's version says them. */
    public static function fingerprint(Patient $patient): string
    {
        return self::hash(self::fields($patient->fresh()));
    }

    /** @param  array<string, mixed>  $values */
    private static function hash(array $values): string
    {
        return hash('sha256', json_encode($values));
    }

    /** @return array<string, mixed> */
    private static function fields(Patient $patient): array
    {
        $patient->loadMissing('phones', 'primaryProvider');
        $home = $patient->addresses()->where('is_primary', true)->first();
        $emergency = $patient->contacts()->where('is_emergency_contact', true)->where('is_guardian', false)->first();
        $phones = $patient->phones->sortByDesc('is_primary')->values();

        return [
            'first_name' => $patient->first_name,
            'middle_name' => $patient->middle_name ?? '',
            'last_name' => $patient->last_name,
            'preferred_name' => $patient->preferred_name ?? '',
            'pronouns' => $patient->pronouns ?? '',
            'date_of_birth' => $patient->date_of_birth?->toDateString(),
            'sex_at_birth' => $patient->sex_at_birth->value,
            'gender_identity' => $patient->gender_identity ?? '',
            'preferred_language' => $patient->preferred_language,
            'provider' => $patient->primaryProvider?->ulid ?? '',
            'phones' => $phones->map(fn (PatientPhone $phone) => ['number' => phone_format($phone->number), 'type' => $phone->phone_type, 'texts' => $phone->can_receive_sms])->all(),
            'main' => 0,
            'address' => ['line1' => $home?->address_line1 ?? '', 'line2' => $home?->address_line2 ?? '', 'city' => $home?->city ?? '', 'state' => $home?->state ?? '', 'postal_code' => $home?->postal_code ?? ''],
            'emergency' => ['name' => $emergency?->full_name ?? '', 'relationship' => $emergency?->relationship ?? '', 'phone' => $emergency?->phone ? phone_format($emergency->phone) : ''],
            'guardians' => $patient->guardians()->get()->map(fn (PatientContact $guardian) => [
                'name' => $guardian->full_name,
                'relationship' => $guardian->relationship,
                'phone' => $guardian->phone ? phone_format($guardian->phone) : '',
                'email' => $guardian->email ?? '',
                'texts' => $guardian->texts_agreed_at !== null,
                'emails' => $guardian->emails_agreed_at !== null,
            ])->all(),
            'minor_messages' => $patient->minor_messages?->value ?? '',
        ];
    }
}
