<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\HeroSlide;
use App\Models\HeroSlideBook;
use App\Models\Library;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminHeroSlideTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
    }

    public function test_hero_page_mounts_the_live_editor(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/hero-slides')
            ->assertOk()
            ->assertSee('hero-manager', false)
            ->assertSee(route('admin.hero-slides.data'), false)
            ->assertSee(route('admin.hero-slides.save'), false)
            ->assertSee(route('admin.hero-slides.books'), false);
    }

    public function test_data_returns_slides_with_real_book_references(): void
    {
        $second = HeroSlide::factory()->create(['title' => 'الثانية', 'position' => 2]);
        $first = HeroSlide::factory()->create([
            'title' => 'طلب العلم يبدأ بكتاب',
            'theme' => 'festive',
            'position' => 1,
        ]);
        $book = $this->book([
            'title' => 'تفسير القرآن العظيم',
            'library' => 'مكتبة المعارف',
        ]);
        $book->images()->create(['path' => 'books/tafsir.jpg', 'position' => 0]);

        $first->books()->create([
            'book_id' => $book->id,
            'color' => '#5c4a33',
            'rotation' => -6,
            'position' => 0,
        ]);

        $response = $this->actingAs($this->admin)->getJson('/admin/hero-slides/data')->assertOk();

        $response->assertJsonPath('slides.0.title', 'طلب العلم يبدأ بكتاب')
            ->assertJsonPath('slides.1.title', 'الثانية')
            ->assertJsonPath('slides.0.theme', 'festive')
            ->assertJsonPath('slides.0.books.0.book_id', $book->id)
            ->assertJsonPath('slides.0.books.0.title', 'تفسير القرآن العظيم')
            ->assertJsonPath('slides.0.books.0.shop', 'مكتبة المعارف')
            ->assertJsonPath('slides.0.books.0.color', '#5c4a33')
            ->assertJsonPath('slides.0.books.0.rotation', -6)
            ->assertJsonStructure(['slides' => [['books' => [['image']]]]]);
    }

    public function test_books_endpoint_returns_published_books_with_cover_and_shop(): void
    {
        $tafsir = $this->book(['title' => 'تفسير القرآن العظيم', 'library' => 'مكتبة المعارف']);
        $tafsir->images()->create(['path' => 'books/tafsir.jpg', 'position' => 0]);
        $this->book(['title' => 'صحيح البخاري', 'library' => 'دار الأثر']);
        $this->book(['title' => 'مسودة مخفية', 'status' => Book::STATUS_DRAFT]);

        $response = $this->actingAs($this->admin)->getJson('/admin/hero-slides/books')->assertOk();

        $response->assertJsonCount(2, 'books');

        $titles = array_column($response->json('books'), 'title');
        $this->assertContains('تفسير القرآن العظيم', $titles);
        $this->assertNotContains('مسودة مخفية', $titles);

        $row = collect($response->json('books'))->firstWhere('title', 'تفسير القرآن العظيم');
        $this->assertSame('مكتبة المعارف', $row['shop']);
        $this->assertNotNull($row['cover']);

        $search = $this->actingAs($this->admin)
            ->getJson('/admin/hero-slides/books?q='.urlencode('الأثر'))
            ->assertOk()
            ->assertJsonCount(1, 'books')
            ->assertJsonPath('books.0.title', 'صحيح البخاري')
            ->assertJsonPath('books.0.shop', 'دار الأثر');

        $this->assertSame('صحيح البخاري', $search->json('books.0.title'));

        $byTitle = $this->actingAs($this->admin)
            ->getJson('/admin/hero-slides/books?q='.urlencode('تفسير'))
            ->assertOk()
            ->assertJsonCount(1, 'books')
            ->assertJsonPath('books.0.title', 'تفسير القرآن العظيم');

        $this->assertSame('تفسير القرآن العظيم', $byTitle->json('books.0.title'));
    }

    public function test_save_stores_slides_and_shelf_book_references(): void
    {
        $first = $this->book(['title' => 'الكتاب الأول']);
        $second = $this->book(['title' => 'الكتاب الثاني']);

        $this->actingAs($this->admin)
            ->putJson('/admin/hero-slides/data', [
                'slides' => [
                    [
                        'theme' => 'sage',
                        'eyebrow' => 'لطلاب العلم',
                        'title' => 'طلب العلم يبدأ بكتاب',
                        'subtitle' => 'آلاف الكتب',
                        'note' => 'توصيل لكل المدن',
                        'cta' => 'تصفّح الكتب',
                        'href' => '/books',
                        'is_visible' => true,
                        'books' => [
                            ['book_id' => $first->id, 'color' => '#E9DDCB', 'rotation' => -6],
                            ['book_id' => $second->id, 'color' => '#d8c7ae', 'rotation' => 3],
                        ],
                    ],
                    [
                        'theme' => 'winter',
                        'title' => 'المتون والشروح',
                        'is_visible' => false,
                        'books' => [],
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('slides.0.title', 'طلب العلم يبدأ بكتاب')
            ->assertJsonPath('slides.0.books.0.book_id', $first->id)
            ->assertJsonPath('slides.0.books.0.title', 'الكتاب الأول')
            ->assertJsonPath('slides.0.books.0.color', '#E9DDCB')
            ->assertJsonPath('slides.0.books.0.rotation', -6)
            ->assertJsonPath('slides.1.is_visible', false);

        $this->assertSame(2, HeroSlide::count());
        $this->assertSame(2, HeroSlideBook::count());

        $slide = HeroSlide::query()->ordered()->firstOrFail();
        $this->assertSame('/books', $slide->href);
        $this->assertSame($first->id, $slide->books()->get()[0]->book_id);
        $this->assertSame($second->id, $slide->books()->get()[1]->book_id);
        $this->assertSame(3, $slide->books()->get()[1]->rotation);
    }

    public function test_save_replaces_previous_slides_and_supports_an_empty_carousel(): void
    {
        $book = $this->book();
        $slide = HeroSlide::factory()->create();
        $slide->books()->create(['book_id' => $book->id, 'position' => 0]);

        $this->actingAs($this->admin)
            ->putJson('/admin/hero-slides/data', [
                'slides' => [[
                    'theme' => 'festive',
                    'title' => 'عنوان جديد',
                    'is_visible' => '0',
                    'books' => [['book_id' => $book->id, 'color' => '#5c4a33', 'rotation' => 12]],
                ]],
            ])
            ->assertOk();

        $this->assertSame(1, HeroSlide::count());
        $this->assertSame('عنوان جديد', HeroSlide::first()->title);
        $this->assertFalse(HeroSlide::first()->is_visible);
        $this->assertSame(12, HeroSlideBook::first()->rotation);

        $this->actingAs($this->admin)
            ->putJson('/admin/hero-slides/data', ['slides' => []])
            ->assertOk()
            ->assertJsonPath('slides', []);

        $this->assertSame(0, HeroSlide::count());
        $this->assertSame(0, HeroSlideBook::count());
    }

    public function test_save_validates_required_fields_book_references_and_limits(): void
    {
        $this->actingAs($this->admin)
            ->putJson('/admin/hero-slides/data', [
                'slides' => [
                    [
                        'theme' => 'neon',
                        'title' => '   ',
                        'books' => array_fill(0, 7, [
                            'book_id' => 999999,
                            'color' => 'red',
                            'rotation' => 90,
                        ]),
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'slides.0.theme',
                'slides.0.books',
                'slides.0.books.0.book_id',
                'slides.0.books.0.color',
                'slides.0.books.0.rotation',
            ]);

        $response = $this->actingAs($this->admin)
            ->putJson('/admin/hero-slides/data', [
                'slides' => [['theme' => 'sage', 'title' => '   ']],
            ])
            ->assertUnprocessable();

        $this->assertSame(
            __('admin.hero.title_required'),
            $response->json('errors')['slides.0.title'][0]
        );

        $this->assertSame(0, HeroSlide::count());
    }

    public function test_deleting_a_book_removes_it_from_the_hero_shelf(): void
    {
        $book = $this->book();
        $slide = HeroSlide::factory()->create();
        $slide->books()->create(['book_id' => $book->id, 'position' => 0]);

        $book->delete();

        $this->assertSame(0, HeroSlideBook::count());
    }

    public function test_hero_section_requires_the_hero_permission(): void
    {
        $member = User::factory()->member(['menu'])->create();

        $this->actingAs($member)->get('/admin/hero-slides')->assertForbidden();
        $this->actingAs($member)->getJson('/admin/hero-slides/books')->assertForbidden();
        $this->actingAs($member)->putJson('/admin/hero-slides/data', ['slides' => []])->assertForbidden();
        $this->actingAs($member)->get('/admin')->assertOk()->assertDontSee('Hero cards');

        $editor = User::factory()->member(['hero'])->create();
        $this->actingAs($editor)->get('/admin/hero-slides')->assertOk();
        $this->assertArrayHasKey('hero', \App\Support\AdminPermissions::labels());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function book(array $overrides = []): Book
    {
        $libraryName = $overrides['library'] ?? 'مكتبة المعارف';
        unset($overrides['library']);

        $library = Library::factory()->create(['name' => $libraryName]);

        return Book::factory()->create(array_merge([
            'library_id' => $library->id,
            'title' => 'كتاب',
            'status' => Book::STATUS_PUBLISHED,
        ], $overrides));
    }
}
