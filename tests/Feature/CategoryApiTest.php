<?php

namespace Tests\Feature;

use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\Library;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_hides_draft_and_under_review_books(): void
    {
        $category = Category::factory()->create(['slug' => 'tafsir-kamil']);

        Book::factory()->create([
            'category_id' => $category->id,
            'title' => 'كتاب منشور',
            'status' => Book::STATUS_PUBLISHED,
        ]);
        Book::factory()->create([
            'category_id' => $category->id,
            'title' => 'مسودة',
            'status' => Book::STATUS_DRAFT,
        ]);
        Book::factory()->create([
            'category_id' => $category->id,
            'title' => 'قيد المراجعة',
            'status' => Book::STATUS_UNDER_REVIEW,
        ]);

        $this->getJson('/api/categories/tafsir-kamil')
            ->assertOk()
            ->assertJsonCount(1, 'books')
            ->assertJsonPath('books.0.title', 'كتاب منشور');
    }

    public function test_it_returns_the_category_with_its_books_and_library(): void
    {
        $category = Category::factory()->create([
            'name' => 'التفسير الكامل',
            'slug' => 'tafsir-kamil',
            'description' => 'تفاسير كاملة للقرآن الكريم.',
        ]);
        $extra = Category::factory()->create(['slug' => 'mutun-al-hadith']);
        $other = Category::factory()->create(['slug' => 'nahw']);

        $library = Library::factory()->create([
            'name' => 'مكتبة المعارف',
            'slug' => 'al-maarif-library',
            'is_verified' => true,
            'is_partner' => true,
        ]);

        $book = Book::factory()->create([
            'library_id' => $library->id,
            'category_id' => $category->id,
            'title' => 'تفسير القرآن العظيم',
            'volumes_count' => 4,
            'paper_quality' => 'شاموا',
            'verifier' => 'سامي السلامة',
            'price' => 6500,
            'details' => '**طبعة مشكولة**',
        ]);
        $book->authors()->create([
            'author_id' => Author::factory()->create(['display_name' => 'ابن كثير'])->id,
            'name' => 'ابن كثير',
            'position' => 0,
        ]);
        $book->images()->create(['path' => 'https://placehold.co/300x450.png', 'position' => 0]);
        $book->indexNodes()->create(['title' => 'المجلد الأول', 'position' => 0]);
        $book->categories()->attach($extra);

        // Appears because it lists the category additionally.
        $additional = Book::factory()->create([
            'library_id' => $library->id,
            'category_id' => $other->id,
            'title' => 'متن الآجرومية',
        ]);
        $additional->categories()->attach($category);

        // Never appears.
        Book::factory()->create([
            'library_id' => $library->id,
            'category_id' => $other->id,
            'title' => 'كتاب آخر',
        ]);

        $response = $this->getJson('/api/categories/tafsir-kamil')->assertOk();

        $response->assertJsonPath('category.name', 'التفسير الكامل');
        $response->assertJsonPath('category.books_count', 2);
        $response->assertJsonPath('meta.total', 2);

        $books = collect($response->json('books'))->keyBy('title');

        $this->assertSame(2, $books->count());
        $this->assertSame(4, $books['تفسير القرآن العظيم']['volumes_count']);
        $this->assertSame(6500, $books['تفسير القرآن العظيم']['price']);
        $this->assertSame('ابن كثير', $books['تفسير القرآن العظيم']['authors'][0]);
        $this->assertSame('https://placehold.co/300x450.png', $books['تفسير القرآن العظيم']['cover']);
        $this->assertStringContainsString('<strong>طبعة مشكولة</strong>', $books['تفسير القرآن العظيم']['details_html']);
        $this->assertSame('المجلد الأول', $books['تفسير القرآن العظيم']['index'][0]['title']);
        $this->assertSame('مكتبة المعارف', $books['تفسير القرآن العظيم']['library']['name']);
        $this->assertTrue($books['تفسير القرآن العظيم']['library']['is_verified']);
        $this->assertSame(
            ['tafsir-kamil', 'mutun-al-hadith'],
            array_column($books['تفسير القرآن العظيم']['categories'], 'slug')
        );
    }

    public function test_it_returns_404_for_an_unknown_category(): void
    {
        $this->getJson('/api/categories/missing')->assertNotFound();
    }
}
