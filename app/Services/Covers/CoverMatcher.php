<?php

namespace App\Services\Covers;

interface CoverMatcher
{
    /**
     * Find the candidate cover that appears inside the photo.
     *
     * @param  string  $photo  Raw image bytes of the Telegram photo.
     * @param  list<array{id: string, image: string}>  $candidates  Raw image bytes keyed by candidate id.
     * @return array{id: string, score: float, inliers: int, good_matches: int, inlier_ratio: float, correlation: float, coverage: float, area_fraction: float, quality: float, width: int, height: int}|null
     */
    public function bestMatch(string $photo, array $candidates): ?array;

    /**
     * Find the best matching cover for several photos concurrently.
     *
     * @param  array<array-key, array{photo?: string, photos?: list<string>, candidates: list<array{id: string, image: string}>}>  $requests
     * @return array<array-key, array{id: string, score: float, inliers: int, good_matches: int, inlier_ratio: float, correlation: float, coverage: float, area_fraction: float, quality: float, width: int, height: int}|null>
     */
    public function bestMatches(array $requests): array;
}
