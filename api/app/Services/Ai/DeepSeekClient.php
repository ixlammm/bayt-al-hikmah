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
 * DeepSeek chat completions client used as a fallback when Gemini is
 * unavailable or over quota. Uses the OpenAI-compatible endpoint with JSON
 * object output and the same concurrent/streaming batching as GeminiClient.
 */
class DeepSeekClient implements AiClient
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

        $key = (string) config('ai.deepseek.key');

        if ($key === '') {
            $results = array_map(fn () => AiException::invalidKey(), $requests);

            if ($onResult !== null) {
                foreach ($results as $index => $result) {
                    $onResult($index, $result);
                }
            }

            return $results;
        }

        $baseUrl = rtrim((string) config('ai.deepseek.base_url', 'https://api.deepseek.com'), '/');
        $url = $baseUrl.'/chat/completions';
        $model = (string) config('ai.deepseek.model', 'deepseek-flash');
        $perMinute = (int) config('ai.deepseek.requests_per_minute', 60);
        $configuredConcurrency = max(1, (int) config('ai.deepseek.concurrency', 4));
        $concurrency = $perMinute > 0
            ? max(1, min($configuredConcurrency, $perMinute))
            : $configuredConcurrency;
        $attempts = 3;

        $results = [];
        $remaining = [];
        $attemptsLeft = [];

        foreach ($requests as $index => $request) {
            $schema = is_array($request['schema'] ?? null) ? $request['schema'] : ['type' => 'OBJECT'];
            $system = (string) ($request['system'] ?? '');
            $system .= "\n\nReturn a JSON object that conforms to this JSON Schema:\n"
                .json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $remaining[$index] = [
                'model' => $model,
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => (string) ($request['prompt'] ?? '')],
                ],
                'response_format' => ['type' => 'json_object'],
                'temperature' => 0.1,
                'stream' => false,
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
                                ->withToken($key)
                                ->acceptJson()
                                ->timeout((int) config('ai.deepseek.timeout', 90))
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

                        if ($status === 402) {
                            $notify($index, AiException::unavailable());

                            continue;
                        }

                        if ($status === 429 || $status >= 500) {
                            $errorMessage = strtolower((string) $response->json('error.message'));

                            if ($status === 429
                                && (str_contains($errorMessage, 'insufficient') || str_contains($errorMessage, 'quota'))) {
                                $notify($index, AiException::unavailable());

                                continue;
                            }

                            $attemptsLeft[$index]--;

                            if ($attemptsLeft[$index] <= 0) {
                                $notify($index, AiException::unavailable());

                                continue;
                            }

                            $retry[$index] = $remaining[$index];
                            $retryDelay = max($retryDelay, min(8.0, (float) (2 ** ($wave - 1))));

                            continue;
                        }

                        Log::warning('deepseek request failed', [
                            'status' => $status,
                            'error' => mb_substr((string) $response->json('error.message'), 0, 300),
                        ]);
                        $notify($index, AiException::unavailable());

                        continue;
                    }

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

        $content = $payload['choices'][0]['message']['content'] ?? null;

        if (! is_string($content) || trim($content) === '') {
            $finishReason = $payload['choices'][0]['finish_reason'] ?? null;

            if (in_array($finishReason, ['content_filter', 'safety'], true)) {
                return AiException::blocked();
            }

            return AiException::invalidResponse();
        }

        $text = trim($content);

        if (str_starts_with($text, '```')) {
            $text = preg_replace('/^```(?:json)?\s*|\s*```$/u', '', $text) ?? $text;
        }

        $decoded = json_decode($text, true);

        if (! is_array($decoded)) {
            $start = strpos($text, '{');
            $end = strrpos($text, '}');

            if ($start !== false && $end !== false && $end > $start) {
                $decoded = json_decode(substr($text, $start, $end - $start + 1), true);
            }
        }

        return is_array($decoded) ? $decoded : AiException::invalidResponse();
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
