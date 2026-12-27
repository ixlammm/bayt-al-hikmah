<?php

namespace Tests\Support;

use App\Services\Embeddings\EmbeddingClient;

class FakeEmbeddingClient implements EmbeddingClient
{
    /** @var list<list<string>> */
    public array $calls = [];

    /** @var list<list<float>> */
    public array $vectors = [];

    public function embed(array $texts): array
    {
        $this->calls[] = $texts;

        if ($this->vectors !== []) {
            return $this->vectors;
        }

        return array_map(fn () => array_fill(0, 256, 0.0), $texts);
    }
}
