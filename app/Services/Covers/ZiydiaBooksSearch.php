<?php

namespace App\Services\Covers;

use App\Support\TitleMatcher;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Searches ziydia.com through its Livewire books catalog. The page is loaded
 * once per batch to read the CSRF token, Livewire snapshot and session
 * cookies; each normalized title is sent as a Livewire `query` update.
 */
class ZiydiaBooksSearch implements StoreSearch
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
                && ($store['platform'] ?? 'salla') === 'ziydia'
                && is_string($store['key'] ?? null)
                && is_string($store['base_url'] ?? null)) {
                $stores[] = $store;
            }
        }

        if ($stores === []) {
            return $empty;
        }

        $limit = max(1, (int) config('covers.candidates_per_store', 8));
        $collected = [];

        foreach ($stores as $store) {
            $baseUrl = rtrim($store['base_url'], '/');
            $session = $this->initialSession($baseUrl);

            if ($session === null) {
                continue;
            }

            $tasks = [];

            foreach (array_keys($uniqueTitles) as $title) {
                $title = (string) $title;
                $tasks[] = ['key' => md5($title), 'title' => $title];
            }

            $responses = [];

            try {
                $responses = Http::pool(
                    function (Pool $pool) use ($tasks, $baseUrl, $session) {
                        foreach ($tasks as $task) {
                            $pool->as($task['key'])
                                ->withHeaders($session['headers'])
                                ->timeout((int) config('covers.timeout', 15))
                                ->post($baseUrl.'/livewire/update', [
                                    '_token' => $session['token'],
                                    'components' => [[
                                        'snapshot' => $session['snapshot'],
                                        'updates' => ['query' => $task['title']],
                                        'calls' => [],
                                    ]],
                                ]);
                        }
                    },
                    max(1, min(4, (int) config('covers.search_concurrency', 8))),
                );
            } catch (Throwable) {
                $responses = [];
            }

            foreach ($tasks as $task) {
                $response = $responses[$task['key']] ?? null;
                $html = $response instanceof Response && $response->successful()
                    ? $this->responseHtml($response)
                    : null;

                if ($html === null) {
                    $html = $this->singleSearch($baseUrl, $task['title']);
                }

                if ($html === null) {
                    continue;
                }

                $products = $this->parseHtml($html, $store, $task['title'], $baseUrl);

                if ($products !== []) {
                    $collected[$task['title']] = $products;
                }
            }
        }

        $results = [];

        foreach ($normalized as $index => $title) {
            $results[$index] = $collected[$title] ?? [];
        }

        return $results;
    }

    /**
     * @return array{token: string, snapshot: string, headers: array<string, string>}|null
     */
    private function initialSession(string $baseUrl): ?array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => (string) config('covers.user_agent'),
                'Accept' => 'text/html,application/xhtml+xml',
            ])
                ->timeout((int) config('covers.timeout', 15))
                ->get($baseUrl.'/books');
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        return $this->sessionFromResponse($response, $baseUrl);
    }

    /**
     * @return array{token: string, snapshot: string, headers: array<string, string>}|null
     */
    private function sessionFromResponse(Response $response, string $baseUrl): ?array
    {
        $body = $response->body();

        if (! preg_match('/<meta\s+name="csrf-token"\s+content="([^"]+)"/i', $body, $tokenMatch)) {
            return null;
        }

        $snapshot = null;

        if (preg_match_all('/wire:snapshot="([^"]+)"/i', $body, $matches)) {
            foreach ($matches[1] as $raw) {
                $decoded = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');

                if (str_contains($decoded, 'books-filter-component')) {
                    $snapshot = $decoded;
                    break;
                }
            }
        }

        if ($snapshot === null) {
            return null;
        }

        $cookies = [];
        $xsrf = null;

        try {
            $setCookies = $response->toPsrResponse()->getHeader('Set-Cookie');
        } catch (Throwable) {
            $setCookies = [];
        }

        foreach ($setCookies as $setCookie) {
            $pair = explode(';', $setCookie, 2)[0] ?? '';
            $name = trim(explode('=', $pair, 2)[0] ?? '');

            if ($name === '') {
                continue;
            }

            $cookies[] = $pair;

            if ($name === 'XSRF-TOKEN') {
                $xsrf = rawurldecode(trim(explode('=', $pair, 2)[1] ?? ''));
            }
        }

        $headers = [
            'Accept' => '*/*',
            'Origin' => $baseUrl,
            'Referer' => $baseUrl.'/books',
            'User-Agent' => (string) config('covers.user_agent'),
            'X-Livewire' => '',
        ];

        if ($cookies !== []) {
            $headers['Cookie'] = implode('; ', $cookies);
        }

        if ($xsrf !== null && $xsrf !== '') {
            $headers['X-XSRF-TOKEN'] = $xsrf;
        }

        return [
            'token' => html_entity_decode($tokenMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'snapshot' => $snapshot,
            'headers' => $headers,
        ];
    }

    private function singleSearch(string $baseUrl, string $title): ?string
    {
        $session = $this->initialSession($baseUrl);

        if ($session === null) {
            return null;
        }

        try {
            $response = Http::withHeaders($session['headers'])
                ->timeout((int) config('covers.timeout', 15))
                ->post($baseUrl.'/livewire/update', [
                    '_token' => $session['token'],
                    'components' => [[
                        'snapshot' => $session['snapshot'],
                        'updates' => ['query' => $title],
                        'calls' => [],
                    ]],
                ]);
        } catch (Throwable) {
            return null;
        }

        return $response->successful() ? $this->responseHtml($response) : null;
    }

    private function responseHtml(Response $response): ?string
    {
        $payload = $response->json();

        if (! is_array($payload) || ! is_array($payload['components'] ?? null)) {
            return null;
        }

        foreach ($payload['components'] as $component) {
            if (is_array($component) && is_string($component['effects']['html'] ?? null)) {
                return $component['effects']['html'];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $store
     * @return list<array<string, mixed>>
     */
    private function parseHtml(string $html, array $store, string $title, string $baseUrl): array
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
        $cards = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " zi-book-card ")]');

        if ($cards === false) {
            return [];
        }

        $baseHost = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
        $scored = [];
        $position = 0;

        foreach ($cards as $card) {
            if (! $card instanceof DOMElement) {
                continue;
            }

            $linkNode = $xpath->query('.//a[@href]', $card)->item(0);
            $titleNode = $xpath->query('.//h3', $card)->item(0);
            $imageNode = $xpath->query('.//img', $card)->item(0);

            if (! $linkNode instanceof DOMElement || ! $titleNode instanceof DOMElement || ! $imageNode instanceof DOMElement) {
                continue;
            }

            $productTitle = trim((string) preg_replace('/\s+/u', ' ', $titleNode->textContent));
            $url = $this->resolveUrl($baseUrl, $linkNode->getAttribute('href'), $baseHost);
            $imageValue = $imageNode->getAttribute('src');

            if ($imageValue === '') {
                $imageValue = $imageNode->getAttribute('data-src');
            }

            $imageUrl = $this->resolveUrl($baseUrl, $imageValue, $baseHost);

            if ($productTitle === '' || $url === null || $imageUrl === null) {
                continue;
            }

            preg_match('/\/book\/(\d+)/', $url, $idMatch);
            $productId = $idMatch[1] ?? '';

            if ($productId === '') {
                preg_match('/\/book\/image\/(\d+)/', $imageUrl, $idMatch);
                $productId = $idMatch[1] ?? '';
            }

            if ($productId === '') {
                continue;
            }

            $scored[] = [
                'score' => TitleMatcher::score($title, $productTitle),
                'position' => $position++,
                'product' => [
                    'id' => $store['key'].':'.$productId,
                    'platform' => 'ziydia',
                    'store' => $store['key'],
                    'store_identifier' => (string) ($store['store_identifier'] ?? ''),
                    'product_id' => $productId,
                    'title' => $productTitle,
                    'url' => $url,
                    'image_url' => $imageUrl,
                    'original_image' => $imageUrl,
                    'price' => null,
                    'currency' => null,
                ],
            ];
        }

        usort($scored, function (array $a, array $b): int {
            if ($a['score'] === $b['score']) {
                return $a['position'] <=> $b['position'];
            }

            return $b['score'] <=> $a['score'];
        });

        $limit = max(1, (int) config('covers.candidates_per_store', 8));

        return array_map(
            fn (array $entry) => $entry['product'],
            array_slice($scored, 0, $limit),
        );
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
