<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Duitku Merchant Code
    |--------------------------------------------------------------------------
    |
    | The merchant code provided by Duitku.
    |
    */
    'merchant_code' => env('DUITKU_MERCHANT_CODE', ''),

    /*
    |--------------------------------------------------------------------------
    | Duitku API Key
    |--------------------------------------------------------------------------
    |
    | The API key provided by Duitku.
    |
    */
    'api_key' => env('DUITKU_API_KEY', ''),

    /*
    |--------------------------------------------------------------------------
    | Sandbox Mode
    |--------------------------------------------------------------------------
    |
    | Set to true to use the sandbox environment for testing.
    |
    */
    'sandbox_mode' => env('DUITKU_SANDBOX_MODE', true),

    // Payment API and POP only. Disbursement keeps its own signature protocol.
    'signature_mode' => env('DUITKU_SIGNATURE_MODE', 'hmac-sha256'),
    'signature_version' => env('DUITKU_SIGNATURE_VERSION', '1'),
    'verify_callback_status' => env('DUITKU_VERIFY_CALLBACK_STATUS', true),

    /*
    |--------------------------------------------------------------------------
    | Default Expiry Period
    |--------------------------------------------------------------------------
    |
    | The default expiry time for payment requests in minutes.
    |
    */
    'default_expiry' => env('DUITKU_DEFAULT_EXPIRY', 60),

    /*
    |--------------------------------------------------------------------------
    | Duitku Disbursement Config
    |--------------------------------------------------------------------------
    |
    | Required for Disbursement (Transfer Online) features.
    |
    */
    'user_id' => env('DUITKU_USER_ID', ''),
    'email' => env('DUITKU_EMAIL', ''),

    /*
    |--------------------------------------------------------------------------
    | HTTP Client Settings
    |--------------------------------------------------------------------------
    |
    | Configure timeout (seconds) and retry behavior for API requests.
    |
    */
    'timeout' => env('DUITKU_TIMEOUT', 30),
    'retry_times' => env('DUITKU_RETRY_TIMES', 0),
    'retry_sleep' => env('DUITKU_RETRY_SLEEP', 100), // milliseconds
    'batch_concurrency' => env('DUITKU_BATCH_CONCURRENCY', 5),

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    |
    | Set a Laravel log channel to log request metadata without request bodies.
    | Set to null to disable logging.
    |
    */
    'log_channel' => env('DUITKU_LOG_CHANNEL', null),
];
