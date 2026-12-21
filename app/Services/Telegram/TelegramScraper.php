<?php

namespace App\Services\Telegram;

use App\Exceptions\TelegramScraperException;
use App\Support\Telegram\ChannelName;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Client for the internal Go scraper service. The service returns only the
 * fields the import needs; the raw Telegram page never reaches this app.
 */
class TelegramScraper
{
    /**
     * @return array<int, array{id: int, channel: string, url: string, date: ?string, text: string, media: array<int, array<string, mixed>>}>
     */
    public function fetch(string $channel, int $limit): array
    {
        return $this->fetchPage($channel, $limit)['posts'];
    }

    /**
     * Fetch one page of posts, optionally older than a given post id.
     *
     * @return array{
     *     posts: array<int, array{id: int, channel: string, url: string, date: ?string, text: string, media: array<int, array<string, mixed>>}>,
     *     has_more: bool,
     *     next_before: ?int
     * }
     */
    public function fetchPage(string $channel, int $limit, ?int $before = null): array
    {
        $normalized = ChannelName::normalize($channel);

        if ($normalized === null) {
            throw TelegramScraperException::invalidChannel();
        }

        $url = rtrim((string) config('telegram.scraper_url'), '/');
        $token = (string) config('telegram.scraper_token');

        if ($url === '' || $token === '') {
            throw TelegramScraperException::unavailable();
        }

        $payload = [
            'channel' => $normalized,
            'limit' => $limit,
        ];

        if ($before !== null && $before > 0) {
            $payload['before'] = $before;
        }

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout((int) config('telegram.timeout', 90))
                ->post($url.'/scrape', $payload);
        } catch (ConnectionException) {
            throw TelegramScraperException::unavailable();
        }

        if ($response->status() === 404) {
            throw TelegramScraperException::channelNotFound();
        }

        if ($response->status() === 400) {
            throw TelegramScraperException::invalidChannel();
        }

        if (! $response->successful()) {
            throw TelegramScraperException::unavailable();
        }

        $posts = $response->json('posts');

        if (! is_array($posts)) {
            throw TelegramScraperException::unavailable();
        }

        $hasMore = filter_var($response->json('has_more'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true;
        $nextBefore = filter_var($response->json('next_before'), FILTER_VALIDATE_INT);

        return [
            'posts' => array_values(array_filter(array_map([$this, 'post'], $posts))),
            'has_more' => $hasMore,
            'next_before' => $nextBefore === false || $nextBefore <= 0 ? null : (int) $nextBefore,
        ];
    }

    /**
     * @return array{id: int, channel: string, url: string, date: ?string, text: string, media: array<int, array<string, mixed>>}|null
     */
    private function post(mixed $raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }

        $id = filter_var($raw['id'] ?? null, FILTER_VALIDATE_INT);
        $text = is_string($raw['text'] ?? null) ? trim($raw['text']) : '';

        if ($id === false || $text === '') {
            return null;
        }

        $media = is_array($raw['media'] ?? null) ? $raw['media'] : [];

        return [
            'id' => (int) $id,
            'channel' => is_string($raw['channel'] ?? null) ? $raw['channel'] : '',
            'url' => is_string($raw['url'] ?? null) ? $raw['url'] : '',
            'date' => is_string($raw['date'] ?? null) ? $raw['date'] : null,
            'text' => $text,
            'media' => array_values(array_filter($media, 'is_array')),
        ];
    }
}
