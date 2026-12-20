<?php

namespace Tests\Feature;

use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\Library;
use App\Models\NavItem;
use App\Models\NavLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCatalogueTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
    }

    public function test_the_catalogue_screens_render(): void
    {
        $category = Category::factory()->create(['name' => 'التفسير الكامل']);
        $library = Library::factory()->create();
        $book = Book::factory()->create([
            'title' => 'تفسير القرآن العظيم',
            'category_id' => $category->id,
            'library_id' => $library->id,
        ]);
        $book->authors()->create(['name' => 'ابن كثير', 'position' => 0]);

        $this->actingAs($this->admin)
            ->get('/admin/books')
            ->assertOk()
            ->assertSee('تفسير القرآن العظيم')
            ->assertSee('ابن كثير');

        foreach ([
            '/admin/categories',
            '/admin/categories/create',
            '/admin/categories/'.$category->slug.'/edit',
            '/admin/libraries',
            '/admin/libraries/create',
            '/admin/libraries/'.$library->slug.'/edit',
            '/admin/books',
            '/admin/books/create',
            '/admin/books/'.$book->id.'/edit',
        ] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk();
        }
    }

    public function test_a_category_can_be_created_edited_and_deleted(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/categories', [
                'name' => 'التفسير الكامل',
                'slug' => 'tafsir-kamil',
                'description' => 'تفاسير كاملة.',
                'position' => 3,
            ])
            ->assertRedirect(route('admin.categories.index'));

        $category = Category::firstWhere('slug', 'tafsir-kamil');

        $this->assertSame('التفسير الكامل', $category->name);

        $this->actingAs($this->admin)
            ->put('/admin/categories/'.$category->slug, [
                'name' => 'التفسير الموضوعي',
                'slug' => 'tafsir-mawdui',
                'position' => 1,
            ])
            ->assertRedirect(route('admin.categories.index'));

        $this->assertDatabaseHas('categories', ['slug' => 'tafsir-mawdui', 'name' => 'التفسير الموضوعي']);

        $this->actingAs($this->admin)
            ->delete('/admin/categories/tafsir-mawdui')
            ->assertRedirect(route('admin.categories.index'));

        $this->assertDatabaseMissing('categories', ['slug' => 'tafsir-mawdui']);
    }

    public function test_a_category_in_use_cannot_be_deleted(): void
    {
        $category = Category::factory()->create(['slug' => 'tafsir-kamil']);
        Book::factory()->create(['category_id' => $category->id]);

        $this->actingAs($this->admin)
            ->delete('/admin/categories/tafsir-kamil')
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('categories', ['slug' => 'tafsir-kamil']);
    }

    public function test_a_library_is_saved_with_detected_platforms(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/libraries', [
                'name' => 'مكتبة المعارف',
                'slug' => 'al-maarif-library',
                'has_physical_location' => 1,
                'physical_location' => 'الرياض',
                'email' => 'hello@example.test',
                'show_contact_details' => 1,
                'is_verified' => 1,
                'is_partner' => 1,
                'is_trusted' => 1,
                'links' => [
                    'https://twitter.com/almaarif',
                    'https://maps.google.com/?q=Riyadh',
                    'https://example.test',
                ],
            ])
            ->assertRedirect(route('admin.libraries.index'));

        $library = Library::firstWhere('slug', 'al-maarif-library');

        $this->assertTrue($library->is_verified);
        $this->assertTrue($library->is_trusted);
        $this->assertTrue($library->has_physical_location);
        $this->assertSame('الرياض', $library->physical_location);
        $this->assertSame(
            ['x', 'google_maps', null],
            $library->links->pluck('platform')->all()
        );
    }

    public function test_a_book_saves_its_authors_and_extra_categories(): void
    {
        $library = Library::factory()->create();
        $primary = Category::factory()->create();
        $extra = Category::factory()->create();
        $author = Author::factory()->create(['display_name' => 'ابن كثير']);

        $this->actingAs($this->admin)
            ->post('/admin/books', [
                'title' => 'تفسير القرآن العظيم',
                'library_id' => $library->id,
                'category_id' => $primary->id,
                'extra_categories' => [$extra->id, $primary->id],
                'authors' => ['ابن كثير', 'مؤلف غير معروف'],
                'volumes_count' => 4,
                'paper_quality' => 'شاموا',
                'verifier' => 'سامي السلامة',
                'price' => 7500,
                'details' => 'طبعة مشكولة.',
                'index' => json_encode([
                    ['title' => 'المجلد الأول', 'children' => [['title' => 'الفاتحة']]],
                    ['title' => 'المجلد الثاني', 'children' => []],
                ], JSON_UNESCAPED_UNICODE),
            ])
            ->assertRedirect(route('admin.books.index'));

        $book = Book::firstWhere('title', 'تفسير القرآن العظيم');

        $this->assertSame(4, $book->volumes_count);
        $this->assertSame(7500, $book->price);
        $this->assertSame(['ابن كثير', 'مؤلف غير معروف'], $book->authors->pluck('name')->all());
        $this->assertSame([$extra->id], $book->categories->pluck('id')->all());
        $this->assertSame(1, Author::count());
        $this->assertSame($author->id, $book->authors->first()->author_id);
        $this->assertNull($book->authors->last()->author_id);
        $this->assertSame([
            ['title' => 'المجلد الأول', 'children' => [['title' => 'الفاتحة', 'children' => []]]],
            ['title' => 'المجلد الثاني', 'children' => []],
        ], $book->indexTree());
    }

    public function test_updating_a_book_replaces_its_index_tree(): void
    {
        $library = Library::factory()->create();
        $category = Category::factory()->create();
        $book = Book::factory()->create([
            'library_id' => $library->id,
            'category_id' => $category->id,
        ]);
        $book->indexNodes()->create(['title' => 'القديم', 'position' => 0]);

        $this->actingAs($this->admin)
            ->put('/admin/books/'.$book->id, [
                'title' => $book->title,
                'library_id' => $library->id,
                'category_id' => $category->id,
                'volumes_count' => 1,
                'paper_quality' => 'شاموا',
                'authors' => ['ابن كثير'],
                'index' => json_encode([
                    ['title' => 'الباب الأول', 'children' => [
                        ['title' => 'الفصل الأول', 'children' => []],
                    ]],
                ], JSON_UNESCAPED_UNICODE),
            ])
            ->assertRedirect(route('admin.books.index'));

        $this->assertSame([
            ['title' => 'الباب الأول', 'children' => [
                ['title' => 'الفصل الأول', 'children' => []],
            ]],
        ], $book->fresh()->indexTree());
    }

    public function test_the_menu_save_keeps_the_category_of_items_and_links(): void
    {
        $category = Category::factory()->create(['slug' => 'tafsir-kamil']);

        $this->actingAs($this->admin)
            ->putJson('/admin/menu/data', [
                'items' => [[
                    'label' => 'القرآن وعلومه',
                    'category_id' => $category->id,
                    'is_visible' => true,
                    'groups' => [[
                        'title' => 'التفسير',
                        'links' => [[
                            'label' => 'التفسير الكامل',
                            'href' => null,
                            'category_id' => $category->id,
                        ]],
                    ]],
                ]],
            ])
            ->assertOk();

        $item = NavItem::firstWhere('label', 'القرآن وعلومه');

        $this->assertSame($category->id, $item->category_id);
        $this->assertSame($category->id, NavLink::firstWhere('nav_group_id', $item->groups[0]->id)->category_id);
    }
}
