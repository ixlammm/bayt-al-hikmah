<?php

namespace App\Services\Ai;

use App\Exceptions\AiException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Promises\LazyPromise;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Gemini's generateContent and batchEmbedContents APIs with JSON-schema
 * responses, concurrent requests, retries for transient failures, and a
 * client-side sliding-window throttle.
 */
class GeminiClient implements AiClient
{
    /** Microtimes of requests sent by this worker in the last minute. */
    private static array $callTimes = [];

    public function generateJson(string $system, string $prompt, array $schema): array
    {
        $results = $this->generateJsonMany([
            ['system' => $system, 'prompt' => $prompt, 'schema' => $schema],
        ]);
        $result = $results[0] ?? null;

        if ($result instanceof AiException) {
            throw $result;
        }

        if (! is_array($result)) {
            throw AiException::invalidResponse();
        }

        return $result;
    }

    public function generateJsonMany(array $requests, ?callable $onResult = null): array
    {
        $requests = array_values($requests);

        if ($requests === []) {
            return [];
        }

        $key = (string) config('ai.gemini.key');

        if ($key === '') {
            $results = array_map(fn () => AiException::invalidKey(), $requests);

            if ($onResult !== null) {
                foreach ($results as $index => $result) {
                    $onResult($index, $result);
                }
            }

            return $results;
        }

        $model = (string) config('ai.gemini.chat_model');
        $url = rtrim((string) config('ai.gemini.base_url'), '/').'/models/'.$model.':generateContent';
        $perMinute = (int) config('ai.requests_per_minute', 12);
        $configuredConcurrency = max(1, (int) config('ai.concurrency', 4));
        $concurrency = $perMinute > 0
            ? max(1, min($configuredConcurrency, $perMinute))
            : $configuredConcurrency;
        $attempts = 3;

        $results = [];
        $remaining = [];
        $attemptsLeft = [];

        foreach ($requests as $index => $request) {
            $remaining[$index] = [
                'systemInstruction' => [
                    'parts' => [['text' => (string) ($request['system'] ?? '')]],
                ],
                'contents' => [[
                    'role' => 'user',
                    'parts' => [['text' => (string) ($request['prompt'] ?? '')]],
                ]],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'responseSchema' => $request['schema'] ?? ['type' => 'OBJECT'],
                    'temperature' => 0.1,
                ],
            ];

            $attemptsLeft[$index] = $attempts;
            $results[$index] = null;
        }

        $notify = function (int $index, array|AiException $result) use (&$results, $onResult): void {
            $results[$index] = $result;

            if ($onResult !== null) {
                try {
                    $onResult($index, $result);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        };

        $wave = 0;

        while ($remaining !== []) {
            $wave++;
            $retry = [];
            $retryDelay = 0.0;

            foreach (array_chunk(array_keys($remaining), $concurrency) as $chunk) {
                $this->reserveSlots(count($chunk), $perMinute);
                $completed = [];
                $captured = [];

                try {
                    $responses = Http::pool(function (Pool $pool) use ($chunk, $remaining, $url, $key, &$completed, &$captured, $notify) {
                        foreach ($chunk as $index) {
                            $promise = $pool->as('r'.$index)
                                ->withHeaders(['x-goog-api-key' => $key])
                                ->acceptJson()
                                ->timeout((int) config('ai.timeout', 90))
                                ->post($url, $remaining[$index]);

                            if ($promise instanceof LazyPromise) {
                                $promise->then(
                                    function ($response) use ($index, &$completed, &$captured, $notify) {
                                        $captured[$index] = $response;

                                        if ($response instanceof Response && $response->successful()) {
                                            $completed[$index] = true;
                                            $notify($index, $this->resultFromResponse($response));
                                        }
                                    },
                                    function ($reason) use ($index, &$captured) {
                                        $captured[$index] = $reason;
                                    },
                                );
                            }
                        }
                    }, null);
                } catch (Throwable) {
                    $responses = [];
                }

                foreach ($chunk as $index) {
                    if (isset($completed[$index])) {
                        continue;
                    }

                    $response = $captured[$index] ?? ($responses['r'.$index] ?? null);

                    if ($response instanceof Response && $response->successful()) {
                        $notify($index, $this->resultFromResponse($response));

                        continue;
                    }

                    if ($response instanceof Response) {
                        $status = $response->status();

                        if ($status === 401 || $status === 403) {
                            $notify($index, AiException::invalidKey());

                            continue;
                        }

                        if ($status === 429 || $status >= 500) {
                            if ($status === 429) {
                                $errorMessage = strtolower((string) $response->json('error.message'));

                                if (str_contains($errorMessage, 'exceeded your current quota')
                                    || str_contains($errorMessage, 'per day')
                                    || str_contains($errorMessage, 'billing details')) {
                                    $notify($index, AiException::unavailable());

                                    continue;
                                }
                            }

                            $attemptsLeft[$index]--;

                            if ($attemptsLeft[$index] <= 0) {
                                $notify($index, AiException::unavailable());

                                continue;
                            }

                            $retry[$index] = $remaining[$index];

                            if ($status === 429) {
                                $retryAfter = (int) $response->header('Retry-After');
                                $retryDelay = max($retryDelay, min(30.0, max(2.0, (float) ($retryAfter > 0 ? $retryAfter : 5))));
                            } else {
                                $retryDelay = max($retryDelay, min(8.0, (float) (2 ** ($wave - 1))));
                            }

                            continue;
                        }

                        Log::warning('gemini request failed', [
                            'status' => $status,
                            'error' => mb_substr((string) $response->json('error.message'), 0, 300),
                        ]);
                        $notify($index, AiException::unavailable());

                        continue;
                    }

                    // Connection failure or timeout: retry with a short backoff.
                    $attemptsLeft[$index]--;

                    if ($attemptsLeft[$index] <= 0) {
                        $notify($index, AiException::unavailable());

                        continue;
                    }

                    $retry[$index] = $remaining[$index];
                    $retryDelay = max($retryDelay, min(8.0, (float) (2 ** ($wave - 1))));
                }
            }

            if ($retry !== []) {
                usleep((int) ($retryDelay * 1_000_000));
            }

            $remaining = $retry;
        }

        return array_map(function ($result) {
            if ($result instanceof AiException) {
                return $result;
            }

            return is_array($result) ? $result : AiException::invalidResponse();
        }, array_values($results));
    }

    private function resultFromResponse(Response $response): array|AiException
    {
        $payload = $response->json();

        if (! is_array($payload)) {
            return AiException::invalidResponse();
        }

        try {
            return $this->parsePayload($payload);
        } catch (AiException $exception) {
            return $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function parsePayload(array $payload): array
    {
        $parts = $payload['candidates'][0]['content']['parts'] ?? [];
        $text = '';

        if (is_array($parts)) {
            foreach ($parts as $part) {
                if (is_array($part) && is_string($part['text'] ?? null)) {
                    $text .= $part['text'];
                }
            }
        }

        if (trim($text) === '') {
            $reason = $payload['candidates'][0]['finishReason']
                ?? $payload['promptFeedback']['blockReason']
                ?? null;

            if (in_array($reason, ['SAFETY', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII'], true)) {
                throw AiException::blocked();
            }

            throw AiException::invalidResponse();
        }

        $text = trim($text);

        if (str_starts_with($text, '```')) {
            $text = preg_replace('/^```(?:json)?\s*|\s*```$/u', '', $text) ?? $text;
        }

        $decoded = json_decode($text, true);

        if (! is_array($decoded)) {
            throw AiException::invalidResponse();
        }

        return $decoded;
    }

    private function reserveSlots(int $count, int $perMinute): void
    {
        if ($perMinute <= 0 || app()->runningUnitTests()) {
            return;
        }

        for ($try = 0; $try < 2; $try++) {
            $now = microtime(true);
            self::$callTimes = array_values(array_filter(
                self::$callTimes,
                fn (float $time) => $time > $now - 60.0,
            ));

            if (count(self::$callTimes) + $count <= $perMinute) {
                for ($i = 0; $i < $count; $i++) {
                    self::$callTimes[] = $now;
                }

                return;
            }

            if (self::$callTimes === []) {
                return;
            }

            $wait = max(0.05, (min(self::$callTimes) + 60.0) - $now + 0.05);
            usleep((int) ($wait * 1_000_000));
        }
    }
}
