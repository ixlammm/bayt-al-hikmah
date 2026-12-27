<?php

namespace App\Services\Covers;

use App\Support\TitleMatcher;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Searches https://www.maisondennour.com through its public search page.
 * The site is not Salla; results are HTML cards with a title, link and cover
 * image. Results are ranked by title similarity before limiting candidates.
 */
class MaisonEnnourSearch implements StoreSearch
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
                && ($store['platform'] ?? 'salla') === 'maisondennour'
                && is_string($store['key'] ?? null)
                && is_string($store['base_url'] ?? null)) {
                $stores[] = $store;
            }
        }

        if ($stores === []) {
            return $empty;
        }

        $limit = max(1, (int) config('covers.candidates_per_store', 8));
        $maxResults = max($limit, (int) config('covers.search_results_per_store', 30));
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
                                'accept' => 'text/html,application/xhtml+xml',
                                'accept-language' => 'fr,ar;q=0.9',
                                'user-agent' => (string) config('covers.user_agent'),
                            ])
                            ->timeout((int) config('covers.timeout', 15))
                            ->get($baseUrl.'/recherche', ['q' => $task['title']]);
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

            $products = $this->parseHtml(
                $response->body(),
                $task['store'],
                $maxResults,
            );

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
    private function parseHtml(string $html, array $store, int $maxResults): array
    {
        if (trim($html) === '') {
            return [];
        }

        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOWARNING | LIBXML_NOERROR);
        } catch (Throwable) {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);

            return [];
        }

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($dom);
        $cards = $xpath->query('//article[contains(concat(" ", normalize-space(@class), " "), " card ")]');

        if ($cards === false) {
            return [];
        }

        $baseUrl = rtrim($store['base_url'], '/');
        $baseHost = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
        $products = [];

        foreach ($cards as $card) {
            if (count($products) >= $maxResults) {
                break;
            }

            $linkNode = $xpath->query('.//a[contains(concat(" ", normalize-space(@class), " "), " card__img ")]', $card)->item(0)
                ?? $xpath->query('.//h3[contains(concat(" ", normalize-space(@class), " "), " card__title ")]//a', $card)->item(0);
            $titleNode = $xpath->query('.//h3[contains(concat(" ", normalize-space(@class), " "), " card__title ")]//a', $card)->item(0)
                ?? $xpath->query('.//h3', $card)->item(0);
            $imageNode = $xpath->query('.//a[contains(concat(" ", normalize-space(@class), " "), " card__img ")]//img', $card)->item(0)
                ?? $xpath->query('.//img', $card)->item(0);

            if (! $linkNode instanceof \DOMElement || ! $titleNode instanceof \DOMElement || ! $imageNode instanceof \DOMElement) {
                continue;
            }

            $productTitle = trim((string) preg_replace('/\s+/u', ' ', $titleNode->textContent));

            if ($productTitle === '') {
                continue;
            }

            $url = $this->resolveUrl($baseUrl, $linkNode->getAttribute('href'), $baseHost);
            $imageUrl = $this->resolveUrl($baseUrl, $imageNode->getAttribute('src'), $baseHost);

            if ($url === null || $imageUrl === null) {
                continue;
            }

            $idNode = $xpath->query('.//input[@name="id"]', $card)->item(0);
            $productId = $idNode instanceof \DOMElement && trim($idNode->getAttribute('value')) !== ''
                ? trim($idNode->getAttribute('value'))
                : basename((string) parse_url($url, PHP_URL_PATH));

            if ($productId === '') {
                continue;
            }

            $priceNode = $xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " card__price ")]', $card)->item(0);
            $priceText = $priceNode?->textContent ?? '';
            $price = null;

            if (preg_match('/(\d+(?:[.,]\d+)?)/', $priceText, $matches)) {
                $price = (float) str_replace(',', '.', $matches[1]);
            }

            $currency = str_contains($priceText, '€') ? 'EUR' : null;

            $products[] = [
                'id' => $store['key'].':'.$productId,
                'platform' => 'maisondennour',
                'store' => $store['key'],
                'store_identifier' => (string) ($store['store_identifier'] ?? ''),
                'product_id' => $productId,
                'title' => $productTitle,
                'url' => $url,
                'image_url' => $imageUrl,
                'original_image' => $imageUrl,
                'price' => $price,
                'currency' => $currency,
            ];
        }

        return $products;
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
