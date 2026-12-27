<?php

namespace Tests\Unit;

use App\Support\Telegram\AuthorNameNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AuthorNameNormalizerTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function names(): array
    {
        return [
            'diacritics and honorific' => ['الشيخ عبد الله بن محمد', 'عبد الله محمد'],
            'alef variants' => ['أحمد إبراهيم آدم', 'احمد ابراهيم ادم'],
            'ta marbuta' => ['فاطمة', 'فاطمه'],
            'alef maqsura' => ['مصطفى', 'مصطفي'],
            'lineage connectors' => ['أبو الفرج ابن الجوزي', 'الفرج الجوزي'],
            'prayer' => ['صالح الفوزان حفظه الله', 'صالح الفوزان'],
            'abdal lah' => ['عبدالله', 'عبدالله'],
        ];
    }

    #[DataProvider('names')]
    public function test_it_normalizes_names(string $input, string $expected): void
    {
        $this->assertSame($expected, AuthorNameNormalizer::normalize($input));
    }

    public function test_compact_makes_abdullah_and_abd_allah_equal(): void
    {
        $this->assertSame(
            AuthorNameNormalizer::compact(AuthorNameNormalizer::normalize('عبد الله')),
            AuthorNameNormalizer::compact(AuthorNameNormalizer::normalize('عبدالله')),
        );
    }
}
