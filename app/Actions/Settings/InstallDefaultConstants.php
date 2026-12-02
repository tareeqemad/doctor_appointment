<?php

namespace App\Actions\Settings;

use App\Models\Constant;
use App\Models\ConstantDetail;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

/**
 * Gives an organization the default lookup lists. Safe to run again: existing values
 * (and the clinic's edits to them) are kept, missing ones are added.
 *
 * To add a list: add it here, run this for every organization, and read it with constants('code').
 */
class InstallDefaultConstants
{
    /** @var array<string, array{name: string, values: array<string, string>}> */
    public const DEFAULTS = [
        'cancellation_reasons' => [
            'name' => 'Cancellation reasons',
            'values' => [
                'patient_request' => 'Patient request',
                'patient_sick' => 'Patient is sick',
                'schedule_conflict' => 'Schedule conflict',
                'transportation' => 'No transportation',
                'insurance_issue' => 'Insurance issue',
                'provider_unavailable' => 'Provider unavailable',
                'weather' => 'Weather',
                'other' => 'Other',
            ],
        ],
        'contact_relationships' => [
            'name' => 'Contact relationships',
            'values' => [
                'spouse' => 'Spouse',
                'parent' => 'Parent',
                'child' => 'Child',
                'sibling' => 'Sibling',
                'guardian' => 'Legal guardian',
                'caregiver' => 'Caregiver',
                'friend' => 'Friend',
                'other' => 'Other',
            ],
        ],
        'phone_types' => [
            'name' => 'Phone types',
            'values' => [
                'mobile' => 'Mobile',
                'home' => 'Home',
                'work' => 'Work',
            ],
        ],
        'address_types' => [
            'name' => 'Address types',
            'values' => [
                'home' => 'Home',
                'mailing' => 'Mailing',
                'work' => 'Work',
            ],
        ],
        'languages' => [
            'name' => 'Languages',
            'values' => [
                'en' => 'English',
                'es' => 'Spanish',
                'zh' => 'Chinese',
                'vi' => 'Vietnamese',
                'tl' => 'Tagalog',
                'ar' => 'Arabic',
                'fr' => 'French',
                'ko' => 'Korean',
                'ru' => 'Russian',
            ],
        ],
        'gender_identities' => [
            'name' => 'Gender identities',
            'values' => [
                'female' => 'Female',
                'male' => 'Male',
                'transgender_female' => 'Transgender female',
                'transgender_male' => 'Transgender male',
                'non_binary' => 'Non-binary',
                'other' => 'Other',
                'declined' => 'Chose not to disclose',
            ],
        ],
        'provider_credentials' => [
            'name' => 'Provider credentials',
            'values' => [
                'MD' => 'MD',
                'DO' => 'DO',
                'NP' => 'NP',
                'PA' => 'PA',
                'RN' => 'RN',
            ],
        ],
        'specialties' => [
            'name' => 'Specialties',
            'values' => [
                'family_medicine' => 'Family medicine',
                'internal_medicine' => 'Internal medicine',
                'pediatrics' => 'Pediatrics',
                'obstetrics_gynecology' => 'Obstetrics & gynecology',
                'cardiology' => 'Cardiology',
                'dermatology' => 'Dermatology',
                'orthopedics' => 'Orthopedics',
                'psychiatry' => 'Psychiatry',
                'psychology' => 'Psychology',
                'marriage_family_therapy' => 'Marriage & family therapy',
                'mental_health_counseling' => 'Mental health counseling',
                'clinical_social_work' => 'Clinical social work',
            ],
        ],
        'referral_sources' => [
            'name' => 'Referral sources',
            'values' => [
                'psychology_today' => 'Psychology Today',
                'search' => 'Google or your website',
                'another_provider' => 'Another provider',
                'current_client' => 'A current client',
                'friend_family' => 'Friend or family',
                'insurance_directory' => 'Insurance directory',
                'social_media' => 'Social media',
                'other' => 'Other',
            ],
        ],
        'ended_care_reasons' => [
            'name' => 'Reasons care ended',
            'values' => [
                'finished_treatment' => 'Finished treatment',
                'moved' => 'Moved away',
                'cost' => 'Cost',
                'not_a_fit' => 'Not a good fit',
                'referred_out' => 'Referred to someone else',
                'schedule' => "Schedule didn't work",
                'stopped_responding' => 'Stopped responding',
                'other' => 'Other',
            ],
        ],
    ];

    public function handle(Organization $organization): void
    {
        DB::transaction(function () use ($organization) {
            foreach (self::DEFAULTS as $code => $list) {
                $constant = Constant::firstOrCreate(['code' => $code], ['name' => $list['name']]);

                $position = 0;
                foreach ($list['values'] as $valueCode => $name) {
                    ConstantDetail::firstOrCreate(
                        ['organization_id' => $organization->id, 'constant_id' => $constant->id, 'code' => $valueCode],
                        ['name' => $name, 'sort_order' => $position += 10],
                    );
                }
            }
        });
    }
}
