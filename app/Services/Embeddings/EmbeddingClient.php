<?php

namespace App\Services\Embeddings;

interface EmbeddingClient
{
    /**
     * Embed a list of texts. Every vector must have the configured dimensions.
     *
     * @param  list<string>  $texts
     * @return list<list<float>>
     */
    public function embed(array $texts): array;
}
