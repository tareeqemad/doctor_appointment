<?php

namespace App\Support\Imports;

use App\Enums\SexAtBirth;
use App\Support\BlindIndex;
use App\Support\UsPhone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * What a row of a client list can fill on a chart, how a column is recognised by its header, and how
 * each value is read (the formats other systems export). A row either reads cleanly into a person or
 * says, in plain words, what is wrong with it.
 */
final class PatientImportFields
{
    /** Field => label shown when matching columns. */
    public const FIELDS = [
        'full_name' => 'Full name',
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'date_of_birth' => 'Date of birth',
        'phone' => 'Mobile phone',
        'email' => 'Email',
        'street' => 'Street address',
        'city' => 'City',
        'state' => 'State',
        'zip' => 'ZIP code',
        'sex' => 'Sex',
        'external_id' => 'ID in the old system',
        'texts_allowed' => 'Agreed to texts (yes / no)',
        'referral' => 'How they found you',
        'provider' => 'Who sees them',
        'status' => 'Active or not',
        'chart_type' => 'One person, or a couple or family',
    ];

    /** What an old system calls a client no longer seen (any other status, or none, is active). */
    private const INACTIVE = ['inactive', 'discharged', 'closed', 'archived', 'former', 'ended', 'false', 'no', 'n', '0'];

    /** What an old system calls a chart shared by a couple or family (its people have their own charts, their own rows). */
    private const SHARED_CHART = ['couple', 'family', 'conjoint', 'couple/family', 'couple / family / conjoint', 'group'];

    /** Header words that mean a field (lower case, letters only). */
    private const ALIASES = [
        'full_name' => ['name', 'fullname', 'clientname', 'patientname', 'client', 'patient'],
        'first_name' => ['firstname', 'first', 'givenname', 'fname'],
        'last_name' => ['lastname', 'last', 'surname', 'familyname', 'lname'],
        'date_of_birth' => ['dateofbirth', 'dob', 'birthdate', 'birthday', 'born'],
        'phone' => ['phone', 'mobile', 'mobilephone', 'cell', 'cellphone', 'phonenumber', 'primaryphone'],
        'email' => ['email', 'emailaddress', 'mail'],
        'street' => ['street', 'streetaddress', 'address', 'addressline', 'addressline1', 'address1'],
        'city' => ['city', 'town'],
        'state' => ['state', 'stateprovince', 'region'],
        'zip' => ['zip', 'zipcode', 'postalcode', 'postcode'],
        'sex' => ['sex', 'gender', 'sexatbirth'],
        'external_id' => ['id', 'clientid', 'patientid', 'recordid', 'mrn', 'chartnumber', 'internalid'],
        'texts_allowed' => ['smsconsent', 'textconsent', 'okaytotext', 'oktotext', 'textsallowed', 'allowtexts', 'sms'],
        'referral' => ['referral', 'referralsource', 'referredby', 'leadsource', 'howdidyouhear', 'howdidyouhearaboutus', 'howtheyfoundus'],
        'provider' => ['practitioner', 'provider', 'therapist', 'clinician', 'counselor', 'coach', 'assignedpractitioner', 'assignedprovider', 'primarypractitioner', 'primaryprovider'],
        'status' => ['status', 'clientstatus', 'patientstatus', 'active'],
        'chart_type' => ['type', 'clienttype', 'charttype'],
    ];

    /** The field a header most likely means, or null. */
    public static function guess(string $header): ?string
    {
        $key = preg_replace('/[^a-z]/', '', Str::lower($header));
        foreach (self::ALIASES as $field => $aliases) {
            if (in_array($key, $aliases, true)) {
                return $field;
            }
        }

        return null;
    }

    /**
     * One row read through the column matching: a person, or what's wrong.
     *
     * @param  array<string, string>  $row  header => value
     * @param  array<string, string>  $mapping  header => field
     * @return array{person: ?array<string, mixed>, error: ?string}
     */
    public static function read(array $row, array $mapping): array
    {
        $value = fn (string $field) => trim((string) ($row[array_search($field, $mapping, true)] ?? ''));
        if (in_array(Str::lower($value('chart_type')), self::SHARED_CHART, true)) {
            return ['person' => null, 'error' => 'A couple\'s or family\'s shared chart: each of them comes in on their own row; then set them up as seen together'];
        }
        [$first, $last] = [$value('first_name'), $value('last_name')];
        if (($first === '' || $last === '') && $value('full_name') !== '') {
            [$first, $last] = self::splitName($value('full_name'));
        }
        if ($first === '' || $last === '') {
            return ['person' => null, 'error' => 'No first and last name'];
        }

        $born = self::date($value('date_of_birth'));
        if ($born === null) {
            return ['person' => null, 'error' => $value('date_of_birth') === '' ? 'No date of birth' : "Can't read the date of birth \"{$value('date_of_birth')}\""];
        }

        $phone = $value('phone') === '' ? null : BlindIndex::normalizePhone($value('phone'));
        if ($phone !== null && ! preg_match('/^\+1\d{10}$/', $phone)) {
            return ['person' => null, 'error' => "Can't read the phone \"{$value('phone')}\" as a US number"];
        }

        $email = Str::lower($value('email'));

        return ['person' => [
            'first_name' => self::name($first),
            'last_name' => self::name($last),
            'date_of_birth' => $born,
            'phone' => $phone,
            'phone_is_mobile' => $phone !== null && UsPhone::canBePersonal($phone),
            'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,   // a bad email is left out, not a reason to skip the client
            'street' => Str::limit(Str::squish($value('street')), 200, '') ?: null,
            'city' => Str::limit(Str::squish($value('city')), 100, '') ?: null,
            'state' => self::state($value('state')),
            'zip' => preg_match('/^\d{5}(-\d{4})?$/', $value('zip')) ? $value('zip') : null,
            'sex' => self::sex($value('sex')),
            'external_id' => $value('external_id') ?: null,
            'texts_allowed' => in_array(Str::lower($value('texts_allowed')), ['yes', 'y', 'true', '1', 'x', 'opt in', 'opted in'], true),
            'referral' => Str::limit(Str::squish($value('referral')), 200, '') ?: null,
            'provider' => Str::squish($value('provider')) ?: null,   // matched to the clinic's providers by name (ImportPatients)
            'is_active' => ! in_array(Str::lower($value('status')), self::INACTIVE, true),
        ], 'error' => null];
    }

    /** "Lee, Jordan" or "Jordan Lee" (the last word is the last name). */
    private static function splitName(string $name): array
    {
        $name = Str::squish($name);
        if (str_contains($name, ',')) {
            [$last, $first] = array_map('trim', explode(',', $name, 2));

            return [$first, $last];
        }
        $parts = explode(' ', $name);

        return count($parts) < 2 ? [$name, ''] : [implode(' ', array_slice($parts, 0, -1)), end($parts)];
    }

    /**
     * A past date in the formats exports use, padded or not (03/21/1987, 3/1/1987, 3/21/87, 1987-03-21,
     * 1987-3-1), as Y-m-d. Two digits of year are this century's when that's not ahead, else the last;
     * four digits are as written (a date ahead is a typo, not read).
     */
    private static function date(string $text): ?string
    {
        [$year, $month, $day] = match (true) {
            (bool) preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4}|\d{2})$#', $text, $us) => [$us[3], $us[1], $us[2]],
            (bool) preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})$#', $text, $iso) => [$iso[1], $iso[2], $iso[3]],
            default => [null, null, null],
        };
        if ($year === null || ! checkdate((int) $month, (int) $day, (int) $year)) {
            return null;
        }
        if (strlen($year) === 2) {
            $year = (int) $year <= (int) now()->format('y') ? 2000 + (int) $year : 1900 + (int) $year;
        }
        $date = CarbonImmutable::create((int) $year, (int) $month, (int) $day);

        return $date->isPast() && $date->year >= 1900 ? $date->toDateString() : null;
    }

    /** A name as written ("McDonald", "O'Brien", "DeShawn" kept); only one all in capitals or all in small letters is put in title case. */
    private static function name(string $text): string
    {
        $name = Str::squish($text);

        return in_array($name, [mb_strtoupper($name), mb_strtolower($name)], true) ? Str::title($name) : $name;
    }

    private static function state(string $text): ?string
    {
        $states = config('ui.us_states');
        $code = Str::upper($text);

        return isset($states[$code]) ? $code : (array_search(Str::title($text), $states, true) ?: null);
    }

    private static function sex(string $text): SexAtBirth
    {
        return match (Str::lower(substr($text, 0, 1))) {
            'f' => SexAtBirth::Female,
            'm' => SexAtBirth::Male,
            default => SexAtBirth::Unknown,
        };
    }
}
