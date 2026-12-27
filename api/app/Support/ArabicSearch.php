<?php

namespace App\Support;

/**
 * Diacritic-insensitive Arabic text matching for the storefront search.
 * Normalises letter variants, strips harakat/tatweel, handles multi-word
 * queries (all words must match) and tolerates small typos.
 */
class ArabicSearch
{
    /** @var list<string> */
    private const STOP_WORDS = [
        'في', 'من', 'على', 'عن', 'الى', 'إلى', 'و', 'او', 'أو', 'ثم', 'ب', 'ل', 'ك',
        'the', 'of', 'and', 'in', 'on', 'for', 'a', 'an',
    ];

    public static function normalize(?string $value): string
    {
        $text = (string) $value;

        // Arabic diacritics (harakat), Quranic marks and tatweel.
        $text = (string) preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}]/u', '', $text);
        // Alef / hamza forms, alef maqsura, taa marbuta, hamza on carriers.
        $text = strtr($text, [
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ٲ' => 'ا', 'ٳ' => 'ا',
            'ى' => 'ي', 'ئ' => 'ي', 'ؤ' => 'و', 'ة' => 'ه',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        $text = mb_strtolower($text, 'UTF-8');
        // Punctuation becomes spaces so word matching still works.
        $text = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** @return list<string> */
    public static function tokens(?string $value): array
    {
        $normalized = self::normalize($value);
        if ($normalized === '') {
            return [];
        }

        $tokens = array_values(array_unique(array_filter(
            explode(' ', $normalized),
            fn (string $token) => $token !== '' && ! in_array($token, self::STOP_WORDS, true)
        )));

        return $tokens !== [] ? $tokens : explode(' ', $normalized);
    }

    /**
     * Scores a record against the query tokens.
     *
     * @param  array<int, array{0: string|null, 1: int}>  $fields  weighted text fields
     * @param  list<string>  $tokens  normalized query tokens
     */
    public static function score(array $fields, array $tokens, string $phrase = ''): int
    {
        if ($tokens === []) {
            return 0;
        }

        $prepared = [];
        foreach ($fields as [$text, $weight]) {
            $normalized = self::normalize($text);
            if ($normalized === '') {
                continue;
            }
            $prepared[] = [
                'text' => $normalized,
                'words' => array_values(array_filter(explode(' ', $normalized))),
                'weight' => $weight,
            ];
        }

        if ($prepared === []) {
            return 0;
        }

        $score = 0;

        foreach ($tokens as $token) {
            $best = 0;
            $tokenLength = mb_strlen($token, 'UTF-8');

            foreach ($prepared as $field) {
                $match = 0;

                if (str_contains($field['text'], $token)) {
                    $match = $field['weight'] * 10;
                    if ($field['text'] === $token) {
                        $match += $field['weight'] * 8;
                    } elseif (preg_match('/(^|\s)'.preg_quote($token, '/').'/u', $field['text'])) {
                        $match += $field['weight'] * 4;
                    }
                } elseif ($tokenLength >= 4) {
                    $allowed = $tokenLength >= 6 ? 2 : 1;
                    foreach ($field['words'] as $word) {
                        if (abs(mb_strlen($word, 'UTF-8') - $tokenLength) > $allowed) {
                            continue;
                        }
                        if (self::distance($token, $word) <= $allowed) {
                            $match = max($match, $field['weight'] * 3);
                        }
                    }
                }

                $best = max($best, $match);
            }

            if ($best === 0) {
                return 0;
            }

            $score += $best;
        }

        $normalizedPhrase = self::normalize($phrase);
        if ($normalizedPhrase !== '' && str_contains($normalizedPhrase, ' ')) {
            foreach ($prepared as $field) {
                if (str_contains($field['text'], $normalizedPhrase)) {
                    $score += $field['weight'] * 12;
                }
            }
        }

        return $score;
    }

    /** @param list<string> $tokens */
    public static function matches(?string $text, array $tokens): bool
    {
        return self::score([[$text, 1]], $tokens) > 0;
    }

    private static function distance(string $a, string $b): int
    {
        if ($a === $b) {
            return 0;
        }

        $left = preg_split('//u', $a, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $right = preg_split('//u', $b, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $leftCount = count($left);
        $rightCount = count($right);

        if ($leftCount === 0) {
            return $rightCount;
        }
        if ($rightCount === 0) {
            return $leftCount;
        }

        $previous = range(0, $rightCount);
        for ($i = 1; $i <= $leftCount; $i++) {
            $current = [$i];
            for ($j = 1; $j <= $rightCount; $j++) {
                $cost = $left[$i - 1] === $right[$j - 1] ? 0 : 1;
                $current[$j] = min(
                    $previous[$j] + 1,
                    $current[$j - 1] + 1,
                    $previous[$j - 1] + $cost
                );
            }
            $previous = $current;
        }

        return $previous[$rightCount];
    }
}
