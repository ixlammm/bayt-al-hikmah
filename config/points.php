<?php

return [
    /*
     * The balance every store receives when it is created. Points are a
     * general currency for paid features; the Telegram import is the first
     * one that spends them.
     */
    'initial' => (int) env('POINTS_INITIAL', 500),

    /*
     * What one successfully extracted Telegram book costs. The default keeps
     * the welcome grant at exactly twenty imported books.
     */
    'telegram_book' => (int) env('POINTS_TELEGRAM_BOOK', 25),
];
