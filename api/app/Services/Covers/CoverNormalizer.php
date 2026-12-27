<?php

namespace App\Services\Covers;

interface CoverNormalizer
{
    /**
     * Normalize a cover's brightness and uneven lighting.
     *
     * @return array{bytes: string, extension: string}|null
     */
    public function normalize(string $image): ?array;

    /**
     * Normalize several covers concurrently.
     *
     * @param  array<array-key, string>  $images  Raw image bytes keyed by caller key.
     * @return array<array-key, array{bytes: string, extension: string}>
     */
    public function normalizeMany(array $images): array;
}
