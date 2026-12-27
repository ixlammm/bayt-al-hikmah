<?php

namespace Tests\Feature;

use App\Jobs\ProcessTelegramImport;
use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\Library;
use App\Models\PointTransaction;
use App\Models\TelegramImport;
use App\Models\TelegramImportBook;
use App\Services\Covers\CoverNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InteractsWithFirebase;
use Tests\TestCase;

class StoreImportApiTest extends TestCase
{
    use InteractsWithFirebase;
    use RefreshDatabase;

    private Library $library;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->bootFirebase();

        $this->library = Library::factory()->create([
            'firebase_uid' => 'firebase-uid-1',
            'points_balance' => 500,
        ]);
        $this->category = Category::factory()->create(['name' => 'التفسير', 'slug' => 'tafsir']);
    }

    public function test_it_lists_recent_imports_newest_first(): void
    {
        $older = TelegramImport::factory()->create([
            'library_id' => $this->library->id,
            'channel' => 'older',
            'status' => TelegramImport::STATUS_COMPLETED,
        ]);
        $newer = TelegramImport::factory()->create([
            'library_id' => $this->library->id,
            'channel' => 'newer',
            'status' => TelegramImport::STATUS_REVIEW,
        ]);

        $this->getJson('/api/store/imports', $this->firebaseHeaders())
            ->assertOk()
            ->assertJsonPath('imports.0.id', $newer->id)
            ->assertJsonPath('imports.1.id', $older->id);
    }

    public function test_it_starts_an_import_for_the_signed_in_store(): void
    {
        Bus::fake();

        $response = $this->postJson('/api/store/imports', [
            'channel' => 'https://t.me/ilmsafi',
            'limit' => 10,
        ], $this->firebaseHeaders());

        $response
            ->assertStatus(202)
            ->assertJsonPath('import.channel', 'ilmsafi')
            ->assertJsonPath('import.status', 'queued')
            ->assertJsonPath('import.requested_limit', 10)
            ->assertJsonPath('points_balance', 500);

        $this->assertDatabaseHas('telegram_imports', [
            'library_id' => $this->library->id,
            'channel' => 'ilmsafi',
            'status' => 'queued',
        ]);

        Bus::assertDispatched(ProcessTelegramImport::class);
    }

    public function test_it_rejects_private_links_and_bad_channels(): void
    {
        Bus::fake();

        $this->postJson('/api/store/imports', ['channel' => 'https://t.me/+invite'], $this->firebaseHeaders())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'invalid_channel');

        Bus::assertNothingDispatched();
    }

    public function test_it_requires_points_and_one_running_import(): void
    {
        Bus::fake();

        $this->library->forceFill(['points_balance' => 10])->save();

        $this->postJson('/api/store/imports', ['channel' => 'ilmsafi'], $this->firebaseHeaders())
            ->assertStatus(402)
            ->assertJsonPath('code', 'no_points');

        $this->library->forceFill(['points_balance' => 500])->save();

        TelegramImport::factory()->create([
            'library_id' => $this->library->id,
            'channel' => 'other',
            'status' => TelegramImport::STATUS_QUEUED,
        ]);

        $this->postJson('/api/store/imports', ['channel' => 'ilmsafi'], $this->firebaseHeaders())
            ->assertStatus(409)
            ->assertJsonPath('code', 'import_running');
    }

    public function test_another_store_cannot_read_or_cancel_an_import(): void
    {
        $import = TelegramImport::factory()->create(['library_id' => $this->library->id]);

        $other = Library::factory()->create(['firebase_uid' => 'someone-else']);
        $import->update(['library_id' => $other->id]);

        $token = $this->firebaseToken();

        $this->getJson('/api/store/imports/'.$import->id, $this->firebaseHeaders($token))
            ->assertNotFound();

        $this->deleteJson('/api/store/imports/'.$import->id, [], $this->firebaseHeaders($token))
            ->assertNotFound();
    }

    public function test_confirm_creates_private_drafts_with_authors_source_and_cover(): void
    {
        $author = Author::factory()->create(['display_name' => 'ابن الجوزي']);
        $import = TelegramImport::factory()->create([
            'library_id' => $this->library->id,
            'channel' => 'ilmsafi',
            'status' => TelegramImport::STATUS_REVIEW,
            'books_found' => 2,
            'points_spent' => 50,
        ]);

        Storage::disk('public')->put('imports/'.$import->id.'/candidate-1.jpg', 'image');
        $cover = TelegramImportBook::factory()->create([
            'telegram_import_id' => $import->id,
            'library_id' => $this->library->id,
            'message_id' => 101,
            'book_index' => 0,
            'title' => 'الاقتداء في معرفة الوقف والابتداء',
            'publisher' => 'دار اللؤلؤة',
            'price' => 11500,
            'cover_path' => 'imports/'.$import->id.'/candidate-1.jpg',
            'source_match' => ['store' => 'ibnaljawzi', 'product_id' => '42'],
            'author_matches' => [],
        ]);
        $skipped = TelegramImportBook::factory()->create([
            'telegram_import_id' => $import->id,
            'library_id' => $this->library->id,
            'message_id' => 102,
            'book_index' => 0,
            'title' => 'كتاب غير مختار',
        ]);

        $response = $this->postJson('/api/store/imports/'.$import->id.'/confirm', [
            'books' => [[
                'id' => $cover->id,
                'title' => 'الاقتداء في معرفة الوقف والابتداء',
                'category_id' => $this->category->id,
                'authors' => [
                    ['name' => 'ابن الجوزي', 'author_id' => $author->id],
                    ['name' => 'محقق آخر', 'author_id' => null],
                ],
                'volumes_count' => 4,
                'paper_quality' => 'ورق أصفر',
                'verifier' => 'خالد أبو الجود',
                'publisher' => 'دار اللؤلؤة',
                'price' => 11500,
                'details' => 'نسخة محققة',
            ]],
        ], $this->firebaseHeaders());

        $response
            ->assertOk()
            ->assertJsonPath('books.0.title', 'الاقتداء في معرفة الوقف والابتداء')
            ->assertJsonPath('books.0.status', Book::STATUS_DRAFT)
            ->assertJsonPath('books.0.publisher', 'دار اللؤلؤة')
            ->assertJsonPath('books.0.price', 11500)
            ->assertJsonPath('books.0.authors', ['ابن الجوزي', 'محقق آخر'])
            ->assertJsonPath('import.candidates.0.source_match.store', 'ibnaljawzi')
            ->assertJsonPath('import.status', TelegramImport::STATUS_COMPLETED);

        $book = Book::query()->firstOrFail();
        $this->assertSame('telegram', $book->source);
        $this->assertSame(11500, $book->price);
        $this->assertSame('ilmsafi:101:0', $book->source_id);
        $this->assertSame('https://t.me/ilmsafi/1', $book->source_url);
        $this->assertSame($author->id, $book->authors->first()->author_id);
        $this->assertNotNull($book->images->first());
        Storage::disk('public')->assertExists($book->images->first()->path);
        $this->assertSame(TelegramImportBook::STATUS_SKIPPED, $skipped->fresh()->status);
        $this->assertSame(500, $this->library->fresh()->points_balance);

        // Confirming again is idempotent and must not create a duplicate.
        $this->postJson('/api/store/imports/'.$import->id.'/confirm', [
            'books' => [[
                'id' => $cover->id,
                'title' => 'الاقتداء',
                'category_id' => $this->category->id,
                'authors' => [],
                'volumes_count' => 1,
            ]],
        ], $this->firebaseHeaders())->assertOk();

        $this->assertSame(1, Book::query()->count());
    }

    public function test_confirm_normalizes_the_imported_cover_before_attaching_it(): void
    {
        $import = TelegramImport::factory()->create([
            'library_id' => $this->library->id,
            'channel' => 'ilmsafi',
            'status' => TelegramImport::STATUS_REVIEW,
            'books_found' => 1,
            'points_spent' => 25,
        ]);

        $source = $this->jpegBytes([35, 35, 35]);
        $normalized = $this->jpegBytes([140, 120, 100], 80, 120);

        Storage::disk('public')->put('imports/'.$import->id.'/candidate-1.jpg', $source);
        $candidate = TelegramImportBook::factory()->create([
            'telegram_import_id' => $import->id,
            'library_id' => $this->library->id,
            'message_id' => 101,
            'book_index' => 0,
            'title' => 'كتاب',
            'cover_path' => 'imports/'.$import->id.'/candidate-1.jpg',
            'author_matches' => [],
        ]);

        $normalizer = new class($normalized) implements CoverNormalizer
        {
            public function __construct(private readonly string $normalized) {}

            public function normalize(string $image): ?array
            {
                return ['bytes' => $this->normalized, 'extension' => 'jpg'];
            }

            public function normalizeMany(array $images): array
            {
                $results = [];

                foreach (array_keys($images) as $key) {
                    $results[$key] = ['bytes' => $this->normalized, 'extension' => 'jpg'];
                }

                return $results;
            }
        };
        $this->app->instance(CoverNormalizer::class, $normalizer);

        $this->postJson('/api/store/imports/'.$import->id.'/confirm', [
            'books' => [[
                'id' => $candidate->id,
                'title' => 'كتاب',
                'category_id' => $this->category->id,
                'authors' => [],
                'volumes_count' => 1,
            ]],
        ], $this->firebaseHeaders())->assertOk();

        $book = Book::query()->firstOrFail();
        $image = $book->images->first();
        $this->assertNotNull($image);
        $this->assertSame('books/'.$book->id.'/cover.jpg', $image->path);
        $this->assertSame($normalized, Storage::disk('public')->get($image->path));
        $this->assertNull($candidate->fresh()->cover_path);
    }

    public function test_show_returns_candidates_while_the_import_is_still_extracting(): void
    {
        $import = TelegramImport::factory()->create([
            'library_id' => $this->library->id,
            'status' => TelegramImport::STATUS_EXTRACTING,
            'books_found' => 1,
        ]);
        $candidate = TelegramImportBook::factory()->create([
            'telegram_import_id' => $import->id,
            'library_id' => $this->library->id,
            'title' => 'كتاب ظهر أثناء الاستخراج',
        ]);

        $this->getJson('/api/store/imports/'.$import->id, $this->firebaseHeaders())
            ->assertOk()
            ->assertJsonPath('import.status', TelegramImport::STATUS_EXTRACTING)
            ->assertJsonPath('import.candidates.0.id', $candidate->id)
            ->assertJsonPath('import.candidates.0.title', 'كتاب ظهر أثناء الاستخراج');
    }

    public function test_confirm_requires_a_category(): void
    {
        $import = TelegramImport::factory()->create([
            'library_id' => $this->library->id,
            'status' => TelegramImport::STATUS_REVIEW,
        ]);
        $candidate = TelegramImportBook::factory()->create([
            'telegram_import_id' => $import->id,
            'library_id' => $this->library->id,
        ]);

        $this->postJson('/api/store/imports/'.$import->id.'/confirm', [
            'books' => [[
                'id' => $candidate->id,
                'title' => 'كتاب',
                'volumes_count' => 1,
            ]],
        ], $this->firebaseHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['books.0.category_id']);
    }

    public function test_a_queued_import_can_be_cancelled_but_a_read_one_cannot(): void
    {
        $queued = TelegramImport::factory()->create([
            'library_id' => $this->library->id,
            'status' => TelegramImport::STATUS_QUEUED,
        ]);

        $this->deleteJson('/api/store/imports/'.$queued->id, [], $this->firebaseHeaders())
            ->assertNoContent();

        $this->assertSame(TelegramImport::STATUS_CANCELLED, $queued->fresh()->status);

        $read = TelegramImport::factory()->create([
            'library_id' => $this->library->id,
            'status' => TelegramImport::STATUS_REVIEW,
        ]);

        $this->deleteJson('/api/store/imports/'.$read->id, [], $this->firebaseHeaders())
            ->assertStatus(422)
            ->assertJsonPath('code', 'import_already_read');
    }

    public function test_points_endpoint_returns_the_balance_and_ledger(): void
    {
        $this->library->forceFill(['points_balance' => 475])->save();
        PointTransaction::query()->create([
            'library_id' => $this->library->id,
            'points' => -25,
            'reason' => 'telegram_extract',
            'reference_type' => 'telegram_import_book',
            'reference_id' => 1,
            'created_at' => now(),
        ]);

        $this->getJson('/api/store/points', $this->firebaseHeaders())
            ->assertOk()
            ->assertJsonPath('points_balance', 475)
            ->assertJsonPath('telegram_book_cost', 25)
            ->assertJsonPath('transactions.0.points', -25);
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
