<?php

namespace App\Services\Telegram;

use App\Models\Author;
use App\Services\Ai\AiClient;
use App\Services\Embeddings\EmbeddingClient;
use App\Support\Telegram\AuthorNameNormalizer;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Verifies an extracted author against the author index.
 *
 * 1. exact normalized match → done;
 * 2. otherwise trigram, lineage and embedding candidates (top five);
 * 3. the model chooses one candidate or none.
 *
 * A candidate that shares only a family name must be rejected by the model,
 * while a shorter or longer ancestor chain is accepted.
 */
class AuthorMatcher
{
    public function __construct(
        private readonly AiClient $ai,
        private readonly EmbeddingClient $embeddings,
    ) {}

    /**
     * @param  list<array{name: string, title: ?string}>  $questions
     * @return list<array{name: string, status: string, matched: ?array<string, mixed>, candidates: list<array<string, mixed>>}>
     */
    public function matchMany(array $questions): array
    {
        $results = [];
        $pending = [];

        foreach ($questions as $index => $question) {
            $name = trim($question['name']);
            $normalized = AuthorNameNormalizer::normalize($name);

            if ($normalized === '') {
                $results[$index] = $this->unmatched($name, []);

                continue;
            }

            $exact = $this->exactMatch($name, $normalized);

            if ($exact) {
                $results[$index] = [
                    'name' => $name,
                    'status' => 'matched',
                    'matched' => [
                        'id' => $exact->id,
                        'display_name' => $exact->display_name,
                        'confidence' => 1.0,
                        'reason' => 'exact',
                    ],
                    'candidates' => [],
                ];

                continue;
            }

            $pending[$index] = [
                'name' => $name,
                'title' => $question['title'] ?? null,
                'normalized' => $normalized,
            ];
        }

        if ($pending === []) {
            return $this->ordered($results);
        }

        $vectors = $this->embedNames(array_map(fn (array $item) => $item['normalized'], $pending));

        foreach (array_keys($pending) as $position => $index) {
            $pending[$index]['candidates'] = $this->candidates(
                $pending[$index]['normalized'],
                $vectors[$position] ?? null,
            );
        }

        $withCandidates = [];
        $withoutCandidates = [];

        foreach ($pending as $index => $item) {
            if ($item['candidates'] === []) {
                $withoutCandidates[$index] = $item;
            } else {
                $withCandidates[$index] = $item;
            }
        }

        $decisions = $this->choose($withCandidates);

        foreach ($withCandidates as $index => $item) {
            $results[$index] = $this->resolve($item, $decisions[$index] ?? null);
        }

        foreach ($withoutCandidates as $index => $item) {
            $results[$index] = $this->unmatched($item['name'], []);
        }

        return $this->ordered($results);
    }

    private function exactMatch(string $name, string $normalized): ?Author
    {
        return Author::query()
            ->where(function ($query) use ($name, $normalized) {
                $query->where('display_name', $name)
                    ->orWhere('normalized_name', $normalized);
            })
            ->get()
            ->sortByDesc(fn (Author $author) => $author->source !== null ? 1 : 0)
            ->first();
    }

    /**
     * @param  list<string>  $names
     * @return list<list<float>|null>
     */
    private function embedNames(array $names): array
    {
        if (DB::getDriverName() !== 'pgsql' || $names === []) {
            return array_fill(0, count($names), null);
        }

        $model = (string) config('embeddings.model');

        if (! Author::query()->whereNotNull('embedding')->where('embedding_model', $model)->exists()) {
            return array_fill(0, count($names), null);
        }

        try {
            return $this->embeddings->embed($names);
        } catch (Throwable) {
            // Trigram and lineage candidates still work without embeddings.
            return array_fill(0, count($names), null);
        }
    }

    /**
     * @param  list<float>|null  $vector
     * @return list<array{id: int, display_name: string, score: float}>
     */
    private function candidates(string $normalized, ?array $vector): array
    {
        $tokens = array_values(array_filter(
            AuthorNameNormalizer::tokens($normalized),
            fn (string $token) => mb_strlen($token) >= 3,
        ));

        $scores = [];
        $authors = collect();

        if (DB::getDriverName() === 'pgsql') {
            $authors = Author::query()
                ->whereRaw('similarity(coalesce(normalized_name, display_name), ?) > 0.2', [$normalized])
                ->limit(20)
                ->get();
        }

        // Every name component is a candidate key. Querying each token
        // separately keeps a rare family name ("زمنين") from being pushed out
        // by a common one ("محمد") before the limit. The last token is often
        // an added nisba that the index does not have, so searching only the
        // longest token misses the family name.
        foreach ($tokens as $token) {
            $authors = $authors->merge(
                Author::query()
                    ->where(function ($query) use ($token) {
                        $query->where('normalized_name', 'like', '%'.$token.'%')
                            ->orWhere('display_name', 'like', '%'.$token.'%');
                    })
                    ->limit(12)
                    ->get(),
            );
        }

        $authors = $authors->unique('id')->values();

        foreach ($authors as $author) {
            $candidateNormalized = $author->normalized_name
                ?? AuthorNameNormalizer::normalize($author->display_name);
            $scores[$author->id] = $this->score($normalized, $candidateNormalized);
        }

        if ($vector !== null && DB::getDriverName() === 'pgsql') {
            try {
                $literal = '['.implode(',', array_map(fn (float $value) => sprintf('%.8F', $value), $vector)).']';
                $model = (string) config('embeddings.model');
                $rows = DB::select(
                    'select id, display_name, 1 - (embedding <=> cast(? as vector)) as score from authors where embedding is not null and embedding_model = ? order by embedding <=> cast(? as vector) limit 5',
                    [$literal, $model, $literal],
                );

                $vectorIds = [];

                foreach ($rows as $row) {
                    $score = (float) $row->score;
                    $scores[(int) $row->id] = max($scores[(int) $row->id] ?? 0.0, $score);
                    $vectorIds[] = (int) $row->id;
                }

                if ($vectorIds !== []) {
                    $authors = $authors->merge(
                        Author::query()->whereIn('id', $vectorIds)->get()
                    )->unique('id');
                }
            } catch (Throwable) {
                // Ignore a vector failure; the text candidates are enough.
            }
        }

        $authorsById = $authors->keyBy('id');
        $candidates = [];

        foreach ($scores as $id => $score) {
            if ($score < 0.15) {
                continue;
            }

            $author = $authorsById->get($id);

            if (! $author) {
                $author = Author::query()->find($id);
            }

            if (! $author) {
                continue;
            }

            $candidates[] = [
                'id' => $author->id,
                'display_name' => $author->display_name,
                'score' => round($score, 4),
            ];
        }

        usort($candidates, fn (array $a, array $b) => $b['score'] <=> $a['score']);

        return array_slice($candidates, 0, 5);
    }

    private function score(string $extracted, string $candidate): float
    {
        $extractedTokens = AuthorNameNormalizer::tokens($extracted);
        $candidateTokens = AuthorNameNormalizer::tokens($candidate);

        if (AuthorNameNormalizer::compact($extracted) === AuthorNameNormalizer::compact($candidate)) {
            return 1.0;
        }

        $intersection = array_intersect($extractedTokens, $candidateTokens);
        $union = array_unique(array_merge($extractedTokens, $candidateTokens));
        $jaccard = $union === [] ? 0.0 : count($intersection) / count($union);

        // A lineage match is stronger evidence than an embedding similarity:
        // name embeddings put many unrelated names around 0.9, while a real
        // ancestor-chain subset is the right person with high probability.
        $containment = (
            AuthorNameNormalizer::isSubset($extractedTokens, $candidateTokens)
            || AuthorNameNormalizer::isSubset($candidateTokens, $extractedTokens)
        ) ? 0.95 + 0.05 * $jaccard : 0.0;

        return max($containment, $jaccard);
    }

    /**
     * @param  array<int, array{name: string, title: ?string, normalized: string, candidates: list<array<string, mixed>>}>  $items
     * @return array<int, array{choice_id: ?int, confidence: float, reason: ?string}>
     */
    private function choose(array $items): array
    {
        if ($items === []) {
            return [];
        }

        $decisions = [];
        $batchSize = max(1, (int) config('ai.author_batch', 8));
        $chunks = array_chunk($items, $batchSize, true);
        $system = $this->systemPrompt();
        $schema = $this->schema();
        $requests = [];

        foreach ($chunks as $chunkIndex => $chunk) {
            $questions = [];

            foreach ($chunk as $index => $item) {
                $questions[] = [
                    'index' => $index,
                    'extracted_name' => $item['name'],
                    'book_title' => $item['title'],
                    'candidates' => $item['candidates'],
                ];
            }

            $requests[$chunkIndex] = [
                'system' => $system,
                'prompt' => json_encode($questions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'schema' => $schema,
            ];
        }

        $responses = $this->ai->generateJsonMany($requests);

        foreach ($chunks as $chunkIndex => $chunk) {
            $response = $responses[$chunkIndex] ?? null;

            if (! is_array($response)) {
                // Do not guess without the model. A very strong text match is
                // still surfaced for the owner to confirm.
                foreach ($chunk as $index => $item) {
                    $top = $item['candidates'][0] ?? null;
                    $decisions[$index] = $top !== null && $top['score'] >= 0.9
                        ? ['choice_id' => $top['id'], 'confidence' => 0.5, 'reason' => 'text-match']
                        : ['choice_id' => null, 'confidence' => 0.0, 'reason' => null];
                }

                continue;
            }

            foreach (is_array($response['decisions'] ?? null) ? $response['decisions'] : [] as $decision) {
                if (! is_array($decision)) {
                    continue;
                }

                $index = filter_var($decision['index'] ?? null, FILTER_VALIDATE_INT);
                $choice = filter_var($decision['choice_id'] ?? null, FILTER_VALIDATE_INT);
                $confidence = filter_var($decision['confidence'] ?? 0, FILTER_VALIDATE_FLOAT);

                if ($index === false) {
                    continue;
                }

                $decisions[(int) $index] = [
                    'choice_id' => $choice === false ? null : (int) $choice,
                    'confidence' => is_float($confidence) ? max(0.0, min(1.0, $confidence)) : 0.0,
                    'reason' => is_string($decision['reason'] ?? null) ? $decision['reason'] : null,
                ];
            }

            foreach (array_keys($chunk) as $index) {
                $decisions[$index] ??= ['choice_id' => null, 'confidence' => 0.0, 'reason' => null];
            }
        }

        return $decisions;
    }

    private function systemPrompt(): string
    {
        return <<<'PROMPT'
You verify Arabic author names for a bookstore catalogue.

Each question gives an author name extracted from a Telegram post and up to
five existing authors. Decide which candidate, if any, is the same person.

Arabic names are lineage chains: one source may write only the family name,
another may add one or more ancestors. A shorter or longer chain can be the
same person. But a shared family name alone is not enough: "أحمد المشيقح" and
"خالد المشيقح" are different people. When the given names differ and there is
no lineage evidence, choose null.

Return one decision per question, using the exact index. Prefer null over a
wrong match. confidence is between 0 and 1.
PROMPT;
    }

    /** @return array<string, mixed> */
    private function schema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'decisions' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'index' => ['type' => 'INTEGER'],
                            'choice_id' => ['type' => 'INTEGER', 'nullable' => true],
                            'confidence' => ['type' => 'NUMBER'],
                            'reason' => ['type' => 'STRING', 'nullable' => true],
                        ],
                        'required' => ['index', 'choice_id', 'confidence'],
                    ],
                ],
            ],
            'required' => ['decisions'],
        ];
    }

    /**
     * @param  array{name: string, title: ?string, normalized: string, candidates: list<array<string, mixed>>}  $item
     * @param  array{choice_id: ?int, confidence: float, reason: ?string}|null  $decision
     * @return array{name: string, status: string, matched: ?array<string, mixed>, candidates: list<array<string, mixed>>}
     */
    private function resolve(array $item, ?array $decision): array
    {
        $choice = $decision['choice_id'] ?? null;
        $matched = null;

        foreach ($item['candidates'] as $candidate) {
            if ($candidate['id'] === $choice) {
                $matched = [
                    'id' => $candidate['id'],
                    'display_name' => $candidate['display_name'],
                    'confidence' => $decision['confidence'] ?? 0.0,
                    'reason' => $decision['reason'] ?? null,
                ];
                break;
            }
        }

        if ($matched === null) {
            return $this->unmatched($item['name'], $item['candidates']);
        }

        return [
            'name' => $item['name'],
            'status' => ($decision['confidence'] ?? 0.0) >= 0.5 ? 'matched' : 'review',
            'matched' => $matched,
            'candidates' => $item['candidates'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $candidates
     * @return array{name: string, status: string, matched: null, candidates: list<array<string, mixed>>}
     */
    private function unmatched(string $name, array $candidates): array
    {
        return [
            'name' => $name,
            'status' => 'unmatched',
            'matched' => null,
            'candidates' => $candidates,
        ];
    }

    /**
     * @param  array<int, array{name: string, status: string, matched: ?array<string, mixed>, candidates: list<array<string, mixed>>}>  $results
     * @return list<array{name: string, status: string, matched: ?array<string, mixed>, candidates: list<array<string, mixed>>}>
     */
    private function ordered(array $results): array
    {
        ksort($results);

        return array_values($results);
    }
}
