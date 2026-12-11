<?php

namespace App\Console\Commands;

use App\Models\Author;
use App\Services\Ai\AiClient;
use App\Support\Telegram\AuthorNameNormalizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class PrepareAuthors extends Command
{
    protected $signature = 'authors:prepare
        {--embed : Also generate embeddings for the vector search}
        {--fresh : Re-embed authors that already have a vector}';

    protected $description = 'Normalize author names and (optionally) build their embeddings';

    public function handle(AiClient $ai): int
    {
        $normalized = 0;

        Author::query()
            ->select(['id', 'display_name', 'normalized_name'])
            ->orderBy('id')
            ->chunkById(500, function ($authors) use (&$normalized) {
                foreach ($authors as $author) {
                    $value = AuthorNameNormalizer::normalize((string) $author->display_name);

                    if ($author->normalized_name === $value) {
                        continue;
                    }

                    DB::table('authors')->where('id', $author->id)->update(['normalized_name' => $value]);
                    $normalized++;
                }
            });

        $this->info("Normalized {$normalized} author names.");

        if (! $this->option('embed')) {
            return self::SUCCESS;
        }

        if (DB::getDriverName() !== 'pgsql') {
            $this->error('Embeddings need PostgreSQL with pgvector.');

            return self::FAILURE;
        }

        $query = Author::query()->select(['id', 'display_name', 'normalized_name', 'embedded_at']);

        if (! $this->option('fresh')) {
            $query->whereNull('embedded_at');
        }

        $total = (clone $query)->count();

        if ($total === 0) {
            $this->info('All authors already have embeddings.');

            return self::SUCCESS;
        }

        $this->info("Embedding {$total} authors…");
        $model = (string) config('ai.gemini.embedding_model');
        $done = 0;
        $failed = 0;

        $query->orderBy('id')->chunkById(100, function ($authors) use ($ai, $model, &$done, &$failed) {
            $names = $authors->map(fn (Author $author) => $author->normalized_name ?: AuthorNameNormalizer::normalize($author->display_name))->all();

            try {
                $vectors = $ai->embed($names);
            } catch (Throwable $exception) {
                $failed += $authors->count();
                $this->warn('Embedding batch failed: '.$exception->getMessage());

                return;
            }

            foreach ($authors as $position => $author) {
                $vector = $vectors[$position] ?? null;

                if (! is_array($vector) || $vector === []) {
                    $failed++;

                    continue;
                }

                $literal = '['.implode(',', array_map(fn (float $value) => sprintf('%.8F', $value), $vector)).']';

                DB::update(
                    'update authors set embedding = cast(? as vector), embedding_model = ?, embedded_at = ? where id = ?',
                    [$literal, $model, now(), $author->id],
                );

                $done++;
            }
        });

        $this->info("Embedded {$done} authors".($failed > 0 ? ", {$failed} failed" : '.'));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
