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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'pixabay' => [
        'key' => env('PIXABAY_API_KEY'),
    ],

    // Machine translation of database content (see config/db-translation.php).
    // driver: "azure" (Azure AI Translator, free F0 tier = 2M chars/month),
    // "google" (Cloud Translation v2, 500k free chars/month) or "null"
    // (translates nothing; text stays queued and English is shown).
    'translator' => [
        'driver' => env('TRANSLATOR_DRIVER', 'null'),
        'key' => env('TRANSLATOR_KEY'),
        // Azure only: the resource's region (e.g. "centralindia"); leave empty
        // for a global resource.
        'region' => env('TRANSLATOR_REGION'),
        // Stop sending once this many characters were translated this
        // calendar month. Defaults to ~95% of the driver's free allowance.
        'monthly_char_budget' => env('TRANSLATOR_MONTHLY_CHAR_BUDGET'),
    ],

    // Read here (not via env() in controllers/models) so the values survive
    // `php artisan config:cache` - once config is cached, .env is no longer
    // loaded and any env() call outside config/ returns null.

    // Bank Alfalah payment gateway (package subscription checkout).
    'bank_alfalah' => [
        'url' => env('HS_URL'),
        'sso_url' => env('SSO_URL'),
        'key1' => env('KEY1'),
        'key2' => env('KEY2'),
        'channel_id' => env('CHANNEL_ID'),
        'merchant_id' => env('MERCHANT_ID'),
        'store_id' => env('STORE_ID'),
        'merchant_hash' => env('MERCHANT_HASH'),
        'merchant_username' => env('MERCHANT_USERNAME'),
        'merchant_password' => env('MERCHANT_PASSWORD'),
    ],

    // Audit log entries are encrypted with this public key.
    'audit_log' => [
        'rsa_public_key' => env('RSA_PUBLIC_KEY'),
    ],

    // Agent coverage area: swap lat/lng order when reading the polygon.
    'agent_area' => [
        'swap_coordinates' => env('SWAP_CORD', 'true'),
    ],

    // Exchange rates against USD, fetched hourly by `currency:update-rates`.
    // Tried in order until one answers. All are free and need no key.
    'exchange_rates' => [
        'timeout' => 20,
        // Most a rate may move between two runs before it is treated as bad
        // data and skipped (0.5 = 50%). `--force` ignores this.
        'max_change' => 0.5,
        'providers' => [
            ['type' => 'currency_api', 'url' => 'https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/usd.json'],
            ['type' => 'currency_api', 'url' => 'https://latest.currency-api.pages.dev/v1/currencies/usd.json'],
            ['type' => 'er_api', 'url' => 'https://open.er-api.com/v6/latest/USD'],
        ],
    ],

];
