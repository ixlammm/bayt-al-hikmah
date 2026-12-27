<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Category;
use App\Models\Library;
use App\Support\BookPresenter;
use App\Support\PublicBookPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CoverBlurTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_the_cover_generates_a_tiny_data_url_and_presenters_return_it(): void
    {
        Storage::fake('public');
        $path = $this->storeCover('books/cover.jpg', [180, 40, 40]);
        $book = $this->book();
        $image = $book->images()->create(['path' => $path, 'position' => 0]);

        $book->refresh();
        $this->assertNotNull($book->cover_blur);
        $this->assertMatchesRegularExpression('#^data:image/(webp|jpeg);base64,#', $book->cover_blur);
        $bytes = base64_decode(substr($book->cover_blur, strpos($book->cover_blur, ',') + 1));
        $size = getimagesizefromstring($bytes);
        $this->assertNotFalse($size);
        $this->assertSame(48, $size[0]);
        $this->assertGreaterThan(0, $size[1]);

        $public = app(PublicBookPresenter::class)->payload($book->fresh(['images', 'library', 'authors', 'category', 'categories']));
        $seller = app(BookPresenter::class)->payload($book->fresh(['images', 'category', 'authors']));
        $this->assertSame($book->cover_blur, $public['cover_blur']);
        $this->assertSame($book->cover_blur, $seller['cover_blur']);

        $this->getJson('/api/books/'.$book->id)
            ->assertOk()
            ->assertJsonPath('book.cover_blur', $book->cover_blur);

        $newPath = $this->storeCover('books/cover-2.jpg', [30, 90, 180]);
        $second = $book->images()->create(['path' => $newPath, 'position' => 1]);
        $firstBlur = $book->fresh()->cover_blur;
        $image->delete();
        $this->assertNotSame($firstBlur, $book->fresh()->cover_blur);

        $second->delete();
        $this->assertNull($book->fresh()->cover_blur);
    }

    public function test_it_generates_the_blur_lazily_for_a_book_whose_cover_existed_before_the_column(): void
    {
        Storage::fake('public');
        $path = $this->storeCover('books/legacy.jpg', [40, 120, 60]);
        $book = $this->book();
        $image = $book->images()->create(['path' => $path, 'position' => 0]);
        Book::query()->whereKey($book->id)->update(['cover_blur' => null]);
        $book->refresh();
        $this->assertNull($book->cover_blur);

        $blur = $book->coverBlur();

        $this->assertNotNull($blur);
        $this->assertMatchesRegularExpression('#^data:image/(webp|jpeg);base64,#', $blur);
        $this->assertSame($blur, $book->fresh()->cover_blur);
    }

    /** @param array{int, int, int} $rgb */
    private function storeCover(string $path, array $rgb): string
    {
        $image = imagecreatetruecolor(64, 96);
        $color = imagecolorallocate($image, ...$rgb);
        imagefill($image, 0, 0, $color);
        ob_start();
        imagejpeg($image, null, 80);
        $bytes = ob_get_clean();
        imagedestroy($image);
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    private function book(): Book
    {
        $library = Library::factory()->create();
        $category = Category::factory()->create();

        return Book::factory()->create([
            'library_id' => $library->id,
            'category_id' => $category->id,
            'status' => Book::STATUS_PUBLISHED,
        ]);
    }
}
