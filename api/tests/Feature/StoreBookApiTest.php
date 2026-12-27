<?php

namespace Tests\Feature;

use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\Library;
use App\Models\NavItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StoreBookApiTest extends TestCase
{
    use RefreshDatabase;

    private string $privateKey = '';

    private string $certificate = '';

    private Library $library;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Storage::fake('public');

        $this->bootFirebase();

        $this->library = Library::factory()->create(['firebase_uid' => 'firebase-uid-1']);
        $this->category = Category::factory()->create(['name' => 'التفسير', 'slug' => 'tafsir']);
    }

    public function test_it_lists_only_the_owners_books(): void
    {
        $own = Book::factory()->create([
            'library_id' => $this->library->id,
            'category_id' => $this->category->id,
            'title' => 'تفسير القرآن',
        ]);

        Book::factory()->create(['title' => 'كتاب متجر آخر']);

        $this->getJson('/api/store/books', $this->firebaseHeaders($this->token()))
            ->assertOk()
            ->assertJsonCount(1, 'books')
            ->assertJsonPath('books.0.id', $own->id)
            ->assertJsonPath('books.0.title', 'تفسير القرآن');
    }

    public function test_it_creates_a_book_with_authors_and_a_cover(): void
    {
        $response = $this->post('/api/store/books', [
            'title' => 'مختصر التفسير',
            'category_id' => $this->category->id,
            'authors' => ['ابن كثير', 'السعدي'],
            'volumes_count' => 2,
            'paper_quality' => 'شاموا فاخر',
            'verifier' => 'سامي السلامة',
            'price' => 4500,
            'details' => '**طبعة مشكولة**',
            'images' => [$this->fakeCover()],
        ], $this->firebaseHeaders($this->token()));

        $response
            ->assertCreated()
            ->assertJsonPath('book.title', 'مختصر التفسير')
            ->assertJsonPath('book.authors', ['ابن كثير', 'السعدي'])
            ->assertJsonPath('book.volumes_count', 2)
            ->assertJsonPath('book.price', 4500)
            ->assertJsonPath('book.status', Book::STATUS_UNDER_REVIEW);

        $book = Book::query()->firstOrFail();

        $this->assertSame($this->library->id, $book->library_id);
        $this->assertSame($this->category->id, $book->category_id);
        $this->assertSame(4500, $book->price);
        $this->assertCount(1, $book->images);
        Storage::disk('public')->assertExists($book->images->first()->path);
    }

    public function test_book_quantity_defaults_to_one_and_can_be_updated(): void
    {
        $created = $this->postJson('/api/store/books', [
            'title' => 'كتاب بكمية افتراضية',
            'category_id' => $this->category->id,
            'volumes_count' => 1,
        ], $this->firebaseHeaders($this->token()));

        $created->assertCreated()->assertJsonPath('book.quantity', 1);
        $bookId = $created->json('book.id');

        $this->putJson('/api/store/books/'.$bookId, [
            'title' => 'كتاب بكمية محدثة',
            'category_id' => $this->category->id,
            'volumes_count' => 1,
            'quantity' => 12,
        ], $this->firebaseHeaders($this->token()))
            ->assertOk()
            ->assertJsonPath('book.quantity', 12);

        $this->assertSame(12, Book::query()->findOrFail($bookId)->quantity);
    }

    public function test_saving_a_draft_keeps_it_private(): void
    {
        $response = $this->postJson('/api/store/books', [
            'title' => 'مسودة جديدة',
            'category_id' => $this->category->id,
            'volumes_count' => 1,
            'status' => 'draft',
        ], $this->firebaseHeaders($this->token()));

        $response->assertCreated()->assertJsonPath('book.status', Book::STATUS_DRAFT);

        $book = Book::query()->findOrFail($response->json('book.id'));

        $this->putJson('/api/store/books/'.$book->id, [
            'title' => 'مسودة معدلة',
            'category_id' => $this->category->id,
            'volumes_count' => 1,
            'status' => 'draft',
        ], $this->firebaseHeaders($this->token()))
            ->assertOk()
            ->assertJsonPath('book.status', Book::STATUS_DRAFT);
    }

    public function test_an_untrusted_store_can_toggle_draft_and_publishing_goes_to_review(): void
    {
        $book = Book::factory()->create([
            'library_id' => $this->library->id,
            'category_id' => $this->category->id,
            'status' => Book::STATUS_UNDER_REVIEW,
        ]);

        $this->postJson('/api/store/books/'.$book->id.'/status', ['status' => 'draft'], $this->firebaseHeaders($this->token()))
            ->assertOk()
            ->assertJsonPath('book.status', Book::STATUS_DRAFT);

        $this->postJson('/api/store/books/'.$book->id.'/status', ['status' => 'published'], $this->firebaseHeaders($this->token()))
            ->assertOk()
            ->assertJsonPath('book.status', Book::STATUS_UNDER_REVIEW);
    }

    public function test_a_trusted_store_bypasses_review(): void
    {
        $this->library->update(['is_trusted' => true]);

        $response = $this->postJson('/api/store/books', [
            'title' => 'كتاب متجر موثوق',
            'category_id' => $this->category->id,
            'volumes_count' => 1,
            'status' => 'published',
        ], $this->firebaseHeaders($this->token()));

        $response->assertCreated()->assertJsonPath('book.status', Book::STATUS_PUBLISHED);

        $bookId = $response->json('book.id');

        $this->putJson('/api/store/books/'.$bookId, [
            'title' => 'كتاب متجر موثوق',
            'category_id' => $this->category->id,
            'volumes_count' => 1,
            'status' => 'draft',
        ], $this->firebaseHeaders($this->token()))
            ->assertOk()
            ->assertJsonPath('book.status', Book::STATUS_DRAFT);
    }

    public function test_it_updates_its_own_book(): void
    {
        $book = Book::factory()->create([
            'library_id' => $this->library->id,
            'category_id' => $this->category->id,
            'title' => 'قديم',
        ]);

        $this->putJson('/api/store/books/'.$book->id, [
            'title' => 'جديد',
            'category_id' => $this->category->id,
            'authors' => ['مؤلف جديد'],
            'volumes_count' => 3,
            'paper_quality' => 'ورق أبيض',
            'verifier' => null,
            'details' => 'وصف محدث.',
        ], $this->firebaseHeaders($this->token()))
            ->assertOk()
            ->assertJsonPath('book.title', 'جديد')
            ->assertJsonPath('book.authors', ['مؤلف جديد'])
            ->assertJsonPath('book.volumes_count', 3)
            ->assertJsonPath('book.status', Book::STATUS_UNDER_REVIEW);

        $this->assertDatabaseHas('books', ['id' => $book->id, 'title' => 'جديد']);
        $this->assertDatabaseHas('book_authors', ['book_id' => $book->id, 'name' => 'مؤلف جديد']);
    }

    public function test_it_deletes_its_own_book_and_its_cover(): void
    {
        $book = Book::factory()->create([
            'library_id' => $this->library->id,
            'category_id' => $this->category->id,
        ]);
        $image = $book->images()->create(['path' => 'books/cover.jpg', 'position' => 0]);
        Storage::disk('public')->put($image->path, 'image');

        $this->deleteJson('/api/store/books/'.$book->id, [], $this->firebaseHeaders($this->token()))
            ->assertNoContent();

        $this->assertModelMissing($book);
        Storage::disk('public')->assertMissing($image->path);
    }

    public function test_it_cannot_touch_another_stores_book(): void
    {
        $other = Book::factory()->create();

        $this->getJson('/api/store/books/'.$other->id, $this->firebaseHeaders($this->token()))
            ->assertNotFound();

        $this->deleteJson('/api/store/books/'.$other->id, [], $this->firebaseHeaders($this->token()))
            ->assertNotFound();

        $this->assertModelExists($other);
    }

    public function test_an_account_without_a_store_cannot_manage_books(): void
    {
        Library::query()->update(['firebase_uid' => 'someone-else']);

        $this->getJson('/api/store/books', $this->firebaseHeaders($this->token()))
            ->assertForbidden();
    }

    public function test_meta_groups_categories_by_menu_section(): void
    {
        $item = NavItem::factory()->create(['label' => 'القرآن وعلومه']);
        $group = $item->groups()->create(['title' => 'التفسير', 'position' => 0]);
        $group->links()->create([
            'label' => 'التفسير الكامل',
            'category_id' => $this->category->id,
            'position' => 0,
        ]);
        NavItem::factory()->create(['label' => 'للبائعين']);

        $this->getJson('/api/store/books/meta', $this->firebaseHeaders($this->token()))
            ->assertOk()
            ->assertJsonCount(1, 'category_sections')
            ->assertJsonPath('category_sections.0.label', 'القرآن وعلومه')
            ->assertJsonPath('category_sections.0.groups.0.title', 'التفسير')
            ->assertJsonPath('category_sections.0.groups.0.categories.0.id', $this->category->id);
    }

    public function test_it_searches_authors_for_the_picker(): void
    {
        Author::factory()->create(['display_name' => 'ابن كثير']);
        Author::factory()->create(['display_name' => 'ابن حجر']);
        Author::factory()->create(['display_name' => 'السعدي']);

        $this->getJson('/api/store/authors?q=ابن', $this->firebaseHeaders($this->token()))
            ->assertOk()
            ->assertJsonCount(2, 'authors')
            ->assertJsonPath('authors.0.name', 'ابن حجر');

        $this->getJson('/api/store/authors?q=كث', $this->firebaseHeaders($this->token()))
            ->assertOk()
            ->assertJsonCount(1, 'authors')
            ->assertJsonPath('authors.0.name', 'ابن كثير');

        $this->getJson('/api/store/authors?q=ا', $this->firebaseHeaders($this->token()))
            ->assertOk()
            ->assertJsonCount(0, 'authors');
    }

    public function test_it_validates_the_book_fields(): void
    {
        $this->postJson('/api/store/books', [], $this->firebaseHeaders($this->token()))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'category_id', 'volumes_count']);
    }

    private function bootFirebase(): void
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($key, 'Could not create a test private key.');

        openssl_pkey_export($key, $this->privateKey);

        $csr = openssl_csr_new(['commonName' => 'bayt-al-hikmah.test'], $key, ['digest_alg' => 'sha256']);
        $certificate = openssl_csr_sign($csr, null, $key, 1, ['digest_alg' => 'sha256']);
        openssl_x509_export($certificate, $this->certificate);

        Http::fake([
            'https://www.googleapis.com/robot/v1/metadata/x509/*' => Http::response([
                'test-key' => $this->certificate,
            ]),
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function token(array $overrides = []): string
    {
        $now = time();

        $claims = array_merge([
            'iss' => 'https://securetoken.google.com/ta3alam-dz',
            'aud' => 'ta3alam-dz',
            'sub' => 'firebase-uid-1',
            'email' => 'seller@example.com',
            'iat' => $now - 60,
            'exp' => $now + 3600,
        ], $overrides);

        $header = $this->base64Url(json_encode(['alg' => 'RS256', 'kid' => 'test-key', 'typ' => 'JWT']));
        $payload = $this->base64Url(json_encode($claims));

        $signature = '';
        openssl_sign($header.'.'.$payload, $signature, $this->privateKey, OPENSSL_ALGO_SHA256);

        return $header.'.'.$payload.'.'.$this->base64Url($signature);
    }

    /** @return array<string, string> */
    private function firebaseHeaders(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function fakeCover(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'bayt-al-hikmah-cover').'.png';
        $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
        file_put_contents($path, base64_decode($png));

        return new UploadedFile($path, 'cover.png', 'image/png', null, true);
    }
}
