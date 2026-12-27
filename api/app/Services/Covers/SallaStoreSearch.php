<?php

namespace App\Services\Covers;

use App\Support\TitleMatcher;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Searches the Salla product index for one or more titles in every configured
 * store. Both stores use the same API endpoint; the store-identifier header
 * selects the store and the first five products per store become candidates.
 */
class SallaStoreSearch
{
    /**
     * @return list<array{
     *     id: string,
     *     store: string,
     *     store_identifier: string,
     *     product_id: string,
     *     title: string,
     *     url: ?string,
     *     image_url: string,
     *     original_image: string,
     *     price: ?float,
     *     currency: ?string
     * }>
     */
    public function search(string $title): array
    {
        return $this->searchMany([$title])[0] ?? [];
    }

    /**
     * Search several titles concurrently, keeping one result list per input
     * position. Duplicate titles share the same API calls.
     *
     * @param  list<string>  $titles
     * @return list<list<array{
     *     id: string,
     *     store: string,
     *     store_identifier: string,
     *     product_id: string,
     *     title: string,
     *     url: ?string,
     *     image_url: string,
     *     original_image: string,
     *     price: ?float,
     *     currency: ?string
     * }>>
     */
    public function searchMany(array $titles): array
    {
        $titles = array_values($titles);
        $empty = array_fill(0, count($titles), []);

        if ($titles === []) {
            return [];
        }

        $normalized = array_map(fn ($title) => TitleMatcher::searchQuery((string) $title), $titles);
        $uniqueTitles = [];

        foreach ($normalized as $index => $title) {
            if ($title !== '' && ! array_key_exists($title, $uniqueTitles)) {
                $uniqueTitles[$title] = $index;
            }
        }

        if ($uniqueTitles === []) {
            return $empty;
        }

        $stores = [];

        foreach ((array) config('covers.stores', []) as $store) {
            if (is_array($store)
                && ($store['platform'] ?? 'salla') === 'salla'
                && is_string($store['key'] ?? null)
                && is_string($store['store_identifier'] ?? null)) {
                $stores[] = $store;
            }
        }

        if ($stores === []) {
            return $empty;
        }

        $limit = max(1, (int) config('covers.candidates_per_store', 8));
        $maxResults = max($limit, (int) config('covers.search_results_per_store', 30));
        $endpoint = (string) config('covers.search_url');
        $allowedHosts = array_map('strtolower', (array) config('covers.allowed_image_hosts', []));
        $current = [];

        $titleIndexes = [];
        $position = 0;

        foreach ($uniqueTitles as $title => $originalIndex) {
            $titleIndexes[$title] = $position++;
        }

        foreach ($uniqueTitles as $title => $originalIndex) {
            $titleKey = $titleIndexes[$title];

            foreach ($stores as $storeIndex => $store) {
                $current[] = [
                    'key' => 't'.$titleKey.'-s'.$storeIndex.'-p1',
                    'title' => $title,
                    'title_index' => $titleKey,
                    'store' => $store,
                    'store_index' => $storeIndex,
                    'url' => $endpoint,
                    'query' => [
                        'source' => 'search',
                        'source_value' => $title,
                    ],
                ];
            }
        }

        $collected = [];
        $seenUrls = [];
        $round = 0;
        $endpointHost = strtolower((string) parse_url($endpoint, PHP_URL_HOST));

        while ($current !== [] && $round < 10) {
            $round++;

            try {
                $responses = Http::pool(
                    function (Pool $pool) use ($current) {
                        foreach ($current as $task) {
                            $origin = is_string($task['store']['origin'] ?? null)
                                ? rtrim($task['store']['origin'], '/')
                                : '';

                            $request = $pool->as($task['key'])
                                ->withHeaders([
                                    'accept' => 'application/json, text/plain, */*',
                                    'accept-language' => 'ar',
                                    'currency' => 'SAR',
                                    'origin' => $origin,
                                    'referer' => $origin.'/',
                                    'store-identifier' => $task['store']['store_identifier'],
                                    'user-agent' => (string) config('covers.user_agent'),
                                    'x-requested-with' => 'XMLHttpRequest',
                                ])
                                ->timeout((int) config('covers.timeout', 15));

                            if (($task['query'] ?? []) === []) {
                                $request->get($task['url']);
                            } else {
                                $request->get($task['url'], $task['query']);
                            }
                        }
                    },
                    max(1, (int) config('covers.search_concurrency', 8)),
                );
            } catch (Throwable) {
                break;
            }

            $next = [];

            foreach ($current as $task) {
                $response = $responses[$task['key']] ?? null;

                if (! $response instanceof Response || ! $response->successful()) {
                    continue;
                }

                $products = $response->json('data');

                if (! is_array($products)) {
                    continue;
                }

                $bucket = $task['title_index'].'|'.$task['store_index'];

                foreach ($products as $product) {
                    if (count($collected[$bucket] ?? []) >= $maxResults) {
                        break;
                    }

                    $collected[$bucket][] = $product;
                }

                if (count($collected[$bucket] ?? []) >= $maxResults) {
                    continue;
                }

                $nextUrl = $response->json('cursor.next');

                if (! is_string($nextUrl) || $nextUrl === '') {
                    continue;
                }

                if ($endpointHost !== '' && strtolower((string) parse_url($nextUrl, PHP_URL_HOST)) !== $endpointHost) {
                    continue;
                }

                if (isset($seenUrls[$bucket][$nextUrl])) {
                    continue;
                }

                $seenUrls[$bucket][$nextUrl] = true;
                $next[] = [
                    'key' => 't'.$task['title_index'].'-s'.$task['store_index'].'-p'.($round + 1),
                    'title' => $task['title'],
                    'title_index' => $task['title_index'],
                    'store' => $task['store'],
                    'store_index' => $task['store_index'],
                    'url' => $nextUrl,
                    'query' => [],
                ];
            }

            $current = $next;
        }

        $results = [];

        foreach ($normalized as $index => $title) {
            $titleIndex = $titleIndexes[$title] ?? null;
            $combined = [];

            if ($titleIndex === null) {
                $results[$index] = [];

                continue;
            }

            foreach ($stores as $storeIndex => $store) {
                $products = $collected[$titleIndex.'|'.$storeIndex] ?? [];

                if ($products === []) {
                    continue;
                }

                $scored = [];

                foreach ($products as $position => $product) {
                    if (! is_array($product)) {
                        continue;
                    }

                    $name = is_string($product['name'] ?? null) ? $product['name'] : '';
                    $scored[] = [
                        'score' => TitleMatcher::score($title, $name),
                        'position' => $position,
                        'product' => $product,
                    ];
                }

                usort($scored, function (array $a, array $b): int {
                    if ($a['score'] === $b['score']) {
                        return $a['position'] <=> $b['position'];
                    }

                    return $b['score'] <=> $a['score'];
                });

                $taken = 0;

                foreach ($scored as $entry) {
                    if ($taken >= $limit) {
                        break;
                    }

                    $candidate = $this->candidate($entry['product'], $store, $allowedHosts);

                    if ($candidate !== null) {
                        $combined[] = $candidate;
                        $taken++;
                    }
                }
            }

            $results[$index] = $combined;
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $store
     * @param  list<string>  $allowedHosts
     * @return array{
     *     id: string,
     *     store: string,
     *     store_identifier: string,
     *     product_id: string,
     *     title: string,
     *     url: ?string,
     *     image_url: string,
     *     original_image: string,
     *     price: ?float,
     *     currency: ?string
     * }|null
     */
    private function candidate(mixed $product, array $store, array $allowedHosts): ?array
    {
        if (! is_array($product)) {
            return null;
        }

        $productId = $product['id'] ?? null;

        if (! is_string($productId) && ! is_int($productId)) {
            return null;
        }

        $productId = (string) $productId;
        $image = $product['image'] ?? null;
        $imageUrl = is_array($image) ? ($image['url'] ?? null) : (is_string($image) ? $image : null);
        $originalImage = $product['original_image'] ?? null;

        if (! is_string($imageUrl) || ! $this->allowedUrl($imageUrl, $allowedHosts)) {
            $imageUrl = is_string($originalImage) && $this->allowedUrl($originalImage, $allowedHosts)
                ? $originalImage
                : null;
        }

        if ($imageUrl === null) {
            return null;
        }

        if (! is_string($originalImage) || ! $this->allowedUrl($originalImage, $allowedHosts)) {
            $originalImage = $imageUrl;
        }

        $name = is_string($product['name'] ?? null) ? trim($product['name']) : '';
        $price = $product['price'] ?? $product['regular_price'] ?? null;
        $url = $product['url'] ?? null;

        return [
            'id' => $store['key'].':'.$productId,
            'platform' => 'salla',
            'store' => $store['key'],
            'store_identifier' => $store['store_identifier'],
            'product_id' => $productId,
            'title' => $name,
            'url' => is_string($url) && $url !== '' ? $url : null,
            'image_url' => $imageUrl,
            'original_image' => $originalImage,
            'price' => is_numeric($price) ? (float) $price : null,
            'currency' => is_string($product['currency'] ?? null) ? $product['currency'] : null,
        ];
    }

    /**
     * @param  list<string>  $allowedHosts
     */
    private function allowedUrl(string $url, array $allowedHosts): bool
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');

        if ($host === '') {
            return false;
        }

        if ($allowedHosts === []) {
            return true;
        }

        return in_array($host, $allowedHosts, true);
    }
}
