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

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'organization' => env('OPENAI_ORGANIZATION'),
    ],

    'tavily' => [
        'key' => env('TAVILY_API_KEY'),
        'endpoint' => env('TAVILY_ENDPOINT', 'https://api.tavily.com'),
    ],

    'apple' => [
        // The Sign in with Apple audience: the app's bundle id, which the identity token's `aud`
        // claim must match.
        'client_id' => env('APPLE_CLIENT_ID', 'aerolambda.tech.heartbeatapp'),

        // The web Sign in with Apple flow authenticates against a Services ID (distinct from the
        // iOS bundle id); the web id_token's `aud` is this value. Null disables the web button.
        'web_client_id' => env('APPLE_WEB_CLIENT_ID'),

        // The HTTPS return URL registered for the Services ID; Apple form_posts the id_token here.
        'redirect_url' => env('APPLE_REDIRECT_URL'),
    ],

];
