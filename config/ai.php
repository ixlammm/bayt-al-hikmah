<?php

return [
    /*
     * The provider used for extraction, author verification and embeddings.
     * Gemini is wired first; the AiClient interface keeps the rest of the
     * import code provider-agnostic.
     */
    'driver' => env('AI_DRIVER', 'gemini'),

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'chat_model' => env('GEMINI_CHAT_MODEL', 'gemini-3.5-flash'),
        'embedding_model' => env('GEMINI_EMBEDDING_MODEL', 'gemini-embedding-001'),
    ],

    'embedding_dimensions' => (int) env('AI_EMBEDDING_DIMENSIONS', 1536),
    'timeout' => (int) env('AI_TIMEOUT', 90),

    /*
     * A soft client-side throttle. Gemini's free tier is rate limited; set
     * this to 0 to disable the pause (tests do). Embeddings count every text
     * as a request, so they get their own, much slower, cadence.
     */
    'requests_per_minute' => (int) env('AI_REQUESTS_PER_MINUTE', 12),
    'embedding_requests_per_minute' => (int) env('AI_EMBEDDING_REQUESTS_PER_MINUTE', 1),

    /*
     * How many posts and how many author questions go into one model call.
     */
    'extraction_batch' => (int) env('AI_EXTRACTION_BATCH', 5),
    'author_batch' => (int) env('AI_AUTHOR_BATCH', 8),
];
