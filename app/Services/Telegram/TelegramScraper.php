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
        $normalized = ChannelName::normalize($channel);

        if ($normalized === null) {
            throw TelegramScraperException::invalidChannel();
        }

        $url = rtrim((string) config('telegram.scraper_url'), '/');
        $token = (string) config('telegram.scraper_token');

        if ($url === '' || $token === '') {
            throw TelegramScraperException::unavailable();
        }

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout((int) config('telegram.timeout', 90))
                ->post($url.'/scrape', [
                    'channel' => $normalized,
                    'limit' => $limit,
                ]);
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

        return array_values(array_filter(array_map([$this, 'post'], $posts)));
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
