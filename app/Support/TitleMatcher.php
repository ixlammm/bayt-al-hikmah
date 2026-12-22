<?php

namespace App\Support;

/**
 * Fuzzy title relevance used to rank store search results before spending
 * time downloading and matching their cover images. Arabic spelling variants
 * and small typos (for example النوازل vs النزول) are tolerated per token.
 */
class TitleMatcher
{
    /**
     * Normalise a title for store search: remove punctuation (including
     * parentheses, brackets, quotes, dashes and slashes) and collapse spaces.
     */
    public static function searchQuery(?string $value): string
    {
        $text = (string) $value;
        $text = preg_replace('/[^\p{L}\p{N}\p{M}\s]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    public static function score(?string $query, ?string $candidate): float
    {
        $queryTokens = ArabicSearch::tokens($query);
        $candidateTokens = ArabicSearch::tokens($candidate);

        if ($queryTokens === [] || $candidateTokens === []) {
            return 0.0;
        }

        $total = 0.0;

        foreach ($queryTokens as $queryToken) {
            $best = 0.0;

            foreach ($candidateTokens as $candidateToken) {
                if ($queryToken === $candidateToken) {
                    $best = 1.0;
                    break;
                }

                $maxLength = max(mb_strlen($queryToken, 'UTF-8'), mb_strlen($candidateToken, 'UTF-8'));

                if ($maxLength < 3) {
                    continue;
                }

                $distance = self::distance($queryToken, $candidateToken);
                $ratio = max(0.0, 1.0 - ($distance / $maxLength));

                if ($ratio >= 0.55 && $ratio > $best) {
                    $best = $ratio;
                }
            }

            $total += $best;
        }

        $score = $total / count($queryTokens);
        $normalizedQuery = ArabicSearch::normalize($query);
        $normalizedCandidate = ArabicSearch::normalize($candidate);

        if ($normalizedQuery !== '' && str_contains($normalizedCandidate, $normalizedQuery)) {
            $score += 0.15;
        }

        return min(1.5, $score);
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
                    $previous[$j - 1] + $cost,
                );
            }

            $previous = $current;
        }

        return $previous[$rightCount];
    }
}
