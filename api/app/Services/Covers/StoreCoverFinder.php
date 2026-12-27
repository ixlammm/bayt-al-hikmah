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
    /** @var array<string, list<string>> Product id => gallery image URLs. */
    private array $galleryCache = [];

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

            $matcherRequests['b'.$candidateId] = $this->matcherRequest($item['photos'], $payload);
            $matcherMeta['b'.$candidateId] = $candidateId;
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

        // Salla stores can have several gallery images per product, and the
        // best cover is not always the first search image. Check galleries of
        // matched products (and the top few title matches when nothing matched
        // yet) to find a better or the correct cover image.
        $galleryProducts = [];
        $galleryPlans = [];

        foreach ($chunk as $candidateId => $item) {
            $plan = [];

            if (isset($winners[$candidateId])) {
                $productIndex = $winners[$candidateId]['product_index'];
                $product = $item['products'][$productIndex] ?? null;

                if (is_array($product) && $this->hasSallaGallery($product)) {
                    $plan[$productIndex] = $product;
                    $galleryProducts[$product['id']] = $product['url'];
                }
            } else {
                $perStore = [];

                foreach ($item['products'] as $productIndex => $product) {
                    if (! is_array($product) || ! $this->hasSallaGallery($product)) {
                        continue;
                    }

                    $storeKey = (string) ($product['store'] ?? '');
                    $perStore[$storeKey] = ($perStore[$storeKey] ?? 0) + 1;

                    if ($perStore[$storeKey] > 3) {
                        continue;
                    }

                    $plan[$productIndex] = $product;
                    $galleryProducts[$product['id']] = $product['url'];
                }
            }

            if ($plan !== []) {
                $galleryPlans[$candidateId] = $plan;
            }
        }

        if ($galleryProducts !== []) {
            $galleries = $this->galleryImages($galleryProducts);
            $galleryImageRequests = [];
            $galleryUrlMap = [];

            foreach ($galleryPlans as $candidateId => $plan) {
                foreach ($plan as $productIndex => $product) {
                    foreach ($galleries[$product['id']] ?? [] as $galleryIndex => $url) {
                        $galleryKey = $product['id'].'#'.$galleryIndex;

                        if (in_array($url, [$product['image_url'], $product['original_image'] ?? null], true)) {
                            continue;
                        }

                        $galleryImageRequests[$galleryKey] = $url;
                        $galleryUrlMap[$galleryKey] = $url;
                    }
                }
            }

            $galleryImages = $galleryImageRequests === [] ? [] : $this->downloadImages($galleryImageRequests);
            $galleryMatcherRequests = [];
            $galleryMatcherMeta = [];
            $galleryProductMaps = [];

            foreach ($galleryPlans as $candidateId => $plan) {
                $payload = [];

                foreach ($plan as $productIndex => $product) {
                    foreach ($galleries[$product['id']] ?? [] as $galleryIndex => $url) {
                        $galleryKey = $product['id'].'#'.$galleryIndex;

                        if (! isset($galleryImages[$galleryKey])) {
                            continue;
                        }

                        $payload[] = ['id' => $galleryKey, 'image' => $galleryImages[$galleryKey]];
                    }
                }

                if ($payload === []) {
                    continue;
                }

                $galleryMatcherRequests['g'.$candidateId] = $this->matcherRequest($chunk[$candidateId]['photos'], $payload);
                $galleryMatcherMeta['g'.$candidateId] = $candidateId;
                $productIndexes = [];

                foreach ($plan as $productIndex => $product) {
                    $productIndexes[$product['id']] = $productIndex;
                }

                $galleryProductMaps[$candidateId] = $productIndexes;
            }

            if ($galleryMatcherRequests !== []) {
                try {
                    $galleryMatches = $this->matcher->bestMatches($galleryMatcherRequests);
                } catch (Throwable) {
                    $galleryMatches = [];
                }

                foreach ($galleryMatcherMeta as $matcherKey => $candidateId) {
                    $match = $galleryMatches[$matcherKey] ?? null;

                    if (! is_array($match) || ! isset($match['id']) || ! is_string($match['id'])) {
                        continue;
                    }

                    $galleryKey = $match['id'];
                    $productId = explode('#', $galleryKey, 2)[0];
                    $productIndex = $galleryProductMaps[$candidateId][$productId] ?? null;

                    if ($productIndex === null || ! isset($galleryImages[$galleryKey])) {
                        continue;
                    }

                    if (isset($winners[$candidateId])
                        && $this->matchRank($match) <= $this->matchRank($winners[$candidateId]['match'])) {
                        continue;
                    }

                    $winners[$candidateId] = [
                        'product_index' => $productIndex,
                        'match' => $match,
                        'bytes' => $galleryImages[$galleryKey],
                        'image_url' => $galleryUrlMap[$galleryKey] ?? null,
                    ];
                }
            }
        }

        if ($winners === []) {
            return [];
        }

        $originalRequests = [];

        foreach ($winners as $candidateId => $winner) {
            if (isset($winner['bytes']) || isset($winner['image_url'])) {
                continue;
            }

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
            $bytes = $winner['bytes']
                ?? $originals['o'.$candidateId]
                ?? $images[$fallbackKey]
                ?? null;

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
                    'image_url' => $winner['image_url'] ?? $product['original_image'],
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
     * @param  list<string>  $photos
     * @param  list<array{id: string, image: string}>  $payload
     * @return array<string, mixed>
     */
    private function matcherRequest(array $photos, array $payload): array
    {
        return count($photos) === 1
            ? ['photo' => $photos[0], 'candidates' => $payload]
            : ['photos' => $photos, 'candidates' => $payload];
    }

    /**
     * @param  array<string, mixed>  $match
     */
    private function matchRank(array $match): float
    {
        $inliers = (int) ($match['inliers'] ?? 0);
        $quality = (float) ($match['quality'] ?? 0);

        return ($quality > 0 ? $quality : 0.5) * ($inliers / ($inliers + 40.0));
    }

    /**
     * @param  array<string, mixed>  $product
     */
    private function hasSallaGallery(array $product): bool
    {
        return ($product['platform'] ?? null) === 'salla'
            && is_string($product['url'] ?? null)
            && $product['url'] !== '';
    }

    /**
     * Fetch and cache gallery image URLs from Salla product pages.
     *
     * @param  array<string, string>  $urls  Product id => product page URL.
     * @return array<string, list<string>>
     */
    private function galleryImages(array $urls): array
    {
        $missing = [];

        foreach ($urls as $productId => $url) {
            if (array_key_exists($productId, $this->galleryCache)) {
                continue;
            }

            $missing[$productId] = $url;
        }

        if ($missing !== []) {
            $responses = [];

            try {
                $responses = Http::pool(
                    function (Pool $pool) use ($missing) {
                        foreach ($missing as $productId => $url) {
                            $pool->as(md5((string) $productId))
                                ->withHeaders([
                                    'User-Agent' => (string) config('covers.user_agent'),
                                    'Accept' => 'text/html,application/xhtml+xml',
                                ])
                                ->timeout((int) config('covers.timeout', 15))
                                ->get($url);
                        }
                    },
                    max(1, (int) config('covers.search_concurrency', 8)),
                );
            } catch (Throwable) {
                $responses = [];
            }

            $allowedHosts = array_map('strtolower', (array) config('covers.allowed_image_hosts', []));

            foreach ($missing as $productId => $url) {
                $this->galleryCache[$productId] = [];
                $response = $responses[md5((string) $productId)] ?? null;

                if (! $response instanceof Response || ! $response->successful()) {
                    continue;
                }

                $body = $response->body();

                if ($body === '' || strlen($body) > 3 * 1024 * 1024) {
                    continue;
                }

                $urlsFound = $this->parseGalleryHtml($body, $allowedHosts);

                if ($urlsFound !== []) {
                    $this->galleryCache[$productId] = array_slice($urlsFound, 0, 10);
                }
            }
        }

        $result = [];

        foreach (array_keys($urls) as $productId) {
            $result[$productId] = $this->galleryCache[$productId] ?? [];
        }

        return $result;
    }

    /**
     * @param  list<string>  $allowedHosts
     * @return list<string>
     */
    private function parseGalleryHtml(string $html, array $allowedHosts): array
    {
        $matches = [];

        if (! preg_match_all("~data-images=(?:'([^']+)'|\"([^\"]+)\")~s", $html, $found, PREG_SET_ORDER)) {
            return [];
        }

        foreach ($found as $match) {
            $raw = $match[1] !== '' ? $match[1] : ($match[2] ?? '');

            if ($raw === '') {
                continue;
            }

            $data = json_decode(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);

            if (! is_array($data)) {
                continue;
            }

            $urls = [];

            foreach ($data as $image) {
                if (! is_array($image) || ! is_string($image['url'] ?? null)) {
                    continue;
                }

                $imageUrl = $image['url'];
                $parts = parse_url($imageUrl);

                if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
                    continue;
                }

                $host = strtolower($parts['host'] ?? '');

                if ($allowedHosts !== [] && ! in_array($host, $allowedHosts, true)) {
                    continue;
                }

                $urls[] = $imageUrl;
            }

            if ($urls !== []) {
                $matches = array_values(array_unique($urls));
                break;
            }
        }

        return $matches;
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
