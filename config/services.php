<?php

declare(strict_types=1);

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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),

        // Google is a sign-in transport for already-registered, locally
        // verified staff; it never auto-provisions an account.

        // OAuth token exchange/userinfo calls. Without an explicit timeout,
        // Guzzle waits forever and a slow provider holds a PHP worker.
        'timeout' => (int) env('GOOGLE_HTTP_TIMEOUT', 10),
        'connect_timeout' => (int) env('GOOGLE_HTTP_CONNECT_TIMEOUT', 5),

        // Browser key for the Maps JavaScript API + Places API (New).
        // Restrict it by HTTP referrer in Google Cloud; never treat it as a
        // server secret, because it is delivered to the browser by design.
        'maps_key' => env('GOOGLE_MAPS_API_KEY'),
    ],

    /*
    | Coarse IP → "City, Region, Country" enrichment for security emails.
    | The host is configuration, never request input. Disable it in tests or
    | on an air-gapped deployment; the alert still carries IP + device.
    */
    'geolocation' => [
        'enabled' => env('GEOLOCATION_ENABLED', true),
        'endpoint' => env('GEOLOCATION_ENDPOINT', 'https://ipwho.is'),
        'connect_timeout' => env('GEOLOCATION_CONNECT_TIMEOUT', 1),
        'timeout' => env('GEOLOCATION_TIMEOUT', 2),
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

    'tavily' => [
        'api_key' => env('TAVILY_API_KEY'),
        'url' => env('TAVILY_SEARCH_URL', 'https://api.tavily.com/search'),
        'search_depth' => env('TAVILY_SEARCH_DEPTH', 'advanced'),
        'max_results' => (int) env('TAVILY_MAX_RESULTS', 5),
        'timeout' => (int) env('TAVILY_TIMEOUT', 15),
    ],

    'firecrawl' => [
        'api_key' => env('FIRECRAWL_API_KEY'),
        'base_url' => env('FIRECRAWL_BASE_URL', 'https://api.firecrawl.dev/v1'),
        'timeout' => (int) env('FIRECRAWL_TIMEOUT', 30),
        'max_age' => (int) env('FIRECRAWL_MAX_AGE', 172800000),
    ],

    'elevenlabs' => [
        'api_key' => env('ELEVENLABS_API_KEY'),
        // Dashboard voice id (e.g. 21m00Tcm4TlvDq8ikWAM), never the display
        // name. A name is rejected by the adapter with a logged warning.
        'voice_id' => env('ELEVENLABS_VOICE_ID'),
        'model_id' => env('ELEVENLABS_MODEL_ID', 'eleven_multilingual_v2'),
        'base_url' => env('ELEVENLABS_BASE_URL', 'https://api.elevenlabs.io/v1'),
        'timeout' => (int) env('ELEVENLABS_TIMEOUT', 30),
    ],

    'kling' => [
        /*
         * Current Kling API auth is a Bearer API key. The legacy access/secret
         * pair is not used by the image-to-video endpoint documented at
         * kling.ai/document-api; keep a single key here.
         */
        'api_key' => env('KLING_API_KEY'),
        'base_url' => env('KLING_BASE_URL', 'https://api-singapore.klingai.com'),
        'model' => env('KLING_MODEL', 'kling-3.0'),
        'status_path' => env('KLING_STATUS_PATH', '/tasks/{task_id}'),
        'timeout' => (int) env('KLING_TIMEOUT', 60),
    ],

    'ffmpeg' => [
        'binary' => env('FFMPEG_PATH', 'ffmpeg'),
        'probe_binary' => env('FFPROBE_PATH', 'ffprobe'),
    ],

];
