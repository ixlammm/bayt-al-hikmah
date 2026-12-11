<?php

namespace Tests\Unit;

use App\Support\Telegram\ChannelName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ChannelNameTest extends TestCase
{
    /** @return array<string, array{string, ?string}> */
    public static function channels(): array
    {
        return [
            'plain' => ['ilmsafi', 'ilmsafi'],
            'at sign' => ['@ilmsafi', 'ilmsafi'],
            'short link' => ['t.me/ilmsafi', 'ilmsafi'],
            'full link' => ['https://t.me/ilmsafi', 'ilmsafi'],
            'preview link' => ['https://t.me/s/ilmsafi/', 'ilmsafi'],
            'post link' => ['https://t.me/ilmsafi/48778', 'ilmsafi'],
            'telegram.me' => ['http://telegram.me/ilmsafi', 'ilmsafi'],
            'query string' => ['https://t.me/ilmsafi?single', 'ilmsafi'],
            'blank' => ['   ', null],
            'private invite' => ['https://t.me/+abcdefgh', null],
            'joinchat' => ['t.me/joinchat/abcdefgh', null],
            'private channel' => ['https://t.me/c/123456/78', null],
            'spaces' => ['my channel', null],
            'too long' => ['https://t.me/'.str_repeat('a', 33), null],
        ];
    }

    #[DataProvider('channels')]
    public function test_it_normalizes_channel_inputs(string $input, ?string $expected): void
    {
        $this->assertSame($expected, ChannelName::normalize($input));
    }
}
