<?php

namespace Tests\Unit;

use App\Support\ShamelaAuthors;
use PHPUnit\Framework\TestCase;

class ShamelaAuthorsTest extends TestCase
{
    public function test_it_reads_the_author_id_and_display_name(): void
    {
        $html = <<<'HTML'
            <html><body>
                <a href="https://shamela.ws/author/3014" class="book_title text-primary">عمرو بن قميئة</a>
                <a href="/author/2283" class="book_title"> امرؤ القيس </a>
                <a href="https://shamela.ws/authors">فهرس المؤلفين</a>
                <a href="https://shamela.ws/author/601" class="book_title">-</a>
                <a href="https://shamela.ws/author/3014" class="book_title">عمرو بن قميئة</a>
            </body></html>
            HTML;

        $this->assertSame([
            ['source_id' => '3014', 'display_name' => 'عمرو بن قميئة'],
            ['source_id' => '2283', 'display_name' => 'امرؤ القيس'],
        ], ShamelaAuthors::parse($html));
    }

    public function test_empty_pages_return_no_authors(): void
    {
        $this->assertSame([], ShamelaAuthors::parse(''));
        $this->assertSame([], ShamelaAuthors::parse('<html><body><p>Nothing here</p></body></html>'));
    }
}
