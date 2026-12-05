<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // DEC-198: PIN look-ups (India Post) — App\Services\Platform\Postal\PostalService is the only caller
    'postal' => [
        'url' => env('POSTAL_API_URL', 'https://api.postalpincode.in/pincode'),
        'timeout' => (int) env('POSTAL_API_TIMEOUT', 8),
        'cache_days' => (int) env('POSTAL_CACHE_DAYS', 30),
        // BUG-343: India Post drops requests with Guzzle's default user agent
        'user_agent' => env('POSTAL_USER_AGENT', 'Mozilla/5.0 (compatible; PostalLookup/1.0)'),
    ],

];
