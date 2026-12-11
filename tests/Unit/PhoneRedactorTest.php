<?php

namespace Tests\Unit;

use App\Support\Telegram\PhoneRedactor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneRedactorTest extends TestCase
{
    private const PLACEHOLDER = '[phone]';

    /** @return array<string, array{string}> */
    public static function phones(): array
    {
        return [
            'local' => ['0665966923'],
            'local with spaces' => ['0665 96 69 23'],
            'local with dashes' => ['0665-96-69-23'],
            'international plus' => ['+213 665 96 69 23'],
            'international zeros' => ['00213 665 966 923'],
            'international compact' => ['213665966923'],
            'arabic digits' => ['٠٦٦٥٩٦٦٩٢٣'],
            'persian digits' => ['۰۶۶۵۹۶۶۹۲۳'],
            'whatsapp short link' => ['wa.me/213665966923'],
            'whatsapp api link' => ['https://api.whatsapp.com/send?phone=213665966923'],
        ];
    }

    #[DataProvider('phones')]
    public function test_it_redacts_phone_variants(string $phone): void
    {
        $result = PhoneRedactor::redact('اتصل '.$phone.' الآن', self::PLACEHOLDER);

        $this->assertSame('اتصل '.self::PLACEHOLDER.' الآن', $result);
    }

    public function test_it_redacts_a_number_without_a_leading_zero_in_context(): void
    {
        $this->assertSame(
            'الهاتف: [phone]',
            PhoneRedactor::redact('الهاتف: 665966923', self::PLACEHOLDER),
        );

        $this->assertSame(
            'للطلب [phone]',
            PhoneRedactor::redact('للطلب 665 966 923', self::PLACEHOLDER),
        );
    }

    /** @return array<string, array{string}> */
    public static function nonPhones(): array
    {
        return [
            'price' => ['11500دج'],
            'year' => ['2026'],
            'volumes' => ['4 مجلدات'],
            'volume number' => ['المجلد 3'],
            'isbn' => ['ISBN 978-9953-0-1234-5'],
            'page' => ['صفحة 250'],
        ];
    }

    #[DataProvider('nonPhones')]
    public function test_it_leaves_non_phone_numbers_alone(string $text): void
    {
        $this->assertSame($text, PhoneRedactor::redact($text, self::PLACEHOLDER));
    }
}
