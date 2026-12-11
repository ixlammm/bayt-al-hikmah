<?php

namespace App\Services\Ai;

use App\Exceptions\AiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Gemini's generateContent and batchEmbedContents APIs with JSON-schema
 * responses, retries for transient failures, and a client-side throttle.
 */
class GeminiClient implements AiClient
{
    /** Microtime of the last request in this worker process. */
    private static float $lastCall = 0.0;

    public function generateJson(string $system, string $prompt, array $schema): array
    {
        $key = (string) config('ai.gemini.key');
        if ($key === '') {
            throw AiException::invalidKey();
        }

        $model = (string) config('ai.gemini.chat_model');
        $url = rtrim((string) config('ai.gemini.base_url'), '/').'/models/'.$model.':generateContent';

        $body = [
            'systemInstruction' => [
                'parts' => [['text' => $system]],
            ],
            'contents' => [[
                'role' => 'user',
                'parts' => [['text' => $prompt]],
            ]],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseSchema' => $schema,
                'temperature' => 0.1,
            ],
        ];

        $payload = $this->request($key, $url, $body, (int) config('ai.requests_per_minute', 12));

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

    public function embed(array $texts): array
    {
        $texts = array_values(array_filter($texts, fn (string $text) => trim($text) !== ''));

        if ($texts === []) {
            return [];
        }

        $key = (string) config('ai.gemini.key');
        if ($key === '') {
            throw AiException::invalidKey();
        }

        $model = (string) config('ai.gemini.embedding_model');
        $dimensions = (int) config('ai.embedding_dimensions', 1536);
        $url = rtrim((string) config('ai.gemini.base_url'), '/').'/models/'.$model.':batchEmbedContents';

        $vectors = [];

        foreach (array_chunk($texts, 100) as $chunk) {
            $requests = [];

            foreach ($chunk as $text) {
                $request = [
                    'model' => 'models/'.$model,
                    'content' => ['parts' => [['text' => $text]]],
                    'taskType' => 'SEMANTIC_SIMILARITY',
                ];

                if ($dimensions > 0) {
                    $request['outputDimensionality'] = $dimensions;
                }

                $requests[] = $request;
            }

            $payload = $this->request(
                $key,
                $url,
                ['requests' => $requests],
                (int) config('ai.embedding_requests_per_minute', 1),
            );
            $embeddings = $payload['embeddings'] ?? null;

            if (! is_array($embeddings) || count($embeddings) !== count($chunk)) {
                throw AiException::invalidResponse();
            }

            foreach ($embeddings as $embedding) {
                $values = $embedding['values'] ?? null;

                if (! is_array($values) || ($dimensions > 0 && count($values) !== $dimensions)) {
                    throw AiException::invalidResponse();
                }

                $vectors[] = array_map(fn ($value) => (float) $value, array_values($values));
            }
        }

        return $vectors;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function request(string $key, string $url, array $body, int $perMinute): array
    {
        $attempts = 3;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $this->throttle($perMinute);

            try {
                $response = Http::withHeaders(['x-goog-api-key' => $key])
                    ->acceptJson()
                    ->timeout((int) config('ai.timeout', 90))
                    ->post($url, $body);
            } catch (ConnectionException) {
                if ($attempt === $attempts) {
                    throw AiException::unavailable();
                }

                $this->backoff($attempt);

                continue;
            }

            if ($response->successful()) {
                $payload = $response->json();

                if (! is_array($payload)) {
                    throw AiException::invalidResponse();
                }

                return $payload;
            }

            $status = $response->status();

            if ($status === 401 || $status === 403) {
                throw AiException::invalidKey();
            }

            if ($status === 429 || $status >= 500) {
                if ($attempt === $attempts) {
                    throw AiException::unavailable();
                }

                if ($status === 429) {
                    $retryAfter = (int) $response->header('Retry-After');
                    sleep(min(120, max(30, $retryAfter > 0 ? $retryAfter : 90)));
                } else {
                    $this->backoff($attempt);
                }

                continue;
            }

            Log::warning('gemini request failed', [
                'status' => $status,
                'error' => mb_substr((string) $response->json('error.message'), 0, 300),
            ]);

            throw AiException::unavailable();
        }

        throw AiException::unavailable();
    }

    private function throttle(int $perMinute): void
    {
        if ($perMinute <= 0 || app()->runningUnitTests()) {
            return;
        }

        $interval = 60.0 / $perMinute;
        $now = microtime(true);
        $wait = self::$lastCall + $interval - $now;

        if ($wait > 0) {
            usleep((int) ($wait * 1_000_000));
        }

        self::$lastCall = microtime(true);
    }

    private function backoff(int $attempt): void
    {
        sleep(min(8, 2 ** ($attempt - 1)));
    }
}
