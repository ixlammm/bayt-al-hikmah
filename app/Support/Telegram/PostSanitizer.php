<?php

namespace App\Support\Telegram;

/**
 * The one place a scraped post is made safe: phones are replaced and the
 * bookstore's contact footer is removed. Everything downstream (storage, the
 * AI prompt, the preview) only ever sees the cleaned text.
 */
class PostSanitizer
{
    public function __construct(private readonly ContactFooterStripper $stripper) {}

    public function clean(string $text, ?string $placeholder = null): string
    {
        $text = PhoneRedactor::redact($text, $placeholder);
        $text = $this->stripper->strip($text);

        // Stripping a line can join text that was separated before.
        return trim(PhoneRedactor::redact($text, $placeholder));
    }
}
