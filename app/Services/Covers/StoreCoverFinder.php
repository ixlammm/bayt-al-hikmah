<?php

namespace App\Services\Covers;

use App\Models\TelegramImport;
use App\Models\TelegramImportBook;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Searches the partner stores for a candidate's title, sends up to five
 * covers per store to the matcher against the Telegram photo, and saves the
 * matched store cover when one is found.
 */
class StoreCoverFinder
{
    public function __construct(
        private readonly SallaStoreSearch $search,
        private readonly CoverMatcher $matcher,
    ) {}

    /**
     * @return array{
     *     path: string,
     *     match: array{
     *         store: string,
     *         store_identifier: string,
     *         product_id: string,
     *         title: string,
     *         url: ?string,
     *         image_url: string,
     *         price: ?float,
     *         currency: ?string,
     *         score: float,
     *         inliers: int,
     *         good_matches: int,
     *         inlier_ratio: float,
     *         correlation: float,
     *         coverage: float,
     *         area_fraction: float
     *     }
     * }|null
     */
    public function find(TelegramImport $import, TelegramImportBook $candidate): ?array
    {
        $title = trim((string) $candidate->title);
        $photoPath = $candidate->cover_path;

        if ($title === '' || ! is_string($photoPath) || $photoPath === '') {
            return null;
        }

        if (! Storage::disk('public')->exists($photoPath)) {
            return null;
        }

        $photo = Storage::disk('public')->get($photoPath);

        if (! is_string($photo) || $photo === '') {
            return null;
        }

        try {
            $candidates = $this->search->search($title);
        } catch (Throwable) {
            return null;
        }

        if ($candidates === []) {
            return null;
        }

        // Keep the original candidate index while fetching the images so the
        // search ordering and the product metadata stay paired.
        $images = $this->downloadCandidateImages($candidates);

        if ($images === []) {
            return null;
        }

        $payload = [];

        foreach ($images as $index => $bytes) {
            $payload[] = [
                'id' => $candidates[$index]['id'],
                'image' => $bytes,
            ];
        }

        try {
            $match = $this->matcher->bestMatch($photo, $payload);
        } catch (Throwable) {
            return null;
        }

        if ($match === null) {
            return null;
        }

        $selectedIndex = null;

        foreach ($payload as $position => $item) {
            if ($item['id'] === $match['id']) {
                $selectedIndex = $position;
                break;
            }
        }

        if ($selectedIndex === null) {
            return null;
        }

        $selectedPosition = array_keys($images)[$selectedIndex] ?? null;

        if ($selectedPosition === null) {
            return null;
        }

        $selected = $candidates[$selectedPosition];
        $bytes = $selected['original_image'] !== $selected['image_url']
            ? ($this->downloadImage($selected['original_image']) ?? $images[$selectedPosition])
            : $images[$selectedPosition];
        $info = @getimagesizefromstring($bytes);

        if ($info === false) {
            return null;
        }

        $extension = match ($info[2]) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            IMAGETYPE_GIF => 'gif',
            default => 'jpg',
        };

        $path = "imports/{$import->id}/candidate-{$candidate->id}-store.{$extension}";

        if (! Storage::disk('public')->put($path, $bytes)) {
            return null;
        }

        return [
            'path' => $path,
            'match' => [
                'store' => $selected['store'],
                'store_identifier' => $selected['store_identifier'],
                'product_id' => $selected['product_id'],
                'title' => $selected['title'],
                'url' => $selected['url'],
                'image_url' => $selected['original_image'],
                'price' => $selected['price'],
                'currency' => $selected['currency'],
                'score' => $match['score'],
                'inliers' => $match['inliers'],
                'good_matches' => $match['good_matches'],
                'inlier_ratio' => $match['inlier_ratio'],
                'correlation' => $match['correlation'],
                'coverage' => $match['coverage'],
                'area_fraction' => $match['area_fraction'],
            ],
        ];
    }

    /**
     * @param  list<array{image_url: string}>  $candidates
     * @return array<int, string> Candidate index => raw image bytes.
     */
    private function downloadCandidateImages(array $candidates): array
    {
        $requests = [];

        foreach ($candidates as $index => $candidate) {
            $requests['candidate-'.$index] = $candidate['image_url'];
        }

        $maxBytes = (int) config('covers.max_image_bytes', 4 * 1024 * 1024);

        try {
            $responses = Http::pool(function (Pool $pool) use ($requests) {
                foreach ($requests as $key => $url) {
                    $pool->as($key)
                        ->withHeaders(['User-Agent' => (string) config('covers.user_agent')])
                        ->timeout((int) config('covers.timeout', 15))
                        ->get($url);
                }
            });
        } catch (Throwable) {
            return [];
        }

        $images = [];

        foreach (array_keys($requests) as $key) {
            $response = $responses[$key] ?? null;

            if (! $response instanceof Response || ! $response->successful()) {
                continue;
            }

            $body = $response->body();

            if ($body === '' || strlen($body) > $maxBytes) {
                continue;
            }

            if (@getimagesizefromstring($body) === false) {
                continue;
            }

            $images[(int) substr((string) $key, strlen('candidate-'))] = $body;
        }

        return $images;
    }

    private function downloadImage(string $url): ?string
    {
        $maxBytes = (int) config('covers.max_image_bytes', 4 * 1024 * 1024);

        try {
            $response = Http::withHeaders(['User-Agent' => (string) config('covers.user_agent')])
                ->timeout((int) config('covers.timeout', 15))
                ->get($url);
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $body = $response->body();

        if ($body === '' || strlen($body) > $maxBytes) {
            return null;
        }

        return @getimagesizefromstring($body) === false ? null : $body;
    }
}
