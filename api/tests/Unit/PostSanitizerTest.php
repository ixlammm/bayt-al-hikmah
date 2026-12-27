<?php

namespace Tests\Unit;

use App\Support\Telegram\ContactFooterStripper;
use App\Support\Telegram\PhoneRedactor;
use App\Support\Telegram\PostSanitizer;
use PHPUnit\Framework\TestCase;

class PostSanitizerTest extends TestCase
{
    private const POST = <<<'POST'
الاقتداء في معرفة الوقف والابتداء تأليف أبي محمد عبدالله بن عمر النكزاوي ، تحقيق خالد أبو الجود (4 مجلدات ورق أصفر) دار اللؤلؤة 11500دج

(مكتبة العلم الصافي) الصنوبر البحري، قرب مسجد القدس بالمحمدية، الجزائر العاصمة

للطلب أو الاستفسار عبر واتساب أو تلغرام 0665966923

لمتابعة جديدنا يرجى الاشتراك عبر قناتنا في تلغرام
POST;

    public function test_it_keeps_the_book_and_drops_the_footer(): void
    {
        $clean = (new PostSanitizer(new ContactFooterStripper))->clean(self::POST, '[phone]');

        $this->assertStringContainsString('الاقتداء في معرفة الوقف والابتداء', $clean);
        $this->assertStringContainsString('دار اللؤلؤة', $clean);
        $this->assertStringContainsString('11500دج', $clean);
        $this->assertStringNotContainsString('0665966923', $clean);
        $this->assertStringNotContainsString('مكتبة العلم الصافي', $clean);
        $this->assertStringNotContainsString('الصنوبر البحري', $clean);
        $this->assertStringNotContainsString('للطلب', $clean);
        $this->assertStringNotContainsString('قناتنا', $clean);
    }

    public function test_it_keeps_a_book_line_with_an_appended_footer(): void
    {
        $text = 'الرحيق المختوم تأليف صفي الرحمن المباركفوري (مجلد واحد) دار السلام 1300دج (مكتبة العلم الصافي) للطلب 0665966923';

        $clean = (new PostSanitizer(new ContactFooterStripper))->clean($text, '[phone]');

        $this->assertSame('الرحيق المختوم تأليف صفي الرحمن المباركفوري (مجلد واحد) دار السلام 1300دج', $clean);
    }

    public function test_it_redacts_phones_but_leaves_prices(): void
    {
        $clean = PhoneRedactor::redact('السعر 11500دج والهاتف 0665966923', '[phone]');

        $this->assertSame('السعر 11500دج والهاتف [phone]', $clean);
    }
}
