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

    'geoapify' => [
        'key' => env('GEOAPIFY_API_KEY'),
        'test_base_url' => env('LEADOVA_TEST_GEOAPIFY_BASE_URL'),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL'),
        'daily_interpretation_limit' => env('GEMINI_DAILY_INTERPRETATION_LIMIT', 0),
    ],

    'discovery_cost' => [
        'ai_input_price_per_1000' => (float) env('AI_INPUT_PRICE_PER_1000', 0),
        'ai_output_price_per_1000' => (float) env('AI_OUTPUT_PRICE_PER_1000', 0),
        'ai_tokens_per_request' => (int) env('AI_TOKENS_PER_REQUEST', 4096),
        'ai_tokens_per_business_month' => (int) env('AI_TOKENS_PER_BUSINESS_MONTH', 16384),
        'ai_tokens_per_day' => (int) env('AI_TOKENS_PER_DAY', 100000),
        'ai_tokens_per_month' => (int) env('AI_TOKENS_PER_MONTH', 1000000),
        'ai_attempts_per_business_month' => (int) env('AI_ATTEMPTS_PER_BUSINESS_MONTH', 4),
        'browser_pages_per_business_month' => (int) env('BROWSER_PAGES_PER_BUSINESS_MONTH', 12),
        'browser_pages_per_day' => (int) env('BROWSER_PAGES_PER_DAY', 100),
        'browser_pages_per_month' => (int) env('BROWSER_PAGES_PER_MONTH', 1000),
        'provider_requests_per_day' => (int) env('PROVIDER_REQUESTS_PER_DAY', 100),
        'discovery_businesses_per_run' => (int) env('DISCOVERY_BUSINESSES_PER_RUN', 500),
        'discovery_spend_per_run' => (float) env('DISCOVERY_SPEND_PER_RUN', 25),
    ],

    'pagespeed' => [
        'key' => env('PAGESPEED_API_KEY'),
    ],

    'audit' => [
        'ca_bundle' => env('AUDIT_CA_BUNDLE'),
    ],

    'browser' => [
        'image' => env('BROWSER_WORKER_IMAGE'),
        'seccomp_profile' => env('BROWSER_SECCOMP_PROFILE'),
    ],

];
