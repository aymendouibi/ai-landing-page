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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'android_client_id' => env('GOOGLE_ANDROID_CLIENT_ID'),
        'ios_client_id' => env('GOOGLE_IOS_CLIENT_ID'),
    ],

    'apple' => [
        'client_id' => env('APPLE_SERVICE_ID'),
        'bundle_id' => env('APPLE_BUNDLE_ID', 'com.douibi.landing.ai'),
        'allowed_bundle_ids' => env('APPLE_ALLOWED_BUNDLE_IDS', 'com.douibi.landing.ai,com.aibuilder.aibuilder'),
        'team_id' => env('APPLE_TEAM_ID'),
        'key_id' => env('APPLE_KEY_ID'),
        'private_key' => env('APPLE_PRIVATE_KEY_PATH'),
    ],

    'openrouter' => [
        'api_key' => env('OPENROUTER_API_KEY'),
        'base_url' => env('OPENROUTER_BASE_URL', 'https://openrouter.ai/api/v1'),
        'edit_model' => env('OPENROUTER_EDIT_MODEL'),
        'fallback_models' => env('OPENROUTER_FALLBACK_MODELS'),
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    'revenuecat' => [
        'webhook_authorization' => env('REVENUECAT_WEBHOOK_AUTHORIZATION', ''),
        // Secret (sk_) API key, used to look up a user's entitlements server-side.
        'api_key' => env('REVENUECAT_API_KEY', ''),
        'entitlement_ids' => array_filter(explode(',', env('REVENUECAT_ENTITLEMENT_IDS', 'ai_landing_page_pro,pro'))),
    ],

    'cloudflare' => [
        'api_token' => env('CLOUDFLARE_API_TOKEN'),
        'zone_id' => env('CLOUDFLARE_ZONE_ID'),
        'r2' => [
            'access_key_id' => env('R2_ACCESS_KEY_ID'),
            'secret_access_key' => env('R2_SECRET_ACCESS_KEY'),
            'bucket' => env('R2_BUCKET'),
            'endpoint' => env('R2_ENDPOINT'),
            'url' => env('R2_URL'),
        ],
    ],

];
