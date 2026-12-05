<?php

return [
    /*
    |----------------------------------------------------------------------------
    | Google application name
    |----------------------------------------------------------------------------
    */
    'application_name' => env('GOOGLE_APPLICATION_NAME', ''),

    /*
    |----------------------------------------------------------------------------
    | Google OAuth 2.0 access
    |----------------------------------------------------------------------------
    |
    | Keys for OAuth 2.0 access, see the API console at
    | https://developers.google.com/console
    |
    */
    'client_id' => env('GOOGLE_CLIENT_ID'),
    'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    'redirect_uri' => env('GOOGLE_REDIRECT'),
    'scopes' => [Google_Service_Sheets::DRIVE, Google_Service_Sheets::SPREADSHEETS],
    'access_type' => 'offline',
    'approval_prompt' => 'force',
    'prompt' => 'consent', // "none", "consent", "select_account" default:none

    /*
    |----------------------------------------------------------------------------
    | Google developer key
    |----------------------------------------------------------------------------
    |
    | Simple API access key, also from the API console. Ensure you get
    | a Server key, and not a Browser key.
    |
    */
    'developer_key' => env('GOOGLE_DEVELOPER_KEY'),

    /*
    |----------------------------------------------------------------------------
    | Google service account
    |----------------------------------------------------------------------------
    |
    | Set the credentials JSON's location to use assert credentials, otherwise
    | app engine or compute engine will be used.
    |
    */
    /*
    |----------------------------------------------------------------------------
    | Spreadsheets the imports pull (DEC-221)
    |----------------------------------------------------------------------------
    |
    | The RTO sheet (tabs RTO Manual, HSRP BKN, HSRP CHR, Vaahan (TC0056), TC0281), the Insurance and the
    | Finance sheets (DEC-234; tabs by gid) —
    | App\Services\Sales\Booking\Import\GoogleSheetPullService (DEC-234).
    |
    */
    'sheets' => [
        'rto' => env('GOOGLE_SHEET_RTO', '1pZAC7e7uxc-5nco2ERABj6dWPqfK511m0tQPcXGyhZk'),
        'insurance' => env('GOOGLE_SHEET_INSURANCE', '1n4aJilDZo1WtY0QPYOp9dzQqKHyOJFm6qfA3gewADm4'),
        'finance' => env('GOOGLE_SHEET_FINANCE', '1148dQQ35IOZNwLVeJ-cfXZpnhqFeJu5i5KTaSeDOWsc'),
        // DEC-295: the service add-on sheets — Maxicare Service; Shield and RSA (two tabs of one spreadsheet)
        'maxicare' => env('GOOGLE_SHEET_MAXICARE', '1W6TMUW_BLBVumkyeUanJV8FnBR1NLgTGoTE3HyinRnk'),
        'shield_rsa' => env('GOOGLE_SHEET_SHIELD_RSA', '1xvm3SwO3gD6gTnjiB01USjsfRv4ySTOoZxfcecvoMK8'),
    ],

    'service' => [
        /*
        | Enable service account auth or not.
        */
        'enable' => env('GOOGLE_SERVICE_ENABLED', true),

        /*
         * Path to service account json file. You can also pass the credentials as an array
         * instead of a file path.
         */
        'file' => base_path(env('GOOGLE_SERVICE_ACCOUNT_JSON_LOCATION')),
    ],

    /*
    |----------------------------------------------------------------------------
    | Additional config for the Google Client
    |----------------------------------------------------------------------------
    |
    | Set any additional config variables supported by the Google Client
    | Details can be found here:
    | https://github.com/google/google-api-php-client/blob/master/src/Google/Client.php
    |
    | NOTE: If client id is specified here, it will get over written by the one above.
    |
    */
    'config' => [],
    'post_spreadsheet_id' => env('POST_SPREADSHEET_ID'),
    'post_sheet_id' => env('POST_SHEET_ID'),
];
