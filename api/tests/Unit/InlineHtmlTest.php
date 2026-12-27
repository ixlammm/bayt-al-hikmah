<?php

namespace Tests\Unit;

use App\Support\InlineHtml;
use PHPUnit\Framework\TestCase;

class InlineHtmlTest extends TestCase
{
    public function test_it_keeps_allowed_inline_tags(): void
    {
        $html = '<strong>عرض</strong> <em>مميز</em> <a href="/offers">الرابط</a>';

        $this->assertSame($html, InlineHtml::clean($html));
    }

    public function test_it_drops_scripts_and_event_handlers(): void
    {
        $html = InlineHtml::clean('قبل <script>alert(1)</script><strong onclick="steal()">بعد</strong>');

        $this->assertSame('قبل <strong>بعد</strong>', $html);
    }

    public function test_it_removes_unsafe_link_targets(): void
    {
        $this->assertSame('<a>اضغط</a>', InlineHtml::clean('<a href="javascript:alert(1)">اضغط</a>'));
        $this->assertSame('<a href="https://example.com">خارجي</a>', InlineHtml::clean('<a href="https://example.com">خارجي</a>'));
    }

    public function test_it_unwraps_unknown_tags_but_keeps_text(): void
    {
        $this->assertSame('نص <strong>مهم</strong>', InlineHtml::clean('<div>نص <strong>مهم</strong></div>'));
    }

    public function test_it_trims_empty_content(): void
    {
        $this->assertSame('', InlineHtml::clean('   '));
        $this->assertSame('', InlineHtml::clean(null));
    }
}
