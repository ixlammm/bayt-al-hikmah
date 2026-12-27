<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Category;
use App\Models\Library;
use App\Services\Covers\HttpCoverNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CoverNormalizerTest extends TestCase
{
    use RefreshDatabase;

    public function test_http_normalizer_posts_the_cover_and_returns_normalized_bytes(): void
    {
        config([
            'covers.normalizer_enabled' => true,
            'covers.reconstructor_enabled' => false,
            'covers.normalizer_url' => 'http://covers.test',
            'covers.normalizer_token' => 'secret-token',
        ]);

        $source = $this->jpegBytes([40, 40, 40]);
        $normalized = $this->jpegBytes([120, 100, 80], 80, 120);

        Http::fake([
            'http://covers.test/normalize' => Http::response([
                'image' => base64_encode($normalized),
                'mime' => 'image/jpeg',
                'extension' => 'jpg',
            ]),
        ]);

        $result = app(HttpCoverNormalizer::class)->normalize($source);

        $this->assertNotNull($result);
        $this->assertSame($normalized, $result['bytes']);
        $this->assertSame('jpg', $result['extension']);

        Http::assertSent(fn (Request $request) => $request->url() === 'http://covers.test/normalize'
            && $request->hasHeader('Authorization', 'Bearer secret-token')
            && $request['image'] === base64_encode($source)
            && $request['reconstruct_palette'] === false);
    }

    public function test_http_normalizer_requests_reconstruction_only_when_enabled(): void
    {
        config([
            'covers.normalizer_enabled' => true,
            'covers.reconstructor_enabled' => true,
            'covers.normalizer_url' => 'http://covers.test',
            'covers.normalizer_token' => 'secret-token',
        ]);

        $source = $this->jpegBytes([40, 40, 40]);

        Http::fake([
            'http://covers.test/normalize' => Http::response([
                'image' => base64_encode($source),
                'extension' => 'jpg',
            ]),
        ]);

        app(HttpCoverNormalizer::class)->normalize($source);

        Http::assertSent(fn (Request $request) => $request['reconstruct_palette'] === true);
    }

    public function test_http_normalizer_respects_disabled_master_switch(): void
    {
        config([
            'covers.normalizer_enabled' => false,
            'covers.normalizer_url' => 'http://covers.test',
            'covers.normalizer_token' => 'secret-token',
        ]);

        Http::fake(['*' => Http::response(['image' => 'should-not-be-called'])]);

        $this->assertNull(app(HttpCoverNormalizer::class)->normalize($this->jpegBytes([40, 40, 40])));
        $this->assertSame([], app(HttpCoverNormalizer::class)->normalizeMany(['a' => $this->jpegBytes([40, 40, 40])]));
        Http::assertNothingSent();
    }

    public function test_http_normalizer_skips_invalid_images_and_falls_back_on_failure(): void
    {
        config([
            'covers.normalizer_enabled' => true,
            'covers.reconstructor_enabled' => false,
            'covers.normalizer_url' => 'http://covers.test',
            'covers.normalizer_token' => 'secret-token',
        ]);

        Http::fake(['*' => Http::response('unavailable', 503)]);

        $this->assertNull(app(HttpCoverNormalizer::class)->normalize('not-an-image'));
        Http::assertNothingSent();

        $this->assertNull(app(HttpCoverNormalizer::class)->normalize($this->jpegBytes([70, 80, 90])));
    }

    public function test_command_normalizes_existing_imported_covers(): void
    {
        Storage::fake('public');
        config([
            'covers.normalizer_enabled' => true,
            'covers.reconstructor_enabled' => false,
            'covers.normalizer_url' => 'http://covers.test',
            'covers.normalizer_token' => 'secret-token',
        ]);

        $source = $this->jpegBytes([45, 45, 45]);
        $normalized = $this->jpegBytes([130, 110, 90], 80, 120);

        Http::fake([
            'http://covers.test/normalize' => Http::response([
                'image' => base64_encode($normalized),
                'extension' => 'jpg',
            ]),
        ]);

        $library = Library::factory()->create();
        $category = Category::factory()->create();

        $imported = Book::factory()->create([
            'library_id' => $library->id,
            'category_id' => $category->id,
            'source' => 'telegram',
        ]);
        Storage::disk('public')->put('books/imported/cover.jpg', $source);
        $imported->images()->create(['path' => 'books/imported/cover.jpg', 'position' => 0]);

        $manual = Book::factory()->create([
            'library_id' => $library->id,
            'category_id' => $category->id,
            'source' => null,
        ]);
        Storage::disk('public')->put('books/manual/cover.jpg', $source);
        $manual->images()->create(['path' => 'books/manual/cover.jpg', 'position' => 0]);

        $this->artisan('covers:normalize', ['--source' => 'telegram'])->assertSuccessful();

        $this->assertSame($normalized, Storage::disk('public')->get($imported->images()->first()->path));
        $this->assertNotNull($imported->fresh()->cover_blur);
        $this->assertSame($source, Storage::disk('public')->get($manual->images()->first()->path));
    }

    /** @param array{int, int, int} $rgb */
    private function jpegBytes(array $rgb, int $width = 64, int $height = 96): string
    {
        $image = imagecreatetruecolor($width, $height);
        $color = imagecolorallocate($image, ...$rgb);
        imagefill($image, 0, 0, $color);
        ob_start();
        imagejpeg($image, null, 85);
        $bytes = ob_get_clean();
        imagedestroy($image);

        return (string) $bytes;
    }
}
