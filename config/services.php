<?php

declare(strict_types=1);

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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'github' => [
        'client_id' => env('GITHUB_CLIENT_ID'),
        'client_secret' => env('GITHUB_CLIENT_SECRET'),
        'redirect' => '/auth/callback/github',
    ],

    'fathom' => [
        'site_id' => env('FATHOM_ANALYTICS_SITE_ID'),
    ],

    'discord' => [
        'invite_url' => env('DISCORD_INVITE_URL'),
    ],

    'ideal_postcodes' => [
        'api_key' => env('IDEAL_POSTCODES_API_KEY'),
        'base_url' => env('IDEAL_POSTCODES_BASE_URL', 'https://api.ideal-postcodes.co.uk'),
        'timeout' => (int) env('IDEAL_POSTCODES_TIMEOUT', 5),
        'cache_ttl' => (int) env('IDEAL_POSTCODES_CACHE_TTL', 86400),
    ],

    'yeastar' => [
        'api_key' => env('YEASTAR_API_KEY'),
        'team_id' => env('YEASTAR_TEAM_ID'),
        'misdial_seconds' => (int) env('YEASTAR_MISDIAL_SECONDS', 10),
        'unmatched_retention_days' => (int) env('YEASTAR_UNMATCHED_RETENTION_DAYS', 90),
        // Ring group number reception transfers to for "any free liaison".
        'liaison_ring_group' => env('YEASTAR_LIAISON_RING_GROUP'),
    ],

    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'team_id' => env('STRIPE_DONATIONS_TEAM_ID'),
        'fee_percent' => (float) env('STRIPE_FEE_PERCENT', 1.2),
        'fee_fixed_pence' => (int) env('STRIPE_FEE_FIXED_PENCE', 20),
    ],
];
