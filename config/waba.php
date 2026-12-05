<?php

/**
 * WABA marketing module (WhatsApp Cloud API): WABA master, templates and campaigns.
 * Everything of the module carries the `waba` prefix: tables `waba_*`, routes `admin/waba/*` (names `waba.*`),
 * code under `App\…\Waba`, views under `admin/waba`. Guide: docs/waba-marketing.md.
 */
return [
    // Provider of new WABA accounts: JSCORETECH (wa.jscoretech.com API v2, an API key per number) or META (Cloud API)
    'default_provider' => strtoupper((string) env('WABA_PROVIDER', 'JSCORETECH')) === 'META' ? 'META' : 'JSCORETECH',

    // wa.jscoretech.com API v2: base URL (the API key of each account goes in the X-API-Key header)
    'jscoretech_url' => env('WABA_JSCORETECH_URL', 'https://wa.jscoretech.com/api/v2'),

    // Graph API base URL and the default version for new WABA accounts (each account can override the version).
    // A provider that mirrors the Cloud API (e.g. https://wa.jscoretech.com, once its paths are confirmed) is set here.
    'graph_url' => env('WABA_GRAPH_URL', 'https://graph.facebook.com'),
    'api_version' => env('WABA_API_VERSION', 'v23.0'),

    // live: messages go to the customers. testing: EVERY outgoing WhatsApp message (campaigns, inbox replies, templates,
    // files, test sends) goes to WABA_TEST_NUMBER instead, and nothing is sent while that number is missing.
    // Anything but "live" counts as testing, so a missing or mistyped value never reaches customers.
    'mode' => strtolower(trim((string) env('WABA_MODE', 'testing'))) === 'live' ? 'live' : 'testing',
    'test_number' => env('WABA_TEST_NUMBER'),

    // HTTP timeout (seconds) for one Graph API call
    'timeout' => (int) env('WABA_HTTP_TIMEOUT', 30),

    // Country code put in front of a 10-digit number from an upload / paste (India)
    'default_country_code' => env('WABA_DEFAULT_COUNTRY_CODE', '91'),

    // Recipients sent per queued job run; the job re-queues itself until the campaign is done
    'send_batch_size' => (int) env('WABA_SEND_BATCH_SIZE', 50),

    // Seconds to wait before retrying after Meta's rate limit (error 130429 / 80007)
    'rate_limit_backoff' => (int) env('WABA_RATE_LIMIT_BACKOFF', 60),

    // Largest contact upload (rows) and file size (KB)
    'max_recipients' => (int) env('WABA_MAX_RECIPIENTS', 50000),
    'max_upload_kb' => (int) env('WABA_MAX_UPLOAD_KB', 10240),

    // Meta App ID: needed only to create templates with an image / video / document header (sample upload)
    'app_id' => env('WABA_APP_ID'),

    // Webhook verify token (Meta app → WhatsApp → Configuration); type the same text in Meta
    'webhook_verify_token' => env('WABA_WEBHOOK_VERIFY_TOKEN'),

    // App secret that signs the webhook (X-Hub-Signature-256) when the account has none of its own; with
    // WABA_WEBHOOK_REQUIRE_SIGNATURE=true an unsigned or unknown-account callback is refused (401)
    'app_secret' => env('WABA_APP_SECRET'),
    'require_signature' => (bool) env('WABA_WEBHOOK_REQUIRE_SIGNATURE', false),

    // Minutes to wait for a delivery report before a timed-out (UNCONFIRMED) campaign send may be re-queued
    'reconcile_minutes' => (int) env('WABA_RECONCILE_MINUTES', 15),

    // Days a campaign send counts for: an incoming message from that number within these days belongs to the campaign
    // (opens or links its enquiry); older or no campaign = unassigned, for review in the inbox
    'attribution_days' => (int) env('WABA_ATTRIBUTION_DAYS', 30),

    // Inbox attachments (WhatsApp Cloud API limits): images JPEG / PNG up to 5 MB, documents up to 100 MB
    'attachments' => [
        'image' => ['mimes' => ['jpg', 'jpeg', 'png'], 'max_kb' => 5120],
        'document' => ['mimes' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt'], 'max_kb' => 102400],
    ],

    // Internal chat attachments (local disk only, never sent to WhatsApp)
    'internal_attachment_max_kb' => (int) env('WABA_INTERNAL_ATTACHMENT_MAX_KB', 10240),

    // Template languages offered in the template form (Meta language codes)
    'languages' => [
        'en' => 'English', 'en_US' => 'English (US)', 'en_GB' => 'English (UK)', 'hi' => 'Hindi', 'mr' => 'Marathi',
        'gu' => 'Gujarati', 'pa' => 'Punjabi', 'bn' => 'Bengali', 'ta' => 'Tamil', 'te' => 'Telugu', 'kn' => 'Kannada',
        'ml' => 'Malayalam', 'ur' => 'Urdu',
    ],
];
