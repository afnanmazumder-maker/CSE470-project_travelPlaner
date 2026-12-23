<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    // Public holidays for the countries on a trip (R1 trip page, R5 itinerary). Free, no key needed.
    'nager' => [
        'url' => env('NAGER_URL', 'https://date.nager.at/api/v3'),
        'timeout' => 5,
    ],

    // R11: travel times for the trip map. Works without a key (times are then estimated).
    'openrouteservice' => [
        'url' => env('ORS_URL', 'https://api.openrouteservice.org'),
        'key' => env('ORS_API_KEY'),
        'timeout' => 8,
    ],

    // R12: weather forecasts and last year's weather. Free, no key needed.
    'open_meteo' => [
        'forecast_url' => env('OPEN_METEO_FORECAST_URL', 'https://api.open-meteo.com/v1/forecast'),
        'archive_url' => env('OPEN_METEO_ARCHIVE_URL', 'https://archive-api.open-meteo.com/v1/archive'),
        'timeout' => 8,
    ],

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
    'ai' => [
    'url' => env('AI_SERVICE_URL', 'http://127.0.0.1:8001'),
    ],

];
