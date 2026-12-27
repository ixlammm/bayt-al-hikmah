<?php

namespace Tests\Feature;

use App\Models\Author;
use App\Models\Book;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LinkBookAuthorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_links_book_lines_to_sourced_authors_and_deletes_manual_authors(): void
    {
        $manual = Author::factory()->create(['display_name' => 'محمد بن إسماعيل البخاري']);
        $manualText = Author::factory()->create(['display_name' => 'فريق بيت الحكمة']);
        $imported = Author::factory()->create([
            'display_name' => 'البخاري',
            'source' => 'shamila.ws',
            'source_id' => '153',
        ]);

        $book = Book::factory()->create(['title' => 'صحيح البخاري']);
        $linked = $book->authors()->create([
            'author_id' => $manual->id,
            'name' => 'محمد بن إسماعيل البخاري',
            'position' => 0,
        ]);
        $text = $book->authors()->create([
            'author_id' => $manualText->id,
            'name' => 'فريق بيت الحكمة',
            'position' => 1,
        ]);

        $this->artisan('authors:link-books', ['--delete-manual' => true])->assertSuccessful();

        $linked->refresh();
        $this->assertSame($imported->id, $linked->author_id);
        $this->assertSame('البخاري', $linked->name);

        $this->assertNull($text->fresh()->author_id);
        $this->assertSame('فريق بيت الحكمة', $text->fresh()->name);

        $this->assertDatabaseMissing('authors', ['id' => $manual->id]);
        $this->assertDatabaseMissing('authors', ['id' => $manualText->id]);
        $this->assertDatabaseHas('authors', ['id' => $imported->id]);
    }
}
