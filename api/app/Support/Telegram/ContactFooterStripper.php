<?php

namespace App\Support\Telegram;

/**
 * Removes the bookstore footer that appears in almost every channel post:
 * the shop name and address, the order/contact line, and the channel promo.
 * The book line itself stays intact.
 */
class ContactFooterStripper
{
    private const MARKERS = [
        '(مكتبة',
        'لمتابعة',
        'تابعنا',
        'زوروا',
        'للطلب',
        'للاستفسار',
        'للتواصل',
        'واتساب',
        'واتس اب',
        'تلغرام',
        'تليجرام',
        'قناتنا',
        'الاشتراك',
        'اشترك',
        'هاتف',
        'الهاتف',
        'رقم الهاتف',
        'العنوان',
        'الموقع',
    ];

    public function strip(string $text): string
    {
        $lines = preg_split('/\R/u', $text) ?: [];
        $kept = [];

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '') {
                $kept[] = '';

                continue;
            }

            $line = $this->cutFooterFromLine($line);

            if ($line !== '') {
                $kept[] = $line;
            }
        }

        $text = implode("\n", $kept);
        $text = preg_replace("/\n{3,}/u", "\n\n", $text) ?? $text;

        return trim($text);
    }

    private function cutFooterFromLine(string $line): string
    {
        // A line that starts with a footer marker is a pure footer line, even
        // if it contains another marker later ("للطلب … واتساب …").
        foreach (self::MARKERS as $marker) {
            if (mb_strpos($line, $marker) === 0) {
                return '';
            }
        }

        $cut = null;

        foreach (self::MARKERS as $marker) {
            $position = mb_strpos($line, $marker);

            if ($position !== false && $position > 0) {
                $cut = $cut === null ? $position : min($cut, $position);
            }
        }

        if ($cut !== null) {
            return trim(mb_substr($line, 0, $cut));
        }

        return $line;
    }
}
