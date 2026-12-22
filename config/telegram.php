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
     * How many books one import should collect. The job reads posts in pages
     * until it reaches this target, the channel runs out, or points run out.
     */
    'books_per_import' => (int) env('TELEGRAM_BOOKS_PER_IMPORT', env('TELEGRAM_POSTS_PER_IMPORT', 30)),
    'max_books_per_import' => (int) env('TELEGRAM_MAX_BOOKS_PER_IMPORT', env('TELEGRAM_MAX_POSTS_PER_IMPORT', 50)),

    /*
     * Progressive scraping: how many posts are requested per page and the
     * safety cap on total posts read for one import.
     */
    'scrape_batch' => max(1, (int) env('TELEGRAM_SCRAPE_BATCH', 20)),
    'max_posts_scanned_per_import' => max(1, (int) env('TELEGRAM_MAX_POSTS_SCANNED', 200)),

    /*
     * How many post photos are fetched from Telegram CDN at once.
     */
    'cover_concurrency' => (int) env('TELEGRAM_COVER_CONCURRENCY', 8),
    'cover_download_attempts' => max(1, (int) env('TELEGRAM_COVER_DOWNLOAD_ATTEMPTS', 3)),

    /*
     * Maximum number of photos downloaded from one post for cover matching.
     */
    'max_photos_per_post' => (int) env('TELEGRAM_MAX_PHOTOS_PER_POST', 10),

    /*
     * Replaced into every scraped post before it is stored or sent to the AI.
     * The post footer is removed first; this catches phones anywhere else.
     */
    'phone_placeholder' => env('TELEGRAM_PHONE_PLACEHOLDER', '[رقم محذوف]'),
];
