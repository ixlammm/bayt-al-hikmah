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
     * Download the first photo for several candidates concurrently.
     *
     * @param  list<array{candidate: TelegramImportBook, media: list<array<string, mixed>>}>  $items
     * @return array<int, string> Candidate id => stored path.
     */
    public function downloadMany(TelegramImport $import, array $items): array
    {
        $tasks = [];

        foreach ($items as $item) {
            $candidate = $item['candidate'] ?? null;
            $media = $item['media'] ?? [];

            if (! $candidate instanceof TelegramImportBook) {
                continue;
            }

            $url = $this->photoUrl(is_array($media) ? $media : []);

            if ($url !== null) {
                $tasks['c'.$candidate->id] = [
                    'candidate_id' => (int) $candidate->id,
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

            $path = $this->store($response->body(), $import, $task['candidate_id']);

            if ($path !== null) {
                $paths[$task['candidate_id']] = $path;
            }
        }

        return $paths;
    }

    /** @param  list<array<string, mixed>>  $media */
    private function photoUrl(array $media): ?string
    {
        foreach ($media as $item) {
            if (is_array($item)
                && ($item['type'] ?? null) === 'photo'
                && is_string($item['url'] ?? null)
                && $item['url'] !== '') {
                return $item['url'];
            }
        }

        return null;
    }

    private function store(string $body, TelegramImport $import, int $candidateId): ?string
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

        $path = "imports/{$import->id}/candidate-{$candidateId}.{$extension}";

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
