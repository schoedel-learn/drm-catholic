<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Active AI Website Extractor Driver
    |--------------------------------------------------------------------------
    |
    | Supported: "gemini", "null"
    | Add future drivers (e.g., openai, anthropic) by implementing
    | App\Contracts\WebsiteExtractorInterface and registering in AppServiceProvider.
    |
    */
    'driver' => env('AI_VERIFICATION_DRIVER', 'gemini'),

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-4-hydrogen'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'api_mode' => env('GEMINI_API_MODE', 'interactions'), // interactions | generate_content
    ],

    'http_timeout' => (int) env('AI_VERIFICATION_TIMEOUT', 20),
    'max_text_chars' => (int) env('AI_VERIFICATION_MAX_CHARS', 15000),
];
