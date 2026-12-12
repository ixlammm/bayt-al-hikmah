<?php

namespace Tests\Support;

use App\Exceptions\AiException;
use App\Services\Ai\AiClient;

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

    public bool $fail = false;

    /** @param array<string, mixed> $response */
    public function queueJson(array $response): self
    {
        $this->jsonResponses[] = $response;

        return $this;
    }

    public function generateJson(string $system, string $prompt, array $schema): array
    {
        $this->calls[] = compact('system', 'prompt', 'schema');

        if ($this->fail) {
            throw AiException::unavailable();
        }

        return array_shift($this->jsonResponses) ?? [];
    }
}
