<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\HeroSlide;
use App\Models\HeroSlideBook;
use App\Models\Library;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
            ->assertSee(route('admin.hero-slides.media'), false);
    }

    public function test_data_returns_slides_with_books_colors_rotations_and_catalogue_covers(): void
    {
        $second = HeroSlide::factory()->create(['title' => 'الثانية', 'position' => 2]);
        $first = HeroSlide::factory()->create([
            'title' => 'طلب العلم يبدأ بكتاب',
            'theme' => 'festive',
            'position' => 1,
        ]);
        $first->books()->create([
            'title' => 'كتاب 1',
            'image' => 'https://example.com/1.jpg',
            'color' => '#5c4a33',
            'rotation' => -6,
            'position' => 0,
        ]);

        $library = Library::factory()->create();
        $published = Book::factory()->create([
            'library_id' => $library->id,
            'title' => 'تفسير',
            'status' => Book::STATUS_PUBLISHED,
        ]);
        $published->images()->create(['path' => 'books/tafsir.jpg', 'position' => 0]);
        $draft = Book::factory()->create([
            'library_id' => $library->id,
            'title' => 'مسودة',
            'status' => Book::STATUS_DRAFT,
        ]);
        $draft->images()->create(['path' => 'books/draft.jpg', 'position' => 0]);

        $response = $this->actingAs($this->admin)->getJson('/admin/hero-slides/data')->assertOk();

        $response->assertJsonPath('slides.0.title', 'طلب العلم يبدأ بكتاب')
            ->assertJsonPath('slides.1.title', 'الثانية')
            ->assertJsonPath('slides.0.theme', 'festive')
            ->assertJsonPath('slides.0.books.0.image', 'https://example.com/1.jpg')
            ->assertJsonPath('slides.0.books.0.image_url', 'https://example.com/1.jpg')
            ->assertJsonPath('slides.0.books.0.color', '#5c4a33')
            ->assertJsonPath('slides.0.books.0.rotation', -6)
            ->assertJsonCount(1, 'catalogueCovers')
            ->assertJsonPath('catalogueCovers.0.title', 'تفسير');
    }

    public function test_save_stores_slides_and_shelf_books_in_order(): void
    {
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
                            [
                                'title' => 'كتاب 1',
                                'image' => 'https://example.com/1.jpg',
                                'color' => '#E9DDCB',
                                'rotation' => -6,
                            ],
                            [
                                'title' => 'كتاب 2',
                                'image' => null,
                                'color' => '#d8c7ae',
                                'rotation' => 3,
                            ],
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
            ->assertJsonPath('slides.0.books.0.color', '#E9DDCB')
            ->assertJsonPath('slides.0.books.0.rotation', -6)
            ->assertJsonPath('slides.1.is_visible', false);

        $this->assertSame(2, HeroSlide::count());
        $this->assertSame(2, HeroSlideBook::count());

        $first = HeroSlide::query()->ordered()->firstOrFail();
        $this->assertSame('/books', $first->href);
        $this->assertSame('sage', $first->theme);
        $this->assertSame('كتاب 2', $first->books()->get()[1]->title);
        $this->assertSame('#d8c7ae', $first->books()->get()[1]->color);
        $this->assertSame(3, $first->books()->get()[1]->rotation);
    }

    public function test_saving_replaces_slides_and_cleans_up_removed_uploads(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin)
            ->putJson('/admin/hero-slides/data', [
                'slides' => [
                    [
                        'theme' => 'festive',
                        'title' => 'افتح متجرك',
                        'is_visible' => true,
                        'books' => [
                            ['title' => 'كتاب 1', 'image' => 'hero/old.jpg', 'color' => '#e9ddcb', 'rotation' => 0],
                        ],
                    ],
                ],
            ])
            ->assertOk();

        Storage::disk('public')->put('hero/old.jpg', 'old');
        Storage::disk('public')->put('hero/keep.jpg', 'keep');

        $this->actingAs($this->admin)
            ->putJson('/admin/hero-slides/data', [
                'slides' => [
                    [
                        'theme' => 'sage',
                        'title' => 'عنوان جديد',
                        'is_visible' => '0',
                        'books' => [
                            ['title' => 'كتاب 2', 'image' => 'hero/keep.jpg', 'color' => '#5c4a33', 'rotation' => 12],
                        ],
                    ],
                ],
            ])
            ->assertOk();

        $this->assertSame(1, HeroSlide::count());
        $this->assertSame('عنوان جديد', HeroSlide::first()->title);
        $this->assertFalse(HeroSlide::first()->is_visible);
        Storage::disk('public')->assertMissing('hero/old.jpg');
        Storage::disk('public')->assertExists('hero/keep.jpg');

        $this->actingAs($this->admin)
            ->putJson('/admin/hero-slides/data', ['slides' => []])
            ->assertOk()
            ->assertJsonPath('slides', []);

        $this->assertSame(0, HeroSlide::count());
        Storage::disk('public')->assertMissing('hero/keep.jpg');
    }

    public function test_save_validates_required_fields_and_book_limits(): void
    {
        $this->actingAs($this->admin)
            ->putJson('/admin/hero-slides/data', [
                'slides' => [
                    [
                        'theme' => 'neon',
                        'title' => '   ',
                        'books' => array_fill(0, 7, [
                            'title' => 'x',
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

    public function test_images_can_be_uploaded_and_unused_uploads_removed(): void
    {
        Storage::fake('public');

        $response = $this->actingAs($this->admin)
            ->postJson('/admin/hero-slides/media', [
                'image' => $this->fakePng(),
            ])
            ->assertCreated();

        $path = $response->json('path');

        $this->assertStringStartsWith('hero/', $path);
        $this->assertNotEmpty($response->json('url'));
        Storage::disk('public')->assertExists($path);

        $this->actingAs($this->admin)
            ->deleteJson('/admin/hero-slides/media', ['path' => $path])
            ->assertOk()
            ->assertJsonPath('deleted', true);

        Storage::disk('public')->assertMissing($path);

        Storage::disk('public')->put($path, 'kept');
        HeroSlideBook::factory()->create(['image' => $path]);

        $this->actingAs($this->admin)
            ->deleteJson('/admin/hero-slides/media', ['path' => $path])
            ->assertOk()
            ->assertJsonPath('deleted', false);

        Storage::disk('public')->assertExists($path);
    }

    public function test_upload_validation_and_media_path_safety(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/hero-slides/media', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image');

        $this->actingAs($this->admin)
            ->deleteJson('/admin/hero-slides/media', ['path' => '../other/file.jpg'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('path');
    }

    public function test_hero_section_requires_the_hero_permission(): void
    {
        $member = User::factory()->member(['menu'])->create();

        $this->actingAs($member)->get('/admin/hero-slides')->assertForbidden();
        $this->actingAs($member)->putJson('/admin/hero-slides/data', ['slides' => []])->assertForbidden();
        $this->actingAs($member)->get('/admin')->assertOk()->assertDontSee('Hero cards');

        $editor = User::factory()->member(['hero'])->create();
        $this->actingAs($editor)->get('/admin/hero-slides')->assertOk();
        $this->assertArrayHasKey('hero', \App\Support\AdminPermissions::labels());
    }

    private function fakePng(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'kitabok-hero').'.png';
        $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
        file_put_contents($path, base64_decode($png));

        return new UploadedFile($path, 'cover.png', 'image/png', null, true);
    }
}
