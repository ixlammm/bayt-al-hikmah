<?php

namespace App\Services\Ai;

use App\Exceptions\AiException;
use Throwable;

/**
 * Runs the primary AI provider and retries any failed request against the
 * fallback provider. Successful primary results stream through immediately;
 * failed ones only notify the caller after the fallback has been tried too.
 */
class FallbackAiClient implements AiClient
{
    public function __construct(
        private readonly AiClient $primary,
        private readonly AiClient $fallback,
        private readonly string $fallbackKeyConfig = 'ai.deepseek.key',
    ) {}

    public function generateJson(string $system, string $prompt, array $schema): array
    {
        try {
            return $this->primary->generateJson($system, $prompt, $schema);
        } catch (AiException $exception) {
            if (! $this->fallbackConfigured()) {
                throw $exception;
            }

            return $this->fallback->generateJson($system, $prompt, $schema);
        }
    }

    public function generateJsonMany(array $requests, ?callable $onResult = null): array
    {
        $requests = array_values($requests);

        if ($requests === []) {
            return [];
        }

        $results = $this->primary->generateJsonMany($requests, function (int $index, array|AiException $result) use ($onResult): void {
            if (is_array($result) && $onResult !== null) {
                $onResult($index, $result);
            }
        });

        $failedIndexes = [];

        foreach ($results as $index => $result) {
            if ($result instanceof AiException) {
                $failedIndexes[] = $index;
            }
        }

        if ($failedIndexes === []) {
            return $results;
        }

        if (! $this->fallbackConfigured()) {
            if ($onResult !== null) {
                foreach ($failedIndexes as $index) {
                    $onResult($index, $results[$index]);
                }
            }

            return $results;
        }

        $fallbackRequests = [];

        foreach ($failedIndexes as $position => $index) {
            $fallbackRequests[] = $requests[$index];
        }

        $fallbackNotified = [];

        try {
            $fallbackResults = $this->fallback->generateJsonMany(
                $fallbackRequests,
                function (int $fallbackIndex, array|AiException $result) use ($failedIndexes, $onResult, &$fallbackNotified): void {
                    $fallbackNotified[$fallbackIndex] = true;

                    if ($onResult !== null) {
                        $onResult($failedIndexes[$fallbackIndex] ?? $fallbackIndex, $result);
                    }
                },
            );
        } catch (Throwable) {
            $fallbackResults = [];
        }

        foreach ($failedIndexes as $position => $index) {
            $result = $fallbackResults[$position] ?? AiException::unavailable();

            if (! is_array($result) && ! $result instanceof AiException) {
                $result = AiException::invalidResponse();
            }

            $results[$index] = $result;

            if ($onResult !== null && ! isset($fallbackNotified[$position])) {
                $onResult($index, $result);
            }
        }

        return array_values($results);
    }

    private function fallbackConfigured(): bool
    {
        return trim((string) config($this->fallbackKeyConfig)) !== '';
    }
}
