<?php

return [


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

    'cloudinary' => [
        'cloud_name' => env('CLOUDINARY_CLOUD_NAME'),
        'api_key' => env('CLOUDINARY_API_KEY'),
        'api_secret' => env('CLOUDINARY_API_SECRET'),
    ],

    'bakong' => [
        'api_url' => env('BAKONG_API_URL', 'https://api-bakong.nbc.gov.kh'),
        'token' => env('BAKONG_API_KEY'),
        'merchant' => [
            'bakong_id' => env('BAKONG_MERCHANT_ID', env('BAKONG_ACCOUNT_ID')),
            'name' => env('BAKONG_MERCHANT_NAME', env('BAKONG_RECEIVER_NAME')),
            'city' => env('BAKONG_MERCHANT_CITY', env('BAKONG_RECEIVER_CITY', 'PHNOM PENH')),
            'acquiring_bank' => env('BAKONG_ACQUIRING_BANK'),
        ],
        'currency' => env('BAKONG_CURRENCY', 'USD'),
        'is_test' => (bool) env('BAKONG_IS_TEST', false),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
    ],

    'hotel' => [
        // Hour of day (0-23) at which reservations are automatically checked in / out.
        'check_in_hour' => (int) env('HOTEL_CHECK_IN_HOUR', 12),
        'check_out_hour' => (int) env('HOTEL_CHECK_OUT_HOUR', 12),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
        'frontend_url' => env('FRONTEND_URL'),
    ],
];
