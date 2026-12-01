<?php

/*
|--------------------------------------------------------------------------
| UI defaults shared by every screen
|--------------------------------------------------------------------------
*/

return [

    'index' => [
        // Rows per load on every index page; more rows stream in on scroll (infinite scroll).
        'per_page' => (int) env('UI_INDEX_PER_PAGE', 200),
    ],

    // Time zones a US clinic can pick (IANA name => label).
    'timezones' => [
        'America/New_York' => 'Eastern',
        'America/Chicago' => 'Central',
        'America/Denver' => 'Mountain',
        'America/Phoenix' => 'Arizona',
        'America/Los_Angeles' => 'Pacific',
        'America/Anchorage' => 'Alaska',
        'Pacific/Honolulu' => 'Hawaii',
    ],

    // Calendar colours a provider can pick (one per provider, so a day view reads at a glance).
    'provider_colors' => ['#2EC4B6', '#3B82F6', '#7C5CFF', '#FF6B81', '#F59E0B', '#10B981', '#EC4899', '#64748B'],

    // US states and territories for addresses (USPS code => name).
    'us_states' => [
        'AL' => 'Alabama',
        'AK' => 'Alaska',
        'AZ' => 'Arizona',
        'AR' => 'Arkansas',
        'CA' => 'California',
        'CO' => 'Colorado',
        'CT' => 'Connecticut',
        'DE' => 'Delaware',
        'DC' => 'District of Columbia',
        'FL' => 'Florida',
        'GA' => 'Georgia',
        'HI' => 'Hawaii',
        'ID' => 'Idaho',
        'IL' => 'Illinois',
        'IN' => 'Indiana',
        'IA' => 'Iowa',
        'KS' => 'Kansas',
        'KY' => 'Kentucky',
        'LA' => 'Louisiana',
        'ME' => 'Maine',
        'MD' => 'Maryland',
        'MA' => 'Massachusetts',
        'MI' => 'Michigan',
        'MN' => 'Minnesota',
        'MS' => 'Mississippi',
        'MO' => 'Missouri',
        'MT' => 'Montana',
        'NE' => 'Nebraska',
        'NV' => 'Nevada',
        'NH' => 'New Hampshire',
        'NJ' => 'New Jersey',
        'NM' => 'New Mexico',
        'NY' => 'New York',
        'NC' => 'North Carolina',
        'ND' => 'North Dakota',
        'OH' => 'Ohio',
        'OK' => 'Oklahoma',
        'OR' => 'Oregon',
        'PA' => 'Pennsylvania',
        'PR' => 'Puerto Rico',
        'RI' => 'Rhode Island',
        'SC' => 'South Carolina',
        'SD' => 'South Dakota',
        'TN' => 'Tennessee',
        'TX' => 'Texas',
        'UT' => 'Utah',
        'VT' => 'Vermont',
        'VA' => 'Virginia',
        'WA' => 'Washington',
        'WV' => 'West Virginia',
        'WI' => 'Wisconsin',
        'WY' => 'Wyoming',
    ],

];
