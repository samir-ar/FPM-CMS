<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Stripe, Mailgun, SparkPost and others. This file provides a sane
    | default location for this type of information, allowing packages
    | to have a conventional place to find your various credentials.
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

    'sparkpost' => [
        'secret' => env('SPARKPOST_SECRET'),
    ],

    'stripe' => [
        'model' => App\User::class,
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook' => [
            'secret' => env('STRIPE_WEBHOOK_SECRET'),
            'tolerance' => env('STRIPE_WEBHOOK_TOLERANCE', 300),
        ],
    ],

    'netcommerce' => [
        'iPay' => [
            'merchant_nb' 	=> env('IPAY_NET_MERCHANT_NB'),
            'merchant_key' 	=> env('IPAY_NET_MERCHANT_KEY'),
            'url'	=> env('IPAY_NET_URL'),
            'mode' => env('IPAY_NET_MERCHANT_MODE'),
            'saop_url' => env('IPAY_NET_SOAP_URL'),
        ],

        'bill' => [
            'merchant_nb' 	=> env('BILL_NET_MERCHANT_NB'),
            'merchant_key' 	=> env('BILL_NET_MERCHANT_KEY'),
            'url'	=> env('BILL_NET_URL'),
            'mode' => env('BILL_NET_MERCHANT_MODE'),
            'saop_url' => env('BILL_NET_SOAP_URL'),

        ]
    ],

    'facebook' => [
        'page_id' => env('FACEBOOK_PAGE_ID'),
        'token' => env('FACEBOOK_TOKEN'),
    ],

    'instagram' => [
        'user_id' => env('INSTAGRAM_USER_ID'),
        'token' => env('INSTAGRAM_TOKEN'),
    ],

    'google_play' => [
        'package_name' => env('GOOGLE_PLAY_PACKAGE_NAME', 'com.microbits.fpm'),
        'credentials_path' => env('GOOGLE_PLAY_CREDENTIALS_PATH', storage_path('app/credentials/google-play-reporting.json')),
        'stats_bucket' => env('GOOGLE_PLAY_STATS_BUCKET', 'pubsite_prod_8017453829340598667'),
        'oauth_client_path' => env('GOOGLE_PLAY_OAUTH_CLIENT_PATH', storage_path('app/credentials/google-oauth-client.json')),
        'stats_refresh_token' => env('GOOGLE_PLAY_STATS_REFRESH_TOKEN'),
    ],

    'app_store_connect' => [
        'issuer_id' => env('APP_STORE_CONNECT_ISSUER_ID'),
        'key_id' => env('APP_STORE_CONNECT_KEY_ID'),
        'private_key_path' => env('APP_STORE_CONNECT_PRIVATE_KEY_PATH', storage_path('app/credentials/AuthKey_' . env('APP_STORE_CONNECT_KEY_ID') . '.p8')),
        'app_id' => env('APP_STORE_CONNECT_APP_ID', '1083351430'),
        'bundle_id' => env('APP_STORE_CONNECT_BUNDLE_ID', 'com.microbits.fpm'),
    ],

    // SMS provider used for the login codes. The values come only from .env.
    'sms' => [
        'url' => env('SMS_URL', 'https://globesms.net/smshub/api.php'),
        'username' => env('SMS_USERNAME'),
        'password' => env('SMS_PASSWORD'),
        'from' => env('SMS_FROM'),
    ],

    // Push notifications through Firebase (FCM, HTTP v1). The values come only from .env; the service-account file
    // itself is NEVER inside the project folder or git. Without FCM_CREDENTIALS_PATH nothing is sent through Firebase
    // (OneSignal keeps working for members on older app versions).
    // FPM Connect (Referrals + Meeting Minutes in the app, 2026-12-07). Server-to-server only; the key lives in .env and is
    // never sent to the app. Calls are signed (see App\Support\FpmConnectGateway).
    'fpm_connect' => [
        'base_url' => env('FPM_CONNECT_BASE_URL'),
        'gateway_key' => env('FPM_CONNECT_GATEWAY_KEY'),
        'timeout' => env('FPM_CONNECT_TIMEOUT', 10),
    ],

    'fcm' => [
        'credentials_path' => env('FCM_CREDENTIALS_PATH'),
        // staging safety: a comma list of member ids. When set, ONLY these members get a Firebase push (so a copy of
        // production data on staging can never push to real members).
        'only_member_ids' => env('FCM_ONLY_MEMBER_IDS'),
    ],

];
