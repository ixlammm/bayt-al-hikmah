<?php

return [
    /*
     * Both stores are Salla storefronts. They share the same public product
     * search endpoint and choose the store with the store-identifier header
     * recorded in the HAR captures under misc/.
     */
    'search_url' => env('SALLA_SEARCH_URL', 'https://api.salla.dev/store/v1/products'),
    'timeout' => (int) env('SALLA_TIMEOUT', 15),
    'candidates_per_store' => (int) env('COVER_CANDIDATES_PER_STORE', 5),

    'stores' => [
        [
            'key' => 'almohadith',
            'store_identifier' => '1113378127',
            'origin' => 'https://almohadith.com',
        ],
        [
            'key' => 'ibnaljawzi',
            'store_identifier' => '551154196',
            'origin' => 'https://ibnaljawzi.com',
        ],
    ],

    'allowed_image_hosts' => [
        'cdn.salla.sa',
        'cdn.files.salla.network',
    ],

    /*
     * Internal OpenCV service (see covers/) that checks whether a searched
     * cover appears inside the imported Telegram photo.
     */
    'matcher_url' => env('COVER_MATCHER_URL', 'http://127.0.0.1:8092'),
    'matcher_token' => env('COVER_MATCHER_TOKEN'),
    'matcher_timeout' => (int) env('COVER_MATCHER_TIMEOUT', 60),

    'search_concurrency' => (int) env('COVER_SEARCH_CONCURRENCY', 8),
    'download_concurrency' => (int) env('COVER_DOWNLOAD_CONCURRENCY', 12),
    'matcher_concurrency' => (int) env('COVER_MATCHER_CONCURRENCY', 4),
    'parallel_books' => (int) env('COVER_PARALLEL_BOOKS', 4),

    'max_image_bytes' => 4 * 1024 * 1024,
    'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0 Safari/537.36',
];
