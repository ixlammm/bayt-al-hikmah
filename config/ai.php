<?php

return [
    /*
     * The provider used for extraction and author verification.
     * Gemini is wired first; the AiClient interface keeps the rest of the
     * import code provider-agnostic.
     */
    'driver' => env('AI_DRIVER', 'gemini'),

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'chat_model' => env('GEMINI_CHAT_MODEL', 'gemini-3.5-flash'),
    ],

    'timeout' => (int) env('AI_TIMEOUT', 90),

    /*
     * A soft client-side throttle. Gemini's free tier is rate limited; set
     * this to 0 to disable the pause (tests do).
     */
    'requests_per_minute' => (int) env('AI_REQUESTS_PER_MINUTE', 12),

    /*
     * How many model requests may be in flight at once. Extraction batches
     * and author verification batches are sent concurrently up to this limit.
     */
    'concurrency' => (int) env('AI_CONCURRENCY', 4),

    /*
     * How many posts and how many author questions go into one model call.
     */
    'extraction_batch' => (int) env('AI_EXTRACTION_BATCH', 5),
    'author_batch' => (int) env('AI_AUTHOR_BATCH', 8),
];
