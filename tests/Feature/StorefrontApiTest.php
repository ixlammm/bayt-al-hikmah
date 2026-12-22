<?php

namespace Tests\Feature;

use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\HeroSlide;
use App\Models\Library;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontApiTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private Library $library;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::factory()->create([
            'name' => 'التفسير الكامل',
            'slug' => 'tafsir-kamil',
        ]);
        $this->library = Library::factory()->create([
            'name' => 'مكتبة المعارف',
            'slug' => 'al-maarif-library',
            'description' => 'كتب إسلامية وطبعات محققة',
            'physical_location' => 'الجزائر',
            'has_physical_location' => true,
            'is_verified' => true,
            'show_contact_details' => true,
            'phone' => '0550111222',
            'email' => 'hello@example.test',
        ]);
    }

    private function book(array $overrides = [], array $authors = []): Book
    {
        $book = Book::factory()->create(array_merge([
            'library_id' => $this->library->id,
            'category_id' => $this->category->id,
            'title' => 'تفسير القرآن العظيم',
            'details' => 'طبعة مشكولة مع فهرس آيات',
            'price' => 6500,
            'quantity' => 4,
            'status' => Book::STATUS_PUBLISHED,
        ], $overrides));

        foreach ($authors as $position => $name) {
            $book->authors()->create([
                'author_id' => Author::factory()->create(['display_name' => $name])->id,
                'name' => $name,
                'position' => $position,
            ]);
        }

        return $book;
    }

    public function test_the_home_page_lists_published_books_and_shelves(): void
    {
        $this->book([], ['ابن كثير']);
        $this->book(['title' => 'مسودة مخفية', 'status' => Book::STATUS_DRAFT]);

        $response = $this->getJson('/api/home')->assertOk();

        $response->assertJsonCount(1, 'books')
            ->assertJsonPath('books.0.title', 'تفسير القرآن العظيم')
            ->assertJsonPath('books.0.quantity', 4)
            ->assertJsonPath('books.0.library.name', 'مكتبة المعارف')
            ->assertJsonPath('shelves.0.category.slug', 'tafsir-kamil')
            ->assertJsonCount(1, 'shelves.0.books');
    }

    public function test_short_home_shelves_are_topped_up_with_labelled_books_from_other_shelves(): void
    {
        $own = $this->book(['title' => 'كتاب التوحيد']);
        $otherCategory = Category::factory()->create(['name' => 'الفقه', 'slug' => 'fiqh']);
        foreach (range(1, 6) as $index) {
            $this->book([
                'category_id' => $otherCategory->id,
                'title' => 'كتاب الفقه '.$index,
            ]);
        }

        $shelves = collect($this->getJson('/api/home')->assertOk()->json('shelves'))->keyBy('category.slug');

        $short = $shelves['tafsir-kamil'];
        $this->assertSame([$own->id], collect($short['books'])->pluck('id')->all());
        $this->assertCount(4, $short['suggestions']);
        $this->assertSame(['name' => 'الفقه', 'slug' => 'fiqh'], $short['suggestions'][0]['shelf']);

        $suggestedIds = collect($short['suggestions'])->pluck('id')->all();
        $this->assertNotContains($own->id, $suggestedIds);
        $this->assertCount(4, array_unique($suggestedIds));

        $this->assertCount(6, $shelves['fiqh']['books']);
        $this->assertSame([], $shelves['fiqh']['suggestions']);
    }

    public function test_home_page_omits_empty_category_shelves(): void
    {
        $this->book(['status' => Book::STATUS_DRAFT]);
        Category::factory()->create(['name' => 'تصنيف فارغ', 'slug' => 'empty-shelf', 'position' => 1]);

        $this->getJson('/api/home')
            ->assertOk()
            ->assertJsonCount(0, 'shelves');
    }

    public function test_home_page_returns_visible_hero_slides_with_real_shelf_books(): void
    {
        $first = $this->book(['title' => 'تفسير القرآن العظيم'], ['ابن كثير']);
        $first->images()->create(['path' => 'https://example.com/cover.jpg', 'position' => 0]);
        $second = $this->book(['title' => 'صحيح البخاري']);
        $draft = $this->book(['title' => 'مسودة', 'status' => Book::STATUS_DRAFT]);

        $visible = HeroSlide::factory()->create([
            'theme' => 'festive',
            'eyebrow' => 'لطلاب العلم',
            'title' => 'طلب العلم يبدأ بكتاب',
            'href' => null,
            'position' => 1,
        ]);
        $visible->books()->create([
            'book_id' => $first->id,
            'color' => '#5c4a33',
            'rotation' => -6,
            'position' => 0,
        ]);
        $visible->books()->create([
            'book_id' => $second->id,
            'color' => '#e9ddcb',
            'rotation' => 4,
            'position' => 1,
        ]);
        $visible->books()->create([
            'book_id' => $draft->id,
            'color' => '#e9ddcb',
            'rotation' => 0,
            'position' => 2,
        ]);
        HeroSlide::factory()->create(['title' => 'مخفي', 'is_visible' => false, 'position' => 0]);

        $response = $this->getJson('/api/home')->assertOk();

        $response->assertJsonCount(1, 'hero')
            ->assertJsonPath('hero.0.title', 'طلب العلم يبدأ بكتاب')
            ->assertJsonPath('hero.0.theme', 'festive')
            ->assertJsonPath('hero.0.href', '#')
            ->assertJsonCount(2, 'hero.0.books')
            ->assertJsonPath('hero.0.books.0.id', $first->id)
            ->assertJsonPath('hero.0.books.0.title', 'تفسير القرآن العظيم')
            ->assertJsonPath('hero.0.books.0.image', 'https://example.com/cover.jpg')
            ->assertJsonPath('hero.0.books.0.href', '/books/'.$first->id)
            ->assertJsonPath('hero.0.books.0.library.name', 'مكتبة المعارف')
            ->assertJsonPath('hero.0.books.0.color', '#5c4a33')
            ->assertJsonPath('hero.0.books.0.rotation', -6)
            ->assertJsonPath('hero.0.books.1.id', $second->id)
            ->assertJsonPath('hero.0.books.1.title', 'صحيح البخاري')
            ->assertJsonPath('hero.0.books.1.image', null)
            ->assertJsonPath('hero.0.books.1.color', '#e9ddcb')
            ->assertJsonPath('hero.0.books.1.rotation', 4);
    }

    public function test_book_page_returns_public_book_and_hides_unpublished(): void
    {
        $book = $this->book([], ['ابن كثير']);
        $draft = $this->book(['status' => Book::STATUS_DRAFT]);

        $this->getJson('/api/books/'.$book->id)
            ->assertOk()
            ->assertJsonPath('book.title', 'تفسير القرآن العظيم')
            ->assertJsonPath('book.quantity', 4)
            ->assertJsonPath('book.authors', ['ابن كثير'])
            ->assertJsonPath('book.library.slug', 'al-maarif-library');

        $this->getJson('/api/books/'.$draft->id)->assertNotFound();
    }

    public function test_libraries_directory_and_store_page(): void
    {
        $published = $this->book([], ['ابن كثير']);
        $this->book(['status' => Book::STATUS_DRAFT]);
        $emptyLibrary = Library::factory()->create(['name' => 'مكتبة فارغة']);

        $this->getJson('/api/libraries')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonFragment(['slug' => 'al-maarif-library', 'books_count' => 1])
            ->assertJsonFragment(['slug' => $emptyLibrary->slug, 'books_count' => 0]);

        $this->getJson('/api/libraries/al-maarif-library')
            ->assertOk()
            ->assertJsonPath('library.name', 'مكتبة المعارف')
            ->assertJsonPath('library.phone', '0550111222')
            ->assertJsonPath('library.books_count', 1)
            ->assertJsonCount(1, 'books')
            ->assertJsonPath('books.0.id', $published->id)
            ->assertJsonPath('meta.total', 1);

        $this->library->update(['show_contact_details' => false]);
        $this->getJson('/api/libraries/al-maarif-library')
            ->assertOk()
            ->assertJsonPath('library.phone', null)
            ->assertJsonPath('library.email', null);

        $this->getJson('/api/libraries/missing')->assertNotFound();
    }

    public function test_search_is_smart_across_books_stores_authors_and_descriptions(): void
    {
        $book = $this->book([], ['ابن كثير']);
        $other = Book::factory()->create([
            'library_id' => Library::factory()->create(['name' => 'دار الأثر'])->id,
            'category_id' => Category::factory()->create(['name' => 'النحو'])->id,
            'title' => 'متن الآجرومية',
            'publisher' => 'مطبعة السنة',
            'details' => 'شرح مبسط لأبواب النحو',
            'status' => Book::STATUS_PUBLISHED,
        ]);
        $this->book(['title' => 'مسودة', 'status' => Book::STATUS_DRAFT]);

        // Missing hamza in "القرآن" still matches "القرآن".
        $this->getJson('/api/search?q='.urlencode('تفسير القران'))
            ->assertOk()
            ->assertJsonCount(1, 'books')
            ->assertJsonPath('books.0.id', $book->id)
            ->assertJsonPath('books.0.quantity', 4);

        // Author search.
        $this->getJson('/api/search?q='.urlencode('ابن كثير'))
            ->assertOk()
            ->assertJsonPath('books.0.id', $book->id);

        // Description search.
        $this->getJson('/api/search?q='.urlencode('أبواب النحو'))
            ->assertOk()
            ->assertJsonPath('books.0.id', $other->id);

        // Store name search returns both the matching catalogue entries and store.
        $this->getJson('/api/search?q='.urlencode('المعارف'))
            ->assertOk()
            ->assertJsonPath('libraries.0.slug', 'al-maarif-library')
            ->assertJsonPath('libraries.0.books_count', 1);

        // A small typo still matches.
        $this->getJson('/api/search?q='.urlencode('تفسر'))
            ->assertOk()
            ->assertJsonPath('books.0.id', $book->id);

        // Drafts stay hidden and an empty query returns no results.
        $this->getJson('/api/search?q='.urlencode('مسودة'))
            ->assertOk()
            ->assertJsonCount(0, 'books');

        $this->getJson('/api/search?q=')
            ->assertOk()
            ->assertJsonCount(0, 'books')
            ->assertJsonCount(0, 'libraries');
    }

    public function test_search_suggestions_return_the_top_five_published_books(): void
    {
        $books = collect(range(1, 7))->map(fn (int $index) => $this->book(
            ['title' => 'تفسير القرآن '.$index],
            ['ابن كثير']
        ));
        $this->book(['title' => 'تفسير القرآن مسودة', 'status' => Book::STATUS_DRAFT]);

        $response = $this->getJson('/api/search/suggestions?q='.urlencode('تفسير القران'))
            ->assertOk()
            ->assertJsonPath('query', 'تفسير القران')
            ->assertJsonCount(5, 'suggestions')
            ->assertJsonStructure([
                'query',
                'suggestions' => [[
                    'id', 'title', 'cover', 'cover_blur', 'authors',
                    'library' => ['name', 'slug'],
                ]],
            ])
            ->assertJsonPath('suggestions.0.authors.0', 'ابن كثير')
            ->assertJsonPath('suggestions.0.library.slug', 'al-maarif-library');

        $ids = collect($response->json('suggestions'))->pluck('id');
        $this->assertCount(5, $ids->unique());
        $this->assertTrue($ids->every(fn (int $id) => $books->contains('id', $id)));

        $this->getJson('/api/search/suggestions?q=')
            ->assertOk()
            ->assertJsonCount(0, 'suggestions');
    }
}
