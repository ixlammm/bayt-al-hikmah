<?php

namespace App\Services\Ai;

interface AiClient
{
    /**
     * Ask the model for a JSON object that follows the given schema.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public function generateJson(string $system, string $prompt, array $schema): array;

    /**
     * Ask the model several JSON questions concurrently.
     *
     * Each request is an array with `system`, `prompt` and `schema` keys.
     * The result has one entry per request in the same order: the decoded
     * JSON array on success, or an AiException instance for that request.
     *
     * @param  list<array{system: string, prompt: string, schema: array<string, mixed>}>  $requests
     * @return list<array<string, mixed>|AiException>
     */
    public function generateJsonMany(array $requests): array;
}
