<?php

namespace App\Services\Telegram;

use App\Models\TelegramImport;
use App\Models\TelegramImportBook;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Downloads the first photo of a post into the import's temporary folder.
 * The image is moved onto the book when the owner confirms; discarded
 * candidates are cleaned up with the import.
 */
class CoverDownloader
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0 Safari/537.36';

    /** @param  list<array<string, mixed>>  $media */
    public function download(array $media, TelegramImport $import, TelegramImportBook $candidate): ?string
    {
        $url = null;

        foreach ($media as $item) {
            if (($item['type'] ?? null) === 'photo' && is_string($item['url'] ?? null) && $item['url'] !== '') {
                $url = $item['url'];
                break;
            }
        }

        if ($url === null) {
            return null;
        }

        try {
            $response = Http::withHeaders(['User-Agent' => self::USER_AGENT])
                ->timeout(20)
                ->get($url);
        } catch (\Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $body = $response->body();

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

        $path = "imports/{$import->id}/candidate-{$candidate->id}.{$extension}";

        if (! Storage::disk('public')->put($path, $body)) {
            return null;
        }

        return $path;
    }
}
