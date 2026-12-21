<?php

namespace App\Services\Covers;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Searches the Salla product index for one title in every configured store.
 * Both stores use the same API endpoint; the store-identifier header selects
 * the store and the first five products per store become cover candidates.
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
        $title = trim($title);

        if ($title === '') {
            return [];
        }

        $limit = max(1, (int) config('covers.candidates_per_store', 5));
        $endpoint = (string) config('covers.search_url');
        $allowedHosts = array_map('strtolower', (array) config('covers.allowed_image_hosts', []));
        $stores = [];

        foreach ((array) config('covers.stores', []) as $store) {
            if (is_array($store) && is_string($store['key'] ?? null) && is_string($store['store_identifier'] ?? null)) {
                $stores[] = $store;
            }
        }

        if ($stores === []) {
            return [];
        }

        try {
            $responses = Http::pool(function (Pool $pool) use ($stores, $endpoint, $title) {
                foreach ($stores as $index => $store) {
                    $origin = is_string($store['origin'] ?? null) ? rtrim($store['origin'], '/') : '';

                    $pool->as('store-'.$index)
                        ->withHeaders([
                            'accept' => 'application/json, text/plain, */*',
                            'accept-language' => 'ar',
                            'currency' => 'SAR',
                            'origin' => $origin,
                            'referer' => $origin.'/',
                            'store-identifier' => $store['store_identifier'],
                            'user-agent' => (string) config('covers.user_agent'),
                            'x-requested-with' => 'XMLHttpRequest',
                        ])
                        ->timeout((int) config('covers.timeout', 15))
                        ->get($endpoint, [
                            'source' => 'search',
                            'source_value' => $title,
                        ]);
                }
            });
        } catch (Throwable) {
            return [];
        }

        $candidates = [];

        foreach ($stores as $index => $store) {
            $response = $responses['store-'.$index] ?? null;

            if (! $response instanceof Response || ! $response->successful()) {
                continue;
            }

            $products = $response->json('data');

            if (! is_array($products)) {
                continue;
            }

            $taken = 0;

            foreach ($products as $product) {
                if ($taken >= $limit) {
                    break;
                }

                $candidate = $this->candidate($product, $store, $allowedHosts);

                if ($candidate !== null) {
                    $candidates[] = $candidate;
                    $taken++;
                }
            }
        }

        return $candidates;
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
