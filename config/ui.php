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

];
