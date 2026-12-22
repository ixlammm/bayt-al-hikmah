<?php

namespace App\Services\Telegram;

use App\Models\TelegramImport;
use App\Models\TelegramImportBook;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Downloads the first photo of a post into the import's temporary folder.
 * The image is moved onto the book when the owner confirms; discarded
 * candidates are cleaned up with the import.
 */
class CoverDownloader
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    /** @param  list<array<string, mixed>>  $media */
    public function download(array $media, TelegramImport $import, TelegramImportBook $candidate): ?string
    {
        $url = $this->photoUrl($media);

        if ($url === null) {
            return null;
        }

        try {
            $response = Http::withHeaders(['User-Agent' => $this->userAgent()])
                ->timeout(20)
                ->get($url);
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        return $this->store($response->body(), $import, (int) $candidate->id);
    }

    /**
     * Download every photo of each post (up to the configured maximum).
     *
     * @param  list<array{key?: string|int, candidate?: TelegramImportBook, media: list<array<string, mixed>>}>  $items
     * @return array<string|int, list<string>> Item key => stored photo paths in post order.
     */
    public function downloadAllPhotos(TelegramImport $import, array $items): array
    {
        $maxPhotos = max(1, (int) config('telegram.max_photos_per_post', 10));
        $tasks = [];
        $counter = 0;

        foreach ($items as $item) {
            $key = null;

            if (isset($item['key']) && (is_string($item['key']) || is_int($item['key'])) && (string) $item['key'] !== '') {
                $key = $item['key'];
            } elseif (($item['candidate'] ?? null) instanceof TelegramImportBook) {
                $key = (int) $item['candidate']->id;
            }

            if ($key === null) {
                continue;
            }

            $media = is_array($item['media'] ?? null) ? $item['media'] : [];

            foreach ($this->photoUrls($media, $maxPhotos) as $photoIndex => $url) {
                $tasks['t'.$counter++] = [
                    'key' => $key,
                    'index' => $photoIndex,
                    'url' => $url,
                ];
            }
        }

        if ($tasks === []) {
            return [];
        }

        $paths = [];
        $pending = $tasks;
        $attempts = max(1, (int) config('telegram.cover_download_attempts', 3));
        $concurrency = max(1, (int) config('telegram.cover_concurrency', 8));

        for ($attempt = 1; $attempt <= $attempts && $pending !== []; $attempt++) {
            if ($attempt > 1) {
                usleep(200_000 * ($attempt - 1));
            }

            try {
                $responses = Http::pool(
                    function (Pool $pool) use ($pending) {
                        foreach ($pending as $taskKey => $task) {
                            $pool->as($taskKey)
                                ->withHeaders([
                                    'User-Agent' => $this->userAgent(),
                                    'Accept' => 'image/avif,image/webp,image/apng,image/*,*/*;q=0.8',
                                ])
                                ->timeout(30)
                                ->get($task['url']);
                        }
                    },
                    min(count($pending), $concurrency),
                );
            } catch (Throwable) {
                $responses = [];
            }

            $nextPending = [];

            foreach ($pending as $taskKey => $task) {
                $response = $responses[$taskKey] ?? null;

                if (! $response instanceof Response || ! $response->successful()) {
                    $nextPending[$taskKey] = $task;

                    continue;
                }

                $suffix = $task['index'] === 0 ? '' : '-photo-'.$task['index'];
                $path = $this->store($response->body(), $import, $task['key'], $suffix);

                if ($path === null) {
                    $nextPending[$taskKey] = $task;

                    continue;
                }

                $paths[$task['key']][$task['index']] = $path;
            }

            $pending = $nextPending;
        }

        foreach ($paths as $key => $list) {
            ksort($list);
            $paths[$key] = array_values($list);
        }

        return $paths;
    }

    /**
     * Download the first photo for several items concurrently.
     *
     * Each item needs a `media` list and either a `key` (string/int) or a
     * `candidate` model. Paths are stored as candidate-{key}.{ext}.
     *
     * @param  list<array{key?: string|int, candidate?: TelegramImportBook, media: list<array<string, mixed>>}>  $items
     * @return array<string|int, string> Item key => stored path.
     */
    public function downloadMany(TelegramImport $import, array $items): array
    {
        $tasks = [];

        foreach ($items as $item) {
            $key = null;

            if (isset($item['key']) && (is_string($item['key']) || is_int($item['key'])) && (string) $item['key'] !== '') {
                $key = $item['key'];
            } elseif (($item['candidate'] ?? null) instanceof TelegramImportBook) {
                $key = (int) $item['candidate']->id;
            }

            if ($key === null) {
                continue;
            }

            $media = $item['media'] ?? [];
            $url = $this->photoUrl(is_array($media) ? $media : []);

            if ($url !== null) {
                $tasks['c'.$key] = [
                    'key' => $key,
                    'url' => $url,
                ];
            }
        }

        if ($tasks === []) {
            return [];
        }

        try {
            $responses = Http::pool(
                function (Pool $pool) use ($tasks) {
                    foreach ($tasks as $key => $task) {
                        $pool->as($key)
                            ->withHeaders(['User-Agent' => $this->userAgent()])
                            ->timeout(20)
                            ->get($task['url']);
                    }
                },
                max(1, (int) config('telegram.cover_concurrency', 8)),
            );
        } catch (Throwable) {
            return [];
        }

        $paths = [];

        foreach ($tasks as $key => $task) {
            $response = $responses[$key] ?? null;

            if (! $response instanceof Response || ! $response->successful()) {
                continue;
            }

            $path = $this->store($response->body(), $import, $task['key']);

            if ($path !== null) {
                $paths[$task['key']] = $path;
            }
        }

        return $paths;
    }

    /** @param  list<array<string, mixed>>  $media */
    private function photoUrl(array $media): ?string
    {
        return $this->photoUrls($media, 1)[0] ?? null;
    }

    /**
     * @param  list<array<string, mixed>>  $media
     * @return list<string>
     */
    private function photoUrls(array $media, int $limit): array
    {
        $urls = [];

        foreach ($media as $item) {
            if (count($urls) >= $limit) {
                break;
            }

            if (is_array($item)
                && ($item['type'] ?? null) === 'photo'
                && is_string($item['url'] ?? null)
                && $item['url'] !== '') {
                $urls[] = $item['url'];
            }
        }

        return $urls;
    }

    private function store(string $body, TelegramImport $import, string|int $key, string $suffix = ''): ?string
    {
        if ($body === '' || strlen($body) > self::MAX_BYTES) {
            return null;
        }

        $info = @getimagesizefromstring($body);

        if ($info === false) {
            return null;
        }

        $extension = match ($info[2]) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            IMAGETYPE_GIF => 'gif',
            default => 'jpg',
        };

        $path = "imports/{$import->id}/candidate-{$key}{$suffix}.{$extension}";

        if (! Storage::disk('public')->put($path, $body)) {
            return null;
        }

        return $path;
    }

    private function userAgent(): string
    {
        return 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0 Safari/537.36';
    }
}
