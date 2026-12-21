<?php

return [
    /*
     * The internal Go service that reads https://t.me/s/<channel>. It is
     * never exposed publicly and is authenticated with a shared token.
     */
    'scraper_url' => env('TGSCRAPER_URL', 'http://127.0.0.1:8099'),
    'scraper_token' => env('TGSCRAPER_TOKEN'),
    'timeout' => (int) env('TGSCRAPER_TIMEOUT', 90),

    /*
     * How many of the newest posts one import reads. The owner can ask for
     * fewer, but never more than the maximum.
     */
    'posts_per_import' => (int) env('TELEGRAM_POSTS_PER_IMPORT', 30),
    'max_posts_per_import' => (int) env('TELEGRAM_MAX_POSTS_PER_IMPORT', 50),

    /*
     * How many post photos are fetched from Telegram CDN at once.
     */
    'cover_concurrency' => (int) env('TELEGRAM_COVER_CONCURRENCY', 8),

    /*
     * Replaced into every scraped post before it is stored or sent to the AI.
     * The post footer is removed first; this catches phones anywhere else.
     */
    'phone_placeholder' => env('TELEGRAM_PHONE_PLACEHOLDER', '[رقم محذوف]'),
];
