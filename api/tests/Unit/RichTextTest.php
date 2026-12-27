<?php

namespace Tests\Unit;

use App\Support\RichText;
use PHPUnit\Framework\TestCase;

class RichTextTest extends TestCase
{
    public function test_it_keeps_root_relative_links(): void
    {
        $html = RichText::toHtml('[صفحة](/test)');

        $this->assertStringContainsString('href="/test"', $html);
    }

    public function test_it_strips_raw_html_and_unsafe_links(): void
    {
        $html = RichText::toHtml('<script>alert(1)</script> [x](javascript:alert(1))');

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }
}
