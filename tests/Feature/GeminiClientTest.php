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
            'ai.gemini.embedding_model' => 'embed-test',
            'ai.embedding_dimensions' => 3,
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

    public function test_it_embeds_with_the_configured_dimensions(): void
    {
        Http::fake([
            '*' => Http::response([
                'embeddings' => [
                    ['values' => [0.1, 0.2, 0.3]],
                ],
            ]),
        ]);

        $vectors = app(AiClient::class)->embed(['ابن الجوزي']);

        $this->assertSame([[0.1, 0.2, 0.3]], $vectors);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/models/embed-test:batchEmbedContents')
                && $request['requests'][0]['outputDimensionality'] === 3
                && $request['requests'][0]['taskType'] === 'SEMANTIC_SIMILARITY';
        });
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
