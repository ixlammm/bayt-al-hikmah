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
     * Embed a list of texts. The vectors must all have the configured
     * dimensions.
     *
     * @param  list<string>  $texts
     * @return list<list<float>>
     */
    public function embed(array $texts): array;
}
