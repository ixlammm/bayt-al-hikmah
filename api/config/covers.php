<?php

return [
    /*
     * Both stores are Salla storefronts. They share the same public product
     * search endpoint and choose the store with the store-identifier header
     * recorded in the HAR captures under misc/.
     */
    'search_url' => env('SALLA_SEARCH_URL', 'https://api.salla.dev/store/v1/products'),
    'timeout' => (int) env('SALLA_TIMEOUT', 15),

    /*
     * Salla returns 15 products per page. Read up to this many results per
     * store, rank them by title similarity, and only image-match the best
     * candidates_per_store from each store.
     */
    'search_results_per_store' => (int) env('COVER_SEARCH_RESULTS_PER_STORE', 30),
    'candidates_per_store' => (int) env('COVER_CANDIDATES_PER_STORE', 8),

    'stores' => [
        [
            'platform' => 'salla',
            'key' => 'almohadith',
            'store_identifier' => '1113378127',
            'origin' => 'https://almohadith.com',
        ],
        [
            'platform' => 'salla',
            'key' => 'ibnaljawzi',
            'store_identifier' => '551154196',
            'origin' => 'https://ibnaljawzi.com',
        ],
        [
            'platform' => 'salla',
            'key' => 'alrawybookstore',
            'store_identifier' => '242436169',
            'origin' => 'https://alrawybookstore.com',
        ],
        [
            'platform' => 'salla',
            'key' => 'suotuor',
            'store_identifier' => '1265934686',
            'origin' => 'https://suotuor.com',
        ],
        [
            'platform' => 'maisondennour',
            'key' => 'maisondennour',
            'store_identifier' => 'maisondennour',
            'base_url' => 'https://www.maisondennour.com',
        ],
        [
            'platform' => 'zakariyyabooks',
            'key' => 'zakariyyabooks',
            'store_identifier' => 'zakariyyabooks',
            'base_url' => 'https://www.zakariyyabooks.com',
        ],
        [
            'platform' => 'ziydia',
            'key' => 'ziydia',
            'store_identifier' => 'ziydia',
            'base_url' => 'https://ziydia.com',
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

    /*
     * Brightness/illumination normalization lives on the same covers service.
     * On by default; set COVER_NORMALIZE_ENABLED=false to skip it entirely.
     * Palette/background/text reconstruction is opt-in separately via
     * COVER_RECONSTRUCT_ENABLED (off by default).
     */
    'normalizer_enabled' => filter_var(env('COVER_NORMALIZE_ENABLED', true), FILTER_VALIDATE_BOOL),
    'reconstructor_enabled' => filter_var(env('COVER_RECONSTRUCT_ENABLED', false), FILTER_VALIDATE_BOOL),
    'normalizer_url' => env('COVER_NORMALIZER_URL') ?: env('COVER_MATCHER_URL', 'http://127.0.0.1:8092'),
    'normalizer_token' => env('COVER_NORMALIZER_TOKEN') ?: env('COVER_MATCHER_TOKEN'),
    'normalizer_timeout' => (int) env('COVER_NORMALIZER_TIMEOUT', 30),
    'normalizer_concurrency' => (int) env('COVER_NORMALIZER_CONCURRENCY', 4),

    'search_concurrency' => (int) env('COVER_SEARCH_CONCURRENCY', 8),
    'download_concurrency' => (int) env('COVER_DOWNLOAD_CONCURRENCY', 8),
    'matcher_concurrency' => (int) env('COVER_MATCHER_CONCURRENCY', 2),
    'parallel_books' => (int) env('COVER_PARALLEL_BOOKS', 2),

    'max_image_bytes' => 4 * 1024 * 1024,
    'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0 Safari/537.36',
];
