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
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'hostledger' => [
        'url' => env('HOSTLEDGER_URL', 'https://billing.webxkey.lk'),
        'key' => env('HOSTLEDGER_API_KEY', '9f72d9e2-09f8-4930-9187-e2e9be384b81'),
        'cache_ttl' => (int) env('HOSTLEDGER_CACHE_TTL', 60),
        'simulate_date' => env('HOSTLEDGER_SIMULATE_DATE', ''),
    ],

];
