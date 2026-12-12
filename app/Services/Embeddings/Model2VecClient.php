<?php

namespace App\Services\Embeddings;

use App\Exceptions\EmbeddingException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Client for the internal Model2Vec service (minishlab/potion-multilingual-128M,
 * 256 dimensions). It runs on CPU, has no API quota and is not public.
 */
class Model2VecClient implements EmbeddingClient
{
    public function embed(array $texts): array
    {
        $texts = array_values(array_filter($texts, fn (string $text) => trim($text) !== ''));

        if ($texts === []) {
            return [];
        }

        $url = rtrim((string) config('embeddings.url'), '/');
        $token = (string) config('embeddings.token');

        if ($url === '' || $token === '') {
            throw EmbeddingException::unavailable();
        }

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout((int) config('embeddings.timeout', 60))
                ->post($url.'/embed', ['texts' => $texts]);
        } catch (ConnectionException) {
            throw EmbeddingException::unavailable();
        }

        if (! $response->successful()) {
            throw EmbeddingException::unavailable();
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw EmbeddingException::invalidResponse();
        }

        $model = (string) config('embeddings.model');
        $dimensions = (int) config('embeddings.dimensions', 256);

        if (($payload['model'] ?? null) !== $model) {
            throw EmbeddingException::invalidResponse();
        }

        $vectors = $payload['vectors'] ?? null;

        if (! is_array($vectors) || count($vectors) !== count($texts)) {
            throw EmbeddingException::invalidResponse();
        }

        $normalized = [];

        foreach ($vectors as $vector) {
            if (! is_array($vector) || count($vector) !== $dimensions) {
                throw EmbeddingException::invalidResponse();
            }

            $normalized[] = array_map(fn ($value) => (float) $value, array_values($vector));
        }

        return $normalized;
    }
}
