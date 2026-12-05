<?php

namespace App\Actions\Settings;

use App\Actions\Forms\InstallMeasureForms;
use App\Models\Constant;
use App\Models\ConstantDetail;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

/**
 * Gives an organization the default lookup lists (and the forms of the standard questionnaires its
 * specialties use: InstallMeasureForms). Safe to run again: existing values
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
                'LMFT' => 'LMFT (licensed marriage and family therapist)',
                'LCSW' => 'LCSW (licensed clinical social worker)',
                'LPC' => 'LPC (licensed professional counselor)',
                'LMHC' => 'LMHC (licensed mental health counselor)',
                'PsyD' => 'PsyD (psychologist)',
                'PhD' => 'PhD (psychologist)',
                'AMFT' => 'AMFT (associate marriage and family therapist)',
                'ACSW' => 'ACSW (associate clinical social worker)',
                'APCC' => 'APCC (associate professional clinical counselor)',
            ],
        ],
        'places_of_service' => [
            'name' => 'Places of service',
            'values' => [
                '11' => 'Office',
                '10' => 'Telehealth, client at home',
                '02' => 'Telehealth, client elsewhere',
                '12' => 'Home visit',
                '03' => 'School',
                '99' => 'Other',
            ],
        ],
        'procedure_modifiers' => [
            'name' => 'Procedure modifiers',
            'values' => [
                '95' => 'Video session (synchronous telehealth)',
                '93' => 'Audio-only session',
                'GT' => 'Telehealth (older payers)',
                'HO' => 'Master\'s-level clinician',
                'HJ' => 'Employee assistance program',
            ],
        ],
        'disciplines' => [
            'name' => 'Disciplines',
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
        // what a session is billed as (CPT): the code is the value, the name is the clinic's own short words
        'procedure_codes' => [
            'name' => 'Procedure codes (CPT)',
            'values' => [
                '90791' => 'Diagnostic evaluation (intake)',
                '90832' => 'Psychotherapy, 16-37 min',
                '90834' => 'Psychotherapy, 38-52 min',
                '90837' => 'Psychotherapy, 53 min or more',
                '90846' => 'Family or couples therapy, without the client',
                '90847' => 'Family or couples therapy, with the client',
                '90849' => 'Multiple-family group therapy',
                '90853' => 'Group therapy',
                '90839' => 'Crisis psychotherapy, first 60 min',
                '90840' => 'Crisis psychotherapy, each added 30 min',
                // add-ons (Constant::ADD_ON_PROCEDURE_CODES): billed beside a main code
                '90785' => 'Interactive complexity',
                '90833' => 'Psychotherapy 30 min with an office visit',
                '90836' => 'Psychotherapy 45 min with an office visit',
                '90838' => 'Psychotherapy 60 min with an office visit',
                '99202' => 'New patient office visit, low',
                '99203' => 'New patient office visit, moderate',
                '99204' => 'New patient office visit, high',
                '99212' => 'Established patient office visit, straightforward',
                '99213' => 'Established patient office visit, low',
                '99214' => 'Established patient office visit, moderate',
                '99215' => 'Established patient office visit, high',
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

        (new InstallMeasureForms)->handle($organization);   // and the standard questionnaires its specialties use
    }
}
