<?php

namespace Tests\Feature;

use App\Models\Library;
use App\Models\TelegramImport;
use App\Services\Telegram\CoverDownloader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CoverDownloaderTest extends TestCase
{
    use RefreshDatabase;

    /** 1x1 transparent PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl2nWQAAAAASUVORK5CYII=';

    public function test_it_downloads_every_photo_and_retries_failed_downloads(): void
    {
        Storage::fake('public');

        $library = Library::factory()->create();
        $import = TelegramImport::factory()->create(['library_id' => $library->id]);
        $attempts = [];

        Http::fake([
            'https://cdn.test/*' => function ($request) use (&$attempts) {
                $url = $request->url();
                $attempts[$url] = ($attempts[$url] ?? 0) + 1;

                if (str_ends_with($url, 'first.jpg') && $attempts[$url] === 1) {
                    return Http::response('temporary failure', 500);
                }

                return Http::response(base64_decode(self::PNG));
            },
        ]);

        $paths = app(CoverDownloader::class)->downloadAllPhotos($import, [[
            'key' => '101-0',
            'media' => [
                ['type' => 'photo', 'url' => 'https://cdn.test/first.jpg'],
                ['type' => 'photo', 'url' => 'https://cdn.test/second.jpg'],
            ],
        ]]);

        $this->assertSame(2, $attempts['https://cdn.test/first.jpg']);
        $this->assertSame(1, $attempts['https://cdn.test/second.jpg']);
        $this->assertArrayHasKey('101-0', $paths);
        $this->assertCount(2, $paths['101-0']);
        $this->assertSame("imports/{$import->id}/candidate-101-0.png", $paths['101-0'][0]);
        $this->assertSame("imports/{$import->id}/candidate-101-0-photo-1.png", $paths['101-0'][1]);
        Storage::disk('public')->assertExists($paths['101-0'][0]);
        Storage::disk('public')->assertExists($paths['101-0'][1]);
    }
}
