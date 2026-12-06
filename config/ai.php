<?php

/*
 * AI rewriting of listing descriptions (App\Support\DescriptionRewriter) via the Gemini API.
 * Key: https://aistudio.google.com/apikey → GEMINI_API_KEY in .env.
 */
return [
    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        // Cheapest model open to new keys (Dec 2026: 2.5 models are closed to new users). Admin → AI descriptions to change.
        'model' => env('GEMINI_MODEL', 'gemini-3.1-flash-lite'),
        'endpoint' => env('GEMINI_ENDPOINT', 'https://generativelanguage.googleapis.com/v1beta'),
        'temperature' => (float) env('GEMINI_TEMPERATURE', 0.7),
        'timeout' => 90,
        // Requests per minute we allow ourselves (spread evenly). Free tier: keep ≤ 10; paid keys can go 60+.
        'rpm' => (int) env('GEMINI_RPM', 10),
        'retries' => 4,
        // for the cost estimate in the admin (USD per 1M tokens)
        'price_input' => (float) env('GEMINI_PRICE_INPUT', 0.25),
        'price_output' => (float) env('GEMINI_PRICE_OUTPUT', 1.50),
    ],

    // Models offered in Admin → AI descriptions (USD per 1M tokens, paid tier, Dec 2026). Any other model ID can be typed in.
    'models' => [
        // cheapest first: if Google says a model is gone for this key, the next one is tried and saved automatically
        'gemini-3.1-flash-lite' => ['label' => 'Gemini 3.1 Flash-Lite — cheapest', 'in' => 0.25, 'out' => 1.50],
        'gemini-3.5-flash-lite' => ['label' => 'Gemini 3.5 Flash-Lite', 'in' => 0.30, 'out' => 2.50],
        'gemini-3-flash-preview' => ['label' => 'Gemini 3 Flash (preview)', 'in' => 0.50, 'out' => 3.00],
        'gemini-3.5-flash' => ['label' => 'Gemini 3.5 Flash', 'in' => 1.50, 'out' => 9.00],
        'gemini-2.5-flash-lite' => ['label' => 'Gemini 2.5 Flash-Lite (old keys only)', 'in' => 0.10, 'out' => 0.40],
    ],

    // Rewrite new/changed descriptions automatically every hour (needs the cron).
    'auto' => (bool) env('AI_REWRITE_AUTO', false),
    // Listings per hourly batch / per "Run now" click.
    'batch' => (int) env('AI_REWRITE_BATCH', 50),
    // Originals shorter than this are left as they are.
    'min_chars' => 80,
    // Only published listings are rewritten (no money spent on drafts / moderation).
    'only_published' => true,
];
