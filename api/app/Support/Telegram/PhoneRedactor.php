<?php

namespace App\Support\Telegram;

/**
 * Replaces phone numbers in a post before it is stored or sent to an AI.
 * It accepts Arabic-Indic and Persian digits, the usual separators, local
 * and international Algerian forms, and WhatsApp links. Prices, years,
 * volumes and ISBNs do not look like these patterns.
 */
class PhoneRedactor
{
    /** ASCII, Arabic-Indic and Persian digits. */
    private const DIGIT = '[0-9٠-٩۰-۹]';

    /** One optional separator between digits. */
    private const SEP = '[\s.\-_()]?';

    public static function redact(string $text, ?string $placeholder = null): string
    {
        $placeholder ??= (string) config('telegram.phone_placeholder', '[رقم محذوف]');

        // WhatsApp links carry the number in the URL, so replace the whole link.
        $text = preg_replace(
            '#(?:https?://)?(?:wa\.me|api\.whatsapp\.com/send\?phone=|web\.whatsapp\.com/send\?phone=)[^\s]+#iu',
            $placeholder,
            $text,
        ) ?? $text;

        // +213 / 00213 / 213 … and local 0X … numbers.
        $patterns = [
            '/(?<!'.self::DIGIT.')(?:\+|00|٠٠|۰۰)?(?:213|٢١٣|۲۱۳)(?:'.self::SEP.self::DIGIT.'){8,9}(?!'.self::DIGIT.')/u',
            '/(?<!'.self::DIGIT.')[0٠۰]'.self::SEP.'[2-7٢-٧۲-۷](?:'.self::SEP.self::DIGIT.'){7,8}(?!'.self::DIGIT.')/u',
        ];

        $text = preg_replace($patterns, $placeholder, $text) ?? $text;

        // "الهاتف: 665966923" — a mobile without the leading zero. Only the
        // number is replaced; the context word stays.
        $text = preg_replace_callback(
            '/(هاتف|الهاتف|رقم|واتساب|واتس\s*اب|تلغرام|تليجرام|للطلب|للاستفسار|للتواصل|اتصل)(\s*[:：]?\s*)(?:'.self::DIGIT.')(?:'.self::SEP.self::DIGIT.'){7,8}/u',
            fn (array $matches) => $matches[1].$matches[2].$placeholder,
            $text,
        ) ?? $text;

        return $text;
    }
}
