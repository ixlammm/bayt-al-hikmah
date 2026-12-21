<?php

namespace App\Services\Covers;

interface CoverMatcher
{
    /**
     * Find the candidate cover that appears inside the photo.
     *
     * @param  string  $photo  Raw image bytes of the Telegram photo.
     * @param  list<array{id: string, image: string}>  $candidates  Raw image bytes keyed by candidate id.
     * @return array{id: string, score: float, inliers: int, good_matches: int, inlier_ratio: float, correlation: float, coverage: float, area_fraction: float}|null
     */
    public function bestMatch(string $photo, array $candidates): ?array;
}
