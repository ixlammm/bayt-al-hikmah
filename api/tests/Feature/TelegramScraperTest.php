<?php

namespace Tests\Feature;

use App\Exceptions\TelegramScraperException;
use App\Services\Telegram\TelegramScraper;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramScraperTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'telegram.scraper_url' => 'http://scraper.test:8090',
            'telegram.scraper_token' => 'secret',
            'telegram.timeout' => 5,
        ]);
    }

    public function test_it_posts_to_the_scraper_and_maps_posts(): void
    {
        Http::fake([
            'http://scraper.test:8090/scrape' => Http::response([
                'channel' => 'ilmsafi',
                'count' => 2,
                'posts' => [
                    [
                        'id' => 48778,
                        'channel' => 'ilmsafi',
                        'url' => 'https://t.me/ilmsafi/48778',
                        'date' => '2026-12-11T20:02:49+00:00',
                        'text' => 'الاقتداء في معرفة الوقف والابتداء',
                        'media' => [['type' => 'photo', 'url' => 'https://cdn.example/cover.jpg']],
                    ],
                    [
                        'id' => 48779,
                        'channel' => 'ilmsafi',
                        'url' => 'https://t.me/ilmsafi/48779',
                        'date' => null,
                        'text' => '   ',
                        'media' => [],
                    ],
                ],
            ]),
        ]);

        $posts = app(TelegramScraper::class)->fetch('@ilmsafi', 30);

        $this->assertCount(1, $posts);
        $this->assertSame(48778, $posts[0]['id']);
        $this->assertSame('الاقتداء في معرفة الوقف والابتداء', $posts[0]['text']);
        $this->assertSame('photo', $posts[0]['media'][0]['type']);

        Http::assertSent(function ($request) {
            return $request->url() === 'http://scraper.test:8090/scrape'
                && $request->hasHeader('Authorization', 'Bearer secret')
                && $request['channel'] === 'ilmsafi'
                && $request['limit'] === 30;
        });
    }

    public function test_it_fetches_a_page_with_before_cursor_and_has_more(): void
    {
        Http::fake([
            'http://scraper.test:8090/scrape' => Http::response([
                'channel' => 'ilmsafi',
                'count' => 1,
                'has_more' => true,
                'next_before' => 48700,
                'posts' => [[
                    'id' => 48710,
                    'channel' => 'ilmsafi',
                    'url' => 'https://t.me/ilmsafi/48710',
                    'date' => null,
                    'text' => 'كتاب',
                    'media' => [],
                ]],
            ]),
        ]);

        $page = app(TelegramScraper::class)->fetchPage('ilmsafi', 15, 48800);

        $this->assertCount(1, $page['posts']);
        $this->assertTrue($page['has_more']);
        $this->assertSame(48700, $page['next_before']);
        Http::assertSent(fn ($request) => $request['limit'] === 15 && $request['before'] === 48800);
    }

    public function test_it_rejects_an_invalid_channel_before_calling_the_scraper(): void
    {
        Http::fake();

        $this->expectException(TelegramScraperException::class);
        $this->expectExceptionMessage('Enter a public Telegram channel');

        app(TelegramScraper::class)->fetch('https://t.me/+invite', 20);
    }

    public function test_it_maps_a_missing_channel(): void
    {
        Http::fake(['*' => Http::response(['code' => 'channel_not_found'], 404)]);

        try {
            app(TelegramScraper::class)->fetch('nope', 20);
            $this->fail('A missing channel should throw.');
        } catch (TelegramScraperException $exception) {
            $this->assertSame(TelegramScraperException::CHANNEL_NOT_FOUND, $exception->errorCode);
        }
    }

    public function test_it_maps_a_scraper_outage(): void
    {
        Http::fake(['*' => Http::response([], 500)]);

        try {
            app(TelegramScraper::class)->fetch('ilmsafi', 20);
            $this->fail('A scraper failure should throw.');
        } catch (TelegramScraperException $exception) {
            $this->assertSame(TelegramScraperException::UNAVAILABLE, $exception->errorCode);
        }
    }

    public function test_it_maps_a_connection_failure(): void
    {
        Http::fake(fn () => throw new ConnectionException('down'));

        try {
            app(TelegramScraper::class)->fetch('ilmsafi', 20);
            $this->fail('A connection failure should throw.');
        } catch (TelegramScraperException $exception) {
            $this->assertSame(TelegramScraperException::UNAVAILABLE, $exception->errorCode);
        }
    }
}
