<?php

namespace Tests\Feature;

use App\Exceptions\AiException;
use App\Services\Ai\AiClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.gemini.key' => 'test-key',
            'ai.gemini.base_url' => 'https://gemini.test/v1beta',
            'ai.gemini.chat_model' => 'gemini-test',
            'ai.timeout' => 5,
            'ai.requests_per_minute' => 0,
        ]);
    }

    public function test_it_sends_a_schema_request_and_reads_the_json(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => '{"books":[{"title":"كتاب"}]}']]],
                ]],
            ]),
        ]);

        $result = app(AiClient::class)->generateJson(
            'You extract books.',
            'The post text.',
            ['type' => 'OBJECT', 'properties' => ['books' => ['type' => 'ARRAY']]],
        );

        $this->assertSame('كتاب', $result['books'][0]['title']);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/models/gemini-test:generateContent')
                && $request->hasHeader('x-goog-api-key', 'test-key')
                && $request['generationConfig']['responseMimeType'] === 'application/json'
                && $request['generationConfig']['responseSchema']['type'] === 'OBJECT'
                && $request['contents'][0]['parts'][0]['text'] === 'The post text.';
        });
    }

    public function test_it_sends_many_requests_concurrently_and_keeps_their_order(): void
    {
        Http::fake([
            '*' => function ($request) {
                $prompt = $request['contents'][0]['parts'][0]['text'];

                return Http::response([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => json_encode(['echo' => $prompt])]]],
                    ]],
                ]);
            },
        ]);

        $streamed = [];
        $results = app(AiClient::class)->generateJsonMany([
            ['system' => 's', 'prompt' => 'first', 'schema' => ['type' => 'OBJECT']],
            ['system' => 's', 'prompt' => 'second', 'schema' => ['type' => 'OBJECT']],
            ['system' => 's', 'prompt' => 'third', 'schema' => ['type' => 'OBJECT']],
        ], function (int $index, array|\Throwable $result) use (&$streamed): void {
            $streamed[$index] = is_array($result) ? ($result['echo'] ?? null) : null;
        });

        $this->assertSame('first', $results[0]['echo']);
        $this->assertSame('second', $results[1]['echo']);
        $this->assertSame('third', $results[2]['echo']);
        $this->assertSame([0 => 'first', 1 => 'second', 2 => 'third'], $streamed);
        Http::assertSentCount(3);
    }

    public function test_it_reports_an_invalid_key(): void
    {
        Http::fake(['*' => Http::response([], 401)]);

        try {
            app(AiClient::class)->generateJson('s', 'p', ['type' => 'OBJECT']);
            $this->fail('A rejected key should throw.');
        } catch (AiException $exception) {
            $this->assertSame(AiException::INVALID_KEY, $exception->errorCode);
        }
    }

    public function test_it_reports_a_safety_block(): void
    {
        Http::fake(['*' => Http::response([
            'candidates' => [['finishReason' => 'SAFETY']],
        ])]);

        try {
            app(AiClient::class)->generateJson('s', 'p', ['type' => 'OBJECT']);
            $this->fail('A blocked response should throw.');
        } catch (AiException $exception) {
            $this->assertSame(AiException::BLOCKED, $exception->errorCode);
        }
    }
}
