<?php

namespace Tests\Feature;

use App\Exceptions\AiException;
use App\Services\Ai\DeepSeekClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DeepSeekClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.deepseek.key' => 'ds-test-key',
            'ai.deepseek.base_url' => 'https://deepseek.test',
            'ai.deepseek.model' => 'deepseek-flash',
            'ai.deepseek.timeout' => 5,
            'ai.deepseek.concurrency' => 4,
            'ai.deepseek.requests_per_minute' => 0,
        ]);
    }

    public function test_it_sends_a_json_chat_completion_and_reads_the_json(): void
    {
        Http::fake([
            'https://deepseek.test/chat/completions' => Http::response([
                'choices' => [[
                    'message' => ['role' => 'assistant', 'content' => '{"books":[{"title":"كتاب"}]}'],
                    'finish_reason' => 'stop',
                ]],
            ]),
        ]);

        $result = app(DeepSeekClient::class)->generateJson(
            'You extract books.',
            'The post text.',
            ['type' => 'OBJECT', 'properties' => ['books' => ['type' => 'ARRAY']]],
        );

        $this->assertSame('كتاب', $result['books'][0]['title']);

        Http::assertSent(fn ($request) => $request->url() === 'https://deepseek.test/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer ds-test-key')
            && $request['model'] === 'deepseek-flash'
            && $request['response_format'] === ['type' => 'json_object']
            && $request['messages'][0]['role'] === 'system'
            && str_contains($request['messages'][0]['content'], 'JSON Schema')
            && $request['messages'][1]['content'] === 'The post text.');
    }

    public function test_it_streams_many_requests_concurrently(): void
    {
        Http::fake([
            '*' => function ($request) {
                $prompt = $request['messages'][1]['content'];

                return Http::response([
                    'choices' => [[
                        'message' => ['content' => json_encode(['echo' => $prompt])],
                        'finish_reason' => 'stop',
                    ]],
                ]);
            },
        ]);

        $streamed = [];
        $results = app(DeepSeekClient::class)->generateJsonMany([
            ['system' => 's', 'prompt' => 'first', 'schema' => ['type' => 'OBJECT']],
            ['system' => 's', 'prompt' => 'second', 'schema' => ['type' => 'OBJECT']],
        ], function (int $index, array|\Throwable $result) use (&$streamed): void {
            $streamed[$index] = is_array($result) ? $result['echo'] : null;
        });

        $this->assertSame('first', $results[0]['echo']);
        $this->assertSame('second', $results[1]['echo']);
        $this->assertSame([0 => 'first', 1 => 'second'], $streamed);
    }

    public function test_it_reports_an_invalid_key(): void
    {
        Http::fake(['*' => Http::response([], 401)]);

        try {
            app(DeepSeekClient::class)->generateJson('s', 'p', ['type' => 'OBJECT']);
            $this->fail('A rejected key should throw.');
        } catch (AiException $exception) {
            $this->assertSame(AiException::INVALID_KEY, $exception->errorCode);
        }
    }
}
