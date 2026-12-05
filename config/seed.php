<?php

/*
| Initial seed (DEC-193): where the owner's source workbooks are read from at run time. The folder is git-ignored —
| the workbooks hold personal and business data and are never committed. Keyword values and site settings come from
| the committed files in database/seeders/data/.
*/

return [
    'source' => env('SEED_SOURCE_DIR', base_path('docs/source-data')),

    'files' => [
        'masters' => 'masterdata.xlsx',
        'users' => 'user-data.xlsx',
        'pricing' => 'Vehicle-Pricing.xlsx',   // DEC-253: the four master workbooks; a step reads whichever workbook has its sheets
        'accessories' => 'Accessories-Price.xlsx',
    ],

    'data' => database_path('seeders/data'),

    /*
    | DEC-216 / D-13: the reset card on System → House-keeping. Off by default on a `production` environment (UAT runs as
    | production too: set XL_RESET_SCREEN=true there to allow it); the production site itself is always refused, whatever
    | the switch says (`production_hosts`, matched against APP_URL).
    */
    'reset_screen' => (bool) env('XL_RESET_SCREEN', env('APP_ENV', 'production') !== 'production'),
    'production_hosts' => ['crm.xceler8.in'],
];
