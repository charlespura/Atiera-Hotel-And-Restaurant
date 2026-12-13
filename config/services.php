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

    // Groq for ATIERAbot and the kiosk AI helper (legacy GROQ_* settings in .env).
    // reCAPTCHA on the sign-in page after a couple of failed sign-ins (legacy RECAPTCHA_* settings in .env).
    'recaptcha' => [
        'site_key' => env('RECAPTCHA_SITE_KEY', ''),
        'secret_key' => env('RECAPTCHA_SECRET_KEY', ''),
    ],

    'groq' => [
        'key' => env('GROQ_API_CHATBOT', ''),
        'chatbot_model' => env('GROQ_CHATBOT_MODEL', 'openai/gpt-oss-120b'),
        'kiosk_model' => env('GROQ_KIOSK_MODEL'),
        'fallback_model' => env('GROQ_CHATBOT_FALLBACK_MODEL', 'openai/gpt-oss-20b'),
        // laravel-ai (default): requests go through Laravel AI's Groq driver; curl: the old direct request.
        'transport' => env('GROQ_TRANSPORT', 'laravel-ai'),
    ],

    // The Python face service of the clock-in kiosk (python/face_service). Loopback only; see App\Hr3\TimeCheck\FaceService.
    'face' => [
        'url' => env('FACE_SERVICE_URL', 'http://127.0.0.1:5001'),
        'token' => env('FACE_SERVICE_TOKEN', ''),
    ],

    'discord' => [
        'client_id' => env('DISCORD_CLIENT_ID', '1418948681310404670'),
        'client_secret' => env('DISCORD_CLIENT_SECRET', ''),
        'redirect_uri' => env('DISCORD_REDIRECT_URI', ''),
        'bot_token' => env('DISCORD_BOT_TOKEN', ''),
    ],

];
