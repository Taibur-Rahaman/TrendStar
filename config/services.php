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

    // Social bio-check APIs (Brief 4 §C). Placeholders only — no live keys.
    // Day 1 the checkers report `not_configured` until keys + app review exist.
    'meta' => [
        'client_id' => env('META_APP_ID'),
        'client_secret' => env('META_APP_SECRET'),
        'redirect' => env('META_REDIRECT_URI'),
        // Instagram Business Discovery (PLAN.md §5.3a): TrendStar's OWN
        // connected IG Professional account ID + its access token.
        // Placeholders only — dormant (not_configured) until both set.
        'instagram_business_account_id' => env('META_IG_BUSINESS_ACCOUNT_ID'),
        'instagram_access_token' => env('META_IG_ACCESS_TOKEN'),
    ],

    'youtube' => [
        'client_id' => env('YOUTUBE_CLIENT_ID'),
        'client_secret' => env('YOUTUBE_CLIENT_SECRET'),
        'redirect' => env('YOUTUBE_REDIRECT_URI'),
        // Data API v3 key (WS-1): public video viewCount needs no
        // creator OAuth — placeholder only, no live key.
        'api_key' => env('YOUTUBE_API_KEY'),
    ],

    'tiktok' => [
        'client_id' => env('TIKTOK_CLIENT_KEY'),
        'client_secret' => env('TIKTOK_CLIENT_SECRET'),
        'redirect' => env('TIKTOK_REDIRECT_URI'),
    ],

    // YouTube OAuth (Lane K): placeholder only, no live keys.
    // (Meta + TikTok blocks above already cover K's OAuth reads;
    // services.meta.client_id reads META_APP_ID in the merged tree.)
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

];
