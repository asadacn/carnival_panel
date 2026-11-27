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

    'mram' => [
        'api_key' => env('MRAM_API_KEY'),
        'sender_id' => env('MRAM_SENDER_ID'),
        'base_url' => env('MRAM_BASE_URL', 'https://sms.mram.com.bd'),
    ],

    'elitcall' => [
        'key' => env('ELITCALL_API_KEY'),
        'base_url' => env('ELITCALL_BASE_URL', 'https://call.mram.com.bd'),
        'caller_id' => env('ELITCALL_CALLER_ID', '9610990410'),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
        'group_chat_id' => env('TELEGRAM_GROUP_CHAT_ID'),
    ],

    // AI on the ticket screen (category / priority suggestions and the close SMS).
    // AI_PROVIDER: gemini (default) or anthropic. No key for the chosen provider = AI buttons hidden.
    'ai' => [
        'provider' => env('AI_PROVIDER', 'gemini'),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 25),
    ],

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-opus-5-5'),
        'timeout' => (float) env('ANTHROPIC_TIMEOUT', 25),
    ],

];
