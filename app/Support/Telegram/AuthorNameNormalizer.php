<?php

namespace App\Support\Telegram;

/**
 * Canonical Arabic name form used for author matching. It removes diacritics,
 * honorifics and lineage connectors, and folds the letter variants that
 * otherwise make the same name look different.
 */
class AuthorNameNormalizer
{
    public static function normalize(string $name): string
    {
        $name = trim($name);

        // Diacritics, Quranic marks and tatweel.
        $name = preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}]/u', '', $name) ?? $name;

        // Prayers and honorifics are not part of the name.
        $name = preg_replace(
            '/\s*(?:رضي الله عنه|رحمه الله|رحمهم الله|حفظه الله|عليه السلام|صلى الله عليه وسلم)\s*$/u',
            '',
            $name,
        ) ?? $name;

        // Honorifics and lineage connectors. Both sides of a comparison lose
        // them, so "أبي الفرج ابن الجوزي" and "ابن الجوزي" become comparable.
        $name = preg_replace(
            '/(?:^|\s)(?:الإمام|العلامة|الشيخ|الحافظ|المحدث|الفقيه|الأستاذ|الدكتور|أبي|أبو|ابن|بن|بنت)(?=\s|$)/u',
            ' ',
            $name,
        ) ?? $name;

        $name = strtr($name, [
            'أ' => 'ا',
            'إ' => 'ا',
            'آ' => 'ا',
            'ٱ' => 'ا',
            'ى' => 'ي',
            'ئ' => 'ي',
            'ؤ' => 'و',
            'ة' => 'ه',
            'ء' => '',
        ]);

        $name = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $name) ?? $name;
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;

        return trim($name);
    }

    /** @return list<string> */
    public static function tokens(string $normalized): array
    {
        $tokens = preg_split('/\s+/u', trim($normalized)) ?: [];

        return array_values(array_unique(array_filter($tokens, fn (string $token) => $token !== '')));
    }

    public static function compact(string $normalized): string
    {
        return str_replace(' ', '', $normalized);
    }

    /** @param list<string> $a @param list<string> $b */
    public static function isSubset(array $a, array $b): bool
    {
        return array_diff($a, $b) === [];
    }
}
