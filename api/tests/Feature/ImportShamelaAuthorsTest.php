<?php

namespace Tests\Feature;

use App\Models\Author;
use App\Support\ShamelaAuthors;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImportShamelaAuthorsTest extends TestCase
{
    use RefreshDatabase;

    private const HTML = <<<'HTML'
        <html><body>
            <a href="https://shamela.ws/author/3014" class="book_title">عمرو بن قميئة</a>
            <a href="/author/2283" class="book_title">امرؤ القيس</a>
        </body></html>
        HTML;

    public function test_it_imports_authors_from_the_author_index(): void
    {
        Http::fake(['shamela.ws/*' => Http::response(self::HTML)]);

        $this->artisan('authors:import-shamela')->assertSuccessful();

        $this->assertSame(2, Author::query()->where('source', ShamelaAuthors::SOURCE)->count());
        $this->assertDatabaseHas('authors', [
            'source' => 'shamila.ws',
            'source_id' => '3014',
            'display_name' => 'عمرو بن قميئة',
        ]);
    }

    public function test_the_import_updates_existing_rows(): void
    {
        Author::factory()->create([
            'display_name' => 'قديم',
            'source' => ShamelaAuthors::SOURCE,
            'source_id' => '3014',
        ]);

        Http::fake(['shamela.ws/*' => Http::response(self::HTML)]);

        $this->artisan('authors:import-shamela')->assertSuccessful();

        $this->assertSame(2, Author::query()->where('source', ShamelaAuthors::SOURCE)->count());
        $this->assertDatabaseHas('authors', [
            'source' => ShamelaAuthors::SOURCE,
            'source_id' => '3014',
            'display_name' => 'عمرو بن قميئة',
        ]);
    }
}
