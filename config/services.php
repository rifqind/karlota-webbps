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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],
    'sso' => [
        'base_url' => env('KEYCLOAK_URL', 'https://accounts.bps.go.id'),
        'realm' => env('REALM', 'pegawai'),
        'client_id' => env('CLIENT_ID', env('SSO_CLIENT_ID')),
        'client_secret' => env('CLIENT_SECRET', env('SSO_CLIENT_SECRET')),
        'redirect_uri' => env('REDIRECT_URI', env('SSO_REDIRECT_URL', 'http://localhost:8000/sso-callback')),
        'legacy_client_id' => env('SSO_CLIENT_ID'),
        'legacy_client_secret' => env('SSO_CLIENT_SECRET'),
    ],

    'nuxt_url' => env('NUXT_URL', 'http://localhost:3000'),

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'base_url' => env('GEMINI_API_BASE_URL'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 90),
    ],

    'orchestra' => [
        'daily_limit_full' => (int) env('ORCHESTRA_DAILY_LIMIT_FULL', 1),
        'daily_limit_single' => (int) env('ORCHESTRA_DAILY_LIMIT_SINGLE', 10),
        'unlimited_users' => array_values(array_filter(array_map(
            fn ($item) => strtolower(trim($item)),
            explode(',', (string) env('ORCHESTRA_UNLIMITED_USERS', 'rifqi.mubarak'))
        ))),
    ],
];
