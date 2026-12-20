<?php

namespace Tests\Feature;

use App\Models\HeroSlide;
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

    public function test_hero_slide_screens_render(): void
    {
        $slide = HeroSlide::factory()->create(['title' => 'طلب العلم يبدأ بكتاب']);
        $slide->books()->create(['title' => 'كتاب 1', 'image' => 'https://example.com/1.jpg', 'position' => 0]);

        $this->actingAs($this->admin)
            ->get('/admin/hero-slides')
            ->assertOk()
            ->assertSee('طلب العلم يبدأ بكتاب');

        $this->actingAs($this->admin)->get('/admin/hero-slides/create')->assertOk();
        $this->actingAs($this->admin)->get('/admin/hero-slides/'.$slide->id.'/edit')->assertOk();
    }

    public function test_a_hero_slide_can_be_created_with_shelf_books(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/hero-slides', [
                'theme' => 'sage',
                'eyebrow' => 'لطلاب العلم',
                'title' => 'طلب العلم يبدأ بكتاب',
                'subtitle' => 'آلاف الكتب',
                'note' => 'توصيل لكل المدن',
                'cta' => 'تصفّح الكتب',
                'href' => '/books',
                'position' => 2,
                'is_visible' => '1',
                'books' => [
                    ['title' => 'كتاب 1', 'image_url' => 'https://example.com/1.jpg'],
                    ['title' => 'كتاب 2', 'image_url' => 'https://example.com/2.jpg'],
                    ['title' => '', 'image_url' => ''],
                ],
            ])
            ->assertRedirect(route('admin.hero-slides.index'));

        $slide = HeroSlide::query()->firstOrFail();

        $this->assertSame('طلب العلم يبدأ بكتاب', $slide->title);
        $this->assertSame('sage', $slide->theme);
        $this->assertSame('/books', $slide->href);
        $this->assertTrue($slide->is_visible);
        $this->assertSame(2, $slide->position);
        $this->assertSame(2, $slide->books()->count());
        $this->assertSame('https://example.com/1.jpg', $slide->books()->first()->image);
    }

    public function test_shelf_book_images_can_be_uploaded_removed_and_picked_from_the_catalogue(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin)
            ->post('/admin/hero-slides', [
                'theme' => 'winter',
                'title' => 'المتون والشروح',
                'is_visible' => '1',
                'position' => 0,
                'books' => [
                    [
                        'title' => 'كتاب 1',
                        'image_upload' => $this->fakePng(),
                    ],
                ],
            ])
            ->assertRedirect(route('admin.hero-slides.index'));

        $slide = HeroSlide::query()->firstOrFail();
        $book = $slide->books()->firstOrFail();

        $this->assertStringStartsWith('hero/', $book->image);
        Storage::disk('public')->assertExists($book->image);

        $oldPath = $book->image;

        $this->actingAs($this->admin)
            ->put('/admin/hero-slides/'.$slide->id, [
                'theme' => 'winter',
                'title' => 'المتون والشروح',
                'is_visible' => '1',
                'position' => 0,
                'books' => [
                    [
                        'id' => $book->id,
                        'title' => 'كتاب 1',
                        'remove_image' => '1',
                    ],
                ],
            ])
            ->assertRedirect(route('admin.hero-slides.index'));

        Storage::disk('public')->assertMissing($oldPath);
        $this->assertSame(0, $slide->books()->whereNotNull('image')->count());
    }

    public function test_updating_replaces_shelf_books_and_deleting_removes_uploaded_files(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin)
            ->post('/admin/hero-slides', [
                'theme' => 'festive',
                'title' => 'افتح متجرك',
                'is_visible' => '1',
                'books' => [
                    ['title' => 'كتاب 1', 'image_upload' => $this->fakePng()],
                ],
            ]);

        $slide = HeroSlide::query()->firstOrFail();
        $path = $slide->books()->firstOrFail()->image;

        $this->actingAs($this->admin)
            ->put('/admin/hero-slides/'.$slide->id, [
                'theme' => 'sage',
                'title' => 'عنوان جديد',
                'is_visible' => '0',
                'books' => [
                    ['title' => 'كتاب 3', 'image_url' => 'https://example.com/3.jpg'],
                ],
            ])
            ->assertRedirect(route('admin.hero-slides.index'));

        $slide->refresh();
        $this->assertSame('عنوان جديد', $slide->title);
        $this->assertFalse($slide->is_visible);
        Storage::disk('public')->assertMissing($path);
        $this->assertSame('https://example.com/3.jpg', $slide->books()->first()->image);

        $this->actingAs($this->admin)
            ->delete('/admin/hero-slides/'.$slide->id)
            ->assertRedirect(route('admin.hero-slides.index'));

        $this->assertDatabaseMissing('hero_slides', ['id' => $slide->id]);
        $this->assertDatabaseCount('hero_slide_books', 0);
    }

    public function test_hero_slides_validate_theme_title_and_book_count(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/hero-slides', [
                'theme' => 'neon',
                'title' => '',
                'books' => array_fill(0, 5, ['title' => 'x', 'image_url' => 'https://example.com/x.jpg']),
            ])
            ->assertSessionHasErrors(['theme', 'title', 'books']);
    }

    public function test_hero_section_requires_the_hero_permission(): void
    {
        $member = User::factory()->member(['menu'])->create();

        $this->actingAs($member)->get('/admin/hero-slides')->assertForbidden();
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
