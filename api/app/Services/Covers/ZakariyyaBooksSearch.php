<?php

namespace App\Services\Covers;

use App\Support\TitleMatcher;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Searches zakariyyabooks.com (WordPress/WooCommerce) through its public
 * zb_suggest AJAX endpoint. The returned thumbnails are upgraded to the full
 * uploaded image for cover matching and book covers.
 */
class ZakariyyaBooksSearch implements StoreSearch
{
    /**
     * @return list<array<string, mixed>>
     */
    public function search(string $title): array
    {
        return $this->searchMany([$title])[0] ?? [];
    }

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
                && ($store['platform'] ?? 'salla') === 'zakariyyabooks'
                && is_string($store['key'] ?? null)
                && is_string($store['base_url'] ?? null)) {
                $stores[] = $store;
            }
        }

        if ($stores === []) {
            return $empty;
        }

        $limit = max(1, (int) config('covers.candidates_per_store', 8));
        $tasks = [];

        foreach (array_keys($uniqueTitles) as $title) {
            $title = (string) $title;

            foreach ($stores as $storeIndex => $store) {
                $tasks[] = [
                    'key' => md5($title).'|'.$storeIndex,
                    'title' => $title,
                    'store' => $store,
                    'store_index' => $storeIndex,
                ];
            }
        }

        try {
            $responses = Http::pool(
                function (Pool $pool) use ($tasks) {
                    foreach ($tasks as $task) {
                        $baseUrl = rtrim($task['store']['base_url'], '/');

                        $pool->as($task['key'])
                            ->withHeaders([
                                'accept' => 'application/json, text/plain, */*',
                                'referer' => $baseUrl.'/',
                                'user-agent' => (string) config('covers.user_agent'),
                            ])
                            ->timeout((int) config('covers.timeout', 15))
                            ->get($baseUrl.'/wp-admin/admin-ajax.php', [
                                'action' => 'zb_suggest',
                                'q' => $task['title'],
                            ]);
                    }
                },
                max(1, (int) config('covers.search_concurrency', 8)),
            );
        } catch (Throwable) {
            return $empty;
        }

        $collected = [];

        foreach ($tasks as $task) {
            $response = $responses[$task['key']] ?? null;

            if (! $response instanceof Response || ! $response->successful()) {
                continue;
            }

            $products = $this->parseJson($response->body(), $task['store']);

            if ($products !== []) {
                $collected[$task['title']][$task['store_index']] = $products;
            }
        }

        $results = [];

        foreach ($normalized as $index => $title) {
            $combined = [];

            foreach (array_keys($stores) as $storeIndex) {
                $products = $collected[$title][$storeIndex] ?? [];

                if ($products === []) {
                    continue;
                }

                $scored = [];

                foreach ($products as $position => $product) {
                    $scored[] = [
                        'score' => TitleMatcher::score($title, $product['title']),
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

                foreach (array_slice($scored, 0, $limit) as $entry) {
                    $combined[] = $entry['product'];
                }
            }

            $results[$index] = $combined;
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $store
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
    private function parseJson(string $body, array $store): array
    {
        $payload = json_decode($body, true);

        if (! is_array($payload) || ! is_array($payload['products'] ?? null)) {
            return [];
        }

        $baseUrl = rtrim($store['base_url'], '/');
        $baseHost = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
        $products = [];

        foreach ($payload['products'] as $product) {
            if (! is_array($product)) {
                continue;
            }

            $title = is_string($product['t'] ?? null) ? trim($product['t']) : '';
            $url = is_string($product['u'] ?? null) ? trim($product['u']) : '';
            $image = is_string($product['i'] ?? null) ? trim($product['i']) : '';

            if ($title === '' || $image === '') {
                continue;
            }

            $url = $this->resolveUrl($baseUrl, $url, $baseHost);
            $imageUrl = $this->resolveUrl($baseUrl, $image, $baseHost);

            if ($imageUrl === null) {
                continue;
            }

            $productId = md5($title);

            if ($url !== null) {
                $path = rawurldecode(trim((string) parse_url($url, PHP_URL_PATH), '/'));

                if ($path !== '') {
                    $segments = explode('/', $path);
                    $productId = (string) end($segments);
                }
            }

            $fullImage = $this->fullImageUrl($imageUrl);
            $priceText = is_string($product['p'] ?? null) ? strip_tags($product['p']) : '';
            $price = null;

            if (preg_match('/(\d+(?:[.,]\d+)?)/', $priceText, $matches)) {
                $price = (float) str_replace(',', '.', $matches[1]);
            }

            $currency = match (true) {
                str_contains($priceText, '£') || str_contains((string) ($product['p'] ?? ''), '&pound;') => 'GBP',
                str_contains($priceText, '€') => 'EUR',
                str_contains($priceText, '$') => 'USD',
                default => null,
            };

            $products[] = [
                'id' => $store['key'].':'.$productId,
                'platform' => 'zakariyyabooks',
                'store' => $store['key'],
                'store_identifier' => (string) ($store['store_identifier'] ?? ''),
                'product_id' => $productId,
                'title' => $title,
                'url' => $url,
                'image_url' => $fullImage,
                'original_image' => $fullImage,
                'price' => $price,
                'currency' => $currency,
            ];
        }

        return $products;
    }

    private function fullImageUrl(string $url): string
    {
        return (string) preg_replace('/-\d+x\d+(?=\.(?:jpe?g|png|webp|gif)(?:\?|$))/i', '', $url);
    }

    private function resolveUrl(string $baseUrl, string $value, string $baseHost): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (str_starts_with($value, '//')) {
            $value = 'https:'.$value;
        } elseif (! preg_match('#^https?://#i', $value)) {
            $value = $baseUrl.'/'.ltrim($value, '/');
        }

        $parts = parse_url($value);

        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower($parts['host'] ?? '');

        if ($host === '' || $host !== $baseHost) {
            return null;
        }

        return $value;
    }
}
