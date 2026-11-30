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

];
