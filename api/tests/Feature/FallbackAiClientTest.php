<?php

namespace Tests\Feature;

use App\Exceptions\AiException;
use App\Services\Ai\AiClient;
use App\Services\Ai\FallbackAiClient;
use Tests\TestCase;

class FallbackAiClientTest extends TestCase
{
    public function test_failed_requests_fall_back_and_successful_primary_results_still_stream(): void
    {
        config(['ai.deepseek.key' => 'ds-key']);

        $primary = new class implements AiClient
        {
            public function generateJson(string $system, string $prompt, array $schema): array
            {
                throw AiException::unavailable();
            }

            public function generateJsonMany(array $requests, ?callable $onResult = null): array
            {
                $results = [
                    ['from' => 'primary'],
                    AiException::unavailable(),
                ];

                if ($onResult !== null) {
                    foreach ($results as $index => $result) {
                        $onResult($index, $result);
                    }
                }

                return $results;
            }
        };

        $fallback = new class implements AiClient
        {
            /** @var list<array<string, mixed>> */
            public array $requests = [];

            public function generateJson(string $system, string $prompt, array $schema): array
            {
                return ['from' => 'fallback'];
            }

            public function generateJsonMany(array $requests, ?callable $onResult = null): array
            {
                $this->requests = $requests;
                $results = [['from' => 'fallback']];

                if ($onResult !== null) {
                    $onResult(0, $results[0]);
                }

                return $results;
            }
        };

        $client = new FallbackAiClient($primary, $fallback);
        $streamed = [];
        $results = $client->generateJsonMany([
            ['system' => 's', 'prompt' => 'first', 'schema' => []],
            ['system' => 's', 'prompt' => 'second', 'schema' => []],
        ], function (int $index, array|AiException $result) use (&$streamed): void {
            $streamed[$index] = $result;
        });

        $this->assertSame('primary', $results[0]['from']);
        $this->assertSame('fallback', $results[1]['from']);
        $this->assertSame([0 => ['from' => 'primary'], 1 => ['from' => 'fallback']], $streamed);
        $this->assertCount(1, $fallback->requests);
        $this->assertSame('second', $fallback->requests[0]['prompt']);
        $this->assertSame('fallback', $client->generateJson('s', 'p', [])['from']);
    }

    public function test_primary_failures_are_returned_when_no_fallback_key_is_set(): void
    {
        config(['ai.deepseek.key' => '']);

        $primary = new class implements AiClient
        {
            public function generateJson(string $system, string $prompt, array $schema): array
            {
                throw AiException::invalidKey();
            }

            public function generateJsonMany(array $requests, ?callable $onResult = null): array
            {
                return array_map(fn () => AiException::invalidKey(), $requests);
            }
        };
        $fallback = new class implements AiClient
        {
            public function generateJson(string $system, string $prompt, array $schema): array
            {
                return ['from' => 'fallback'];
            }

            public function generateJsonMany(array $requests, ?callable $onResult = null): array
            {
                return array_map(fn () => ['from' => 'fallback'], $requests);
            }
        };

        $client = new FallbackAiClient($primary, $fallback);
        $streamed = [];
        $results = $client->generateJsonMany([
            ['system' => 's', 'prompt' => 'a', 'schema' => []],
        ], function (int $index, array|AiException $result) use (&$streamed): void {
            $streamed[$index] = $result;
        });

        $this->assertInstanceOf(AiException::class, $results[0]);
        $this->assertSame(AiException::INVALID_KEY, $results[0]->errorCode);
        $this->assertSame(AiException::INVALID_KEY, $streamed[0]->errorCode);

        $this->expectException(AiException::class);
        $client->generateJson('s', 'p', []);
    }
}
