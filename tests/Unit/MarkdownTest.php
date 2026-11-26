<?php

namespace Tests\Unit;

use App\Support\InlineHtml;
use App\Support\Markdown;
use PHPUnit\Framework\TestCase;

class MarkdownTest extends TestCase
{
    public function test_it_converts_inline_markdown_to_sanitized_html(): void
    {
        $this->assertSame(
            '<strong>خصم 15%</strong> على <a href="#">الكتب</a>',
            Markdown::toInlineHtml('**خصم 15%** على [الكتب](#)')
        );
    }

    public function test_it_flattens_blocks_into_one_line(): void
    {
        $this->assertSame(
            'عنوان فقرة أولى فقرة ثانية',
            Markdown::toInlineHtml("# عنوان\n\nفقرة أولى\n\nفقرة ثانية")
        );
    }

    public function test_it_strips_raw_html_and_unsafe_links(): void
    {
        $html = Markdown::toInlineHtml('قبل <script>alert(1)</script> [رابط](javascript:alert(1))');

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }

    public function test_it_returns_an_empty_string_for_empty_markdown(): void
    {
        $this->assertSame('', Markdown::toInlineHtml('   '));
        $this->assertSame('', Markdown::toInlineHtml(null));
    }

    public function test_inline_html_can_be_converted_back_to_markdown(): void
    {
        $this->assertSame(
            '**خصم** على [الكتب](#)',
            InlineHtml::toMarkdown('<strong>خصم</strong> على <a href="#">الكتب</a>')
        );
    }
}
