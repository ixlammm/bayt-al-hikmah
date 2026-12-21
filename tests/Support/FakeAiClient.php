<?php

namespace Tests\Support;

use App\Exceptions\AiException;
use App\Services\Ai\AiClient;
use Throwable;

/**
 * Test double for the model. Extraction and author prompts are queued as
 * responses; every request is recorded so tests can assert on the prompt.
 */
class FakeAiClient implements AiClient
{
    /** @var list<array<string, mixed>> */
    public array $jsonResponses = [];

    /** @var list<array{system: string, prompt: string, schema: array<string, mixed>}> */
    public array $calls = [];

    /** @var list<int> Number of requests sent in each generateJsonMany call. */
    public array $manyCalls = [];

    public bool $fail = false;

    /** @param array<string, mixed> $response */
    public function queueJson(array $response): self
    {
        $this->jsonResponses[] = $response;

        return $this;
    }

    public function generateJson(string $system, string $prompt, array $schema): array
    {
        $results = $this->generateJsonMany([compact('system', 'prompt', 'schema')]);
        $result = $results[0] ?? null;

        if ($result instanceof Throwable) {
            throw $result;
        }

        return is_array($result) ? $result : [];
    }

    public function generateJsonMany(array $requests): array
    {
        $this->manyCalls[] = count($requests);
        $results = [];

        foreach ($requests as $request) {
            $this->calls[] = [
                'system' => (string) ($request['system'] ?? ''),
                'prompt' => (string) ($request['prompt'] ?? ''),
                'schema' => is_array($request['schema'] ?? null) ? $request['schema'] : [],
            ];

            if ($this->fail) {
                $results[] = AiException::unavailable();

                continue;
            }

            $response = array_shift($this->jsonResponses);
            $results[] = is_array($response) ? $response : [];
        }

        return $results;
    }
}
