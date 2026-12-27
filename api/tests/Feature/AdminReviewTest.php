<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Category;
use App\Models\Library;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Category $category;

    private Library $library;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->category = Category::factory()->create(['name' => 'التفسير']);
        $this->library = Library::factory()->create(['name' => 'مكتبة الأفق']);
    }

    public function test_the_queue_only_shows_books_under_review(): void
    {
        Book::factory()->create([
            'library_id' => $this->library->id,
            'category_id' => $this->category->id,
            'title' => 'كتاب قيد المراجعة',
            'status' => Book::STATUS_UNDER_REVIEW,
        ]);
        Book::factory()->create([
            'library_id' => $this->library->id,
            'category_id' => $this->category->id,
            'title' => 'كتاب منشور',
            'status' => Book::STATUS_PUBLISHED,
        ]);

        $this->actingAs($this->admin)
            ->get('/admin/reviews')
            ->assertOk()
            ->assertSee('كتاب قيد المراجعة')
            ->assertDontSee('كتاب منشور');
    }

    public function test_the_queue_can_be_filtered_and_sorted(): void
    {
        $other = Library::factory()->create(['name' => 'مكتبة أخرى']);

        Book::factory()->create([
            'library_id' => $this->library->id,
            'category_id' => $this->category->id,
            'title' => 'الأول',
            'status' => Book::STATUS_UNDER_REVIEW,
        ]);
        Book::factory()->create([
            'library_id' => $other->id,
            'category_id' => $this->category->id,
            'title' => 'الثاني',
            'status' => Book::STATUS_UNDER_REVIEW,
        ]);

        $this->actingAs($this->admin)
            ->get('/admin/reviews?library='.$other->id)
            ->assertOk()
            ->assertSee('الثاني')
            ->assertDontSee('الأول');

        $this->actingAs($this->admin)
            ->get('/admin/reviews?q=الأول')
            ->assertOk()
            ->assertSee('الأول')
            ->assertDontSee('الثاني');
    }

    public function test_focus_mode_shows_one_review_with_full_details(): void
    {
        $first = Book::factory()->create([
            'library_id' => $this->library->id,
            'category_id' => $this->category->id,
            'title' => 'الكتاب الأول',
            'details' => 'وصف تفصيلي للكتاب.',
            'status' => Book::STATUS_UNDER_REVIEW,
        ]);
        $first->authors()->create(['name' => 'ابن كثير', 'position' => 0]);

        Book::factory()->create([
            'library_id' => $this->library->id,
            'category_id' => $this->category->id,
            'title' => 'الكتاب الثاني',
            'status' => Book::STATUS_UNDER_REVIEW,
        ]);

        $this->actingAs($this->admin)
            ->get('/admin/reviews/'.$first->id)
            ->assertOk()
            ->assertSee('الكتاب الأول')
            ->assertSee('وصف تفصيلي للكتاب.')
            ->assertSee('ابن كثير')
            ->assertSee('مكتبة الأفق')
            ->assertSee('Review 1 of 2');
    }

    public function test_a_decision_in_focus_mode_opens_the_next_review(): void
    {
        $first = Book::factory()->create([
            'library_id' => $this->library->id,
            'category_id' => $this->category->id,
            'status' => Book::STATUS_UNDER_REVIEW,
        ]);
        $second = Book::factory()->create([
            'library_id' => $this->library->id,
            'category_id' => $this->category->id,
            'status' => Book::STATUS_UNDER_REVIEW,
        ]);

        $this->actingAs($this->admin)
            ->post('/admin/reviews/'.$first->id.'/accept', ['focus' => 1, 'next' => $second->id, 'sort' => 'oldest'])
            ->assertRedirect(route('admin.reviews.show', ['book' => $second->id, 'sort' => 'oldest']));

        $this->assertSame(Book::STATUS_PUBLISHED, $first->fresh()->status);
    }

    public function test_finishing_the_last_focus_review_returns_to_the_queue(): void
    {
        $book = Book::factory()->create([
            'library_id' => $this->library->id,
            'category_id' => $this->category->id,
            'status' => Book::STATUS_UNDER_REVIEW,
        ]);

        $this->actingAs($this->admin)
            ->post('/admin/reviews/'.$book->id.'/reject', [
                'focus' => 1,
                'next' => '',
                'message' => 'يحتاج مراجعة.',
                'sort' => 'oldest',
            ])
            ->assertRedirect(route('admin.reviews.index', ['sort' => 'oldest']));
    }

    public function test_a_published_book_cannot_be_opened_in_focus_mode(): void
    {
        $book = Book::factory()->create([
            'library_id' => $this->library->id,
            'category_id' => $this->category->id,
            'status' => Book::STATUS_PUBLISHED,
        ]);

        $this->actingAs($this->admin)
            ->get('/admin/reviews/'.$book->id)
            ->assertNotFound();
    }

    public function test_accepting_a_book_publishes_it(): void
    {
        $book = Book::factory()->create([
            'library_id' => $this->library->id,
            'category_id' => $this->category->id,
            'status' => Book::STATUS_UNDER_REVIEW,
        ]);

        $this->actingAs($this->admin)
            ->post('/admin/reviews/'.$book->id.'/accept')
            ->assertRedirect();

        $this->assertSame(Book::STATUS_PUBLISHED, $book->fresh()->status);
        $this->assertNull($book->fresh()->review_message);
        $this->assertNotNull($book->fresh()->reviewed_at);
    }

    public function test_rejecting_a_book_returns_it_as_a_draft_with_a_message(): void
    {
        $book = Book::factory()->create([
            'library_id' => $this->library->id,
            'category_id' => $this->category->id,
            'status' => Book::STATUS_UNDER_REVIEW,
        ]);

        $this->actingAs($this->admin)
            ->post('/admin/reviews/'.$book->id.'/reject', ['message' => 'يرجى تصحيح اسم المؤلف.'])
            ->assertRedirect();

        $this->assertSame(Book::STATUS_DRAFT, $book->fresh()->status);
        $this->assertSame('يرجى تصحيح اسم المؤلف.', $book->fresh()->review_message);
    }

    public function test_a_guest_cannot_review_books(): void
    {
        $book = Book::factory()->create(['status' => Book::STATUS_UNDER_REVIEW]);

        $this->get('/admin/reviews')->assertRedirect(route('admin.login'));
        $this->post('/admin/reviews/'.$book->id.'/accept')->assertRedirect(route('admin.login'));

        $this->assertSame(Book::STATUS_UNDER_REVIEW, $book->fresh()->status);
    }
}
