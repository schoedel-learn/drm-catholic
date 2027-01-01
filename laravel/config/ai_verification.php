<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Active AI Provider Driver
    |--------------------------------------------------------------------------
    |
    | Supported: "ollama", "gemini", "null"
    |
    | "ollama" is the default and targets Ollama Cloud (OLLAMA_BASE_URL=https://ollama.com
    | with OLLAMA_API_KEY, pay-as-you-go). A free local Ollama daemon also works by
    | setting OLLAMA_BASE_URL=http://127.0.0.1:11434. Stick to non-China-origin model
    | families (gemma4, gpt-oss, mistral, nemotron, llama, phi, granite).
    |
    */
    'driver' => env('AI_VERIFICATION_DRIVER', 'ollama'),

    'ollama' => [
        // Ollama Cloud pay-as-you-go (the funded account key lives in the vault / .env).
        // A local daemon also works by pointing OLLAMA_BASE_URL at http://127.0.0.1:11434.
        'base_url' => env('OLLAMA_BASE_URL', 'https://ollama.com'),
        'api_key' => env('OLLAMA_API_KEY'),
        // Active, affordable choice: Google gemma4:31b (~$0.14 in / $0.40 out per M tokens, US).
        // Cheaper alternatives: gpt-oss:20b (OpenAI, ~$0.07/$0.30) and nemotron-3-super (NVIDIA, ~$0.015/$0.60);
        // gpt-oss weights date from Aug 2025 with no open-weight successor, so they are not the default.
        'model' => env('OLLAMA_MODEL', 'gemma4:31b'),
        'timeout' => (int) env('OLLAMA_TIMEOUT', 60),
        'max_tokens' => (int) env('OLLAMA_MAX_TOKENS', 1024),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-4-hydrogen'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'api_mode' => env('GEMINI_API_MODE', 'interactions'), // interactions | generate_content
    ],

    'http_timeout' => (int) env('AI_VERIFICATION_TIMEOUT', 20),
    'max_text_chars' => (int) env('AI_VERIFICATION_MAX_CHARS', 15000),
];
