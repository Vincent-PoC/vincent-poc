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

    // CI posts run summaries to POST /api/ops/reports with this bearer token
    // (GitHub secret OPS_INGEST_TOKEN, and the same value in Railway). Empty: off.
    'ops' => [
        'ingest_token' => env('OPS_INGEST_TOKEN', ''),
        // The Ops page starts the nightly with other load-test VUs through the
        // GitHub API: a fine-grained token for this repo with Actions read and
        // write (Railway variable GITHUB_ACTIONS_TOKEN). Empty: off.
        'github_token' => env('GITHUB_ACTIONS_TOKEN', ''),
        'github_repo' => env('GITHUB_REPO', 'Vincent-PoC/vincent-poc'),
    ],

    // "Ask the data": a chat model behind an OpenAI-compatible endpoint
    // (Gemini by default). The key is the Railway variable AI_API_KEY; empty: off.
    // daily_limit caps the model requests a day for all visitors together.
    'ai' => [
        'key' => env('AI_API_KEY', ''),
        'base_url' => rtrim((string) env('AI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta/openai'), '/'),
        'model' => env('AI_MODEL', 'gemini-3.5-flash-lite'),
        'daily_limit' => (int) env('AI_DAILY_LIMIT', 200),
    ],

];
