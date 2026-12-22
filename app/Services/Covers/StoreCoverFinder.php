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
 * Searches the partner stores for candidate titles, sends up to five covers
 * per store to the matcher against each Telegram photo, and saves the matched
 * store covers. Works in chunks so searches, downloads and matching run in
 * parallel without holding every image in memory at once.
 */
class StoreCoverFinder
{
    public function __construct(
        private readonly StoreSearch $search,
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
     *         area_fraction: float,
     *         quality: float,
     *         width: int,
     *         height: int
     *     }
     * }|null
     */
    public function find(TelegramImport $import, TelegramImportBook $candidate): ?array
    {
        $results = $this->findMany($import, [$candidate]);

        return $results[(int) $candidate->id] ?? null;
    }

    /**
     * @param  iterable<TelegramImportBook>  $candidates
     * @param  (callable(array<int, array{path: string, match: array<string, mixed>}>): void)|null  $onChunk
     * @return array<string|int, array{path: string, match: array<string, mixed>}>
     */
    public function findMany(TelegramImport $import, iterable $candidates, ?callable $onChunk = null): array
    {
        $items = [];

        foreach ($candidates as $candidate) {
            if (! $candidate instanceof TelegramImportBook) {
                continue;
            }

            $items[] = [
                'key' => (int) $candidate->id,
                'title' => (string) $candidate->title,
                'cover_path' => $candidate->cover_path,
            ];
        }

        return $this->findItems($import, $items, $onChunk);
    }

    /**
     * Match store covers for items that have a downloaded Telegram photo,
     * keyed by an arbitrary item key (candidate id or temporary key).
     *
     * @param  list<array{key: string|int, title: string, cover_path?: ?string, photos?: list<string>}>  $items
     * @param  (callable(array<string|int, array{path: string, match: array<string, mixed>}>): void)|null  $onChunk
     * @return array<string|int, array{path: string, match: array<string, mixed>}>
     */
    public function findItems(TelegramImport $import, array $items, ?callable $onChunk = null): array
    {
        $list = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $key = $item['key'] ?? null;

            if (! is_string($key) && ! is_int($key)) {
                continue;
            }

            $title = trim((string) ($item['title'] ?? ''));
            $photoPaths = is_array($item['photos'] ?? null) ? $item['photos'] : array_filter([$item['cover_path'] ?? null], 'is_string');

            if ($title === '' || $photoPaths === []) {
                continue;
            }

            $photos = [];

            foreach ($photoPaths as $photoPath) {
                if (! is_string($photoPath) || $photoPath === '' || ! Storage::disk('public')->exists($photoPath)) {
                    continue;
                }

                $photo = Storage::disk('public')->get($photoPath);

                if (is_string($photo) && $photo !== '') {
                    $photos[] = $photo;
                }
            }

            if ($photos === []) {
                continue;
            }

            $list[$key] = [
                'title' => $title,
                'photos' => $photos,
            ];
        }

        if ($list === []) {
            return [];
        }

        $ids = array_keys($list);
        $titles = [];

        foreach ($ids as $id) {
            $titles[] = $list[$id]['title'];
        }

        try {
            $searches = $this->search->searchMany($titles);
        } catch (Throwable) {
            return [];
        }

        $work = [];

        foreach ($ids as $position => $id) {
            $products = $searches[$position] ?? [];

            if (! is_array($products) || $products === []) {
                continue;
            }

            $work[$id] = [
                'photos' => $list[$id]['photos'],
                'products' => $products,
            ];
        }

        if ($work === []) {
            return [];
        }

        $results = [];
        $chunkSize = max(1, (int) config('covers.parallel_books', 2));

        foreach (array_chunk($work, $chunkSize, true) as $chunk) {
            $found = $this->processChunk($import, $chunk);

            if ($found !== []) {
                $results += $found;

                if ($onChunk !== null) {
                    $onChunk($found);
                }
            }
        }

        return $results;
    }

    /**
     * @param  array<string|int, array{photos: list<string>, products: list<array<string, mixed>>}>  $chunk
     * @return array<string|int, array{path: string, match: array<string, mixed>}>
     */
    private function processChunk(TelegramImport $import, array $chunk): array
    {
        $imageRequests = [];

        foreach ($chunk as $candidateId => $item) {
            foreach ($item['products'] as $productIndex => $product) {
                $key = 'c'.$candidateId.'-p'.$productIndex;
                $imageRequests[$key] = $product['image_url'];
            }
        }

        $images = $this->downloadImages($imageRequests);

        if ($images === []) {
            return [];
        }

        $matcherRequests = [];
        $matcherMeta = [];

        foreach ($chunk as $candidateId => $item) {
            $payload = [];

            foreach (array_keys($item['products']) as $productIndex) {
                $key = 'c'.$candidateId.'-p'.$productIndex;

                if (! isset($images[$key])) {
                    continue;
                }

                $payload[] = [
                    'id' => $item['products'][$productIndex]['id'],
                    'image' => $images[$key],
                ];
            }

            if ($payload === []) {
                continue;
            }

            $matcherKey = 'b'.$candidateId;
            $photos = $item['photos'];
            $matcherRequests[$matcherKey] = count($photos) === 1
                ? ['photo' => $photos[0], 'candidates' => $payload]
                : ['photos' => $photos, 'candidates' => $payload];
            $matcherMeta[$matcherKey] = $candidateId;
        }

        if ($matcherRequests === []) {
            return [];
        }

        try {
            $matches = $this->matcher->bestMatches($matcherRequests);
        } catch (Throwable) {
            return [];
        }

        $winners = [];

        foreach ($matcherMeta as $matcherKey => $candidateId) {
            $match = $matches[$matcherKey] ?? null;

            if (! is_array($match) || ! isset($match['id'])) {
                continue;
            }

            $selectedIndex = null;

            foreach ($chunk[$candidateId]['products'] as $productIndex => $product) {
                if ($product['id'] === $match['id']) {
                    $selectedIndex = $productIndex;
                    break;
                }
            }

            if ($selectedIndex === null) {
                continue;
            }

            $winners[$candidateId] = [
                'product_index' => $selectedIndex,
                'match' => $match,
            ];
        }

        if ($winners === []) {
            return [];
        }

        $originalRequests = [];

        foreach ($winners as $candidateId => $winner) {
            $product = $chunk[$candidateId]['products'][$winner['product_index']];

            if ($product['original_image'] !== $product['image_url']) {
                $originalRequests['o'.$candidateId] = $product['original_image'];
            }
        }

        $originals = $originalRequests === [] ? [] : $this->downloadImages($originalRequests);
        $results = [];

        foreach ($winners as $candidateId => $winner) {
            $product = $chunk[$candidateId]['products'][$winner['product_index']];
            $fallbackKey = 'c'.$candidateId.'-p'.$winner['product_index'];
            $bytes = $originals['o'.$candidateId] ?? $images[$fallbackKey] ?? null;

            if (! is_string($bytes) || $bytes === '') {
                continue;
            }

            $info = @getimagesizefromstring($bytes);

            if ($info === false) {
                continue;
            }

            $extension = match ($info[2]) {
                IMAGETYPE_PNG => 'png',
                IMAGETYPE_WEBP => 'webp',
                IMAGETYPE_GIF => 'gif',
                default => 'jpg',
            };

            $path = "imports/{$import->id}/candidate-{$candidateId}-store.{$extension}";

            if (! Storage::disk('public')->put($path, $bytes)) {
                continue;
            }

            $match = $winner['match'];

            $results[$candidateId] = [
                'path' => $path,
                'match' => [
                    'store' => $product['store'],
                    'store_identifier' => $product['store_identifier'],
                    'product_id' => $product['product_id'],
                    'title' => $product['title'],
                    'url' => $product['url'],
                    'image_url' => $product['original_image'],
                    'price' => $product['price'],
                    'currency' => $product['currency'],
                    'score' => (float) ($match['score'] ?? 0),
                    'inliers' => (int) ($match['inliers'] ?? 0),
                    'good_matches' => (int) ($match['good_matches'] ?? 0),
                    'inlier_ratio' => (float) ($match['inlier_ratio'] ?? 0),
                    'correlation' => (float) ($match['correlation'] ?? 0),
                    'coverage' => (float) ($match['coverage'] ?? 0),
                    'area_fraction' => (float) ($match['area_fraction'] ?? 0),
                    'quality' => (float) ($match['quality'] ?? 0),
                    'width' => (int) ($match['width'] ?? 0),
                    'height' => (int) ($match['height'] ?? 0),
                ],
            ];
        }

        return $results;
    }

    /**
     * @param  array<string, string>  $urls
     * @return array<string, string>
     */
    private function downloadImages(array $urls): array
    {
        if ($urls === []) {
            return [];
        }

        $maxBytes = (int) config('covers.max_image_bytes', 4 * 1024 * 1024);

        try {
            $responses = Http::pool(
                function (Pool $pool) use ($urls) {
                    foreach ($urls as $key => $url) {
                        $pool->as($key)
                            ->withHeaders(['User-Agent' => (string) config('covers.user_agent')])
                            ->timeout((int) config('covers.timeout', 15))
                            ->get($url);
                    }
                },
                max(1, (int) config('covers.download_concurrency', 12)),
            );
        } catch (Throwable) {
            return [];
        }

        $images = [];

        foreach ($urls as $key => $url) {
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

            $images[$key] = $body;
        }

        return $images;
    }
}
