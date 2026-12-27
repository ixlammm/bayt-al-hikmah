<?php

namespace App\Console\Commands;

use App\Models\Author;
use App\Support\ShamelaAuthors;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class ImportShamelaAuthors extends Command
{
    protected $signature = 'authors:import-shamela
        {--url= : Override the author index URL}
        {--fresh : Delete the previously imported authors first}';

    protected $description = 'Import the author index from shamela.ws';

    public function handle(): int
    {
        $url = is_string($this->option('url')) && $this->option('url') !== ''
            ? $this->option('url')
            : ShamelaAuthors::INDEX_URL;

        $this->info("Fetching {$url}…");

        $response = Http::withHeaders([
            'User-Agent' => 'Bayt Al Hikmah/1.0 (+https://bayt-al-hikmah.test)',
            'Accept' => 'text/html',
        ])->timeout(60)->retry(2, 1000)->get($url);

        if (! $response->successful()) {
            $this->error("The author index responded with HTTP {$response->status()}.");

            return self::FAILURE;
        }

        $authors = ShamelaAuthors::parse($response->body());

        if ($authors === []) {
            $this->error('No authors were found on the page.');

            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            $removed = Author::query()->where('source', ShamelaAuthors::SOURCE)->delete();
            $this->line("Removed {$removed} previously imported authors.");
        }

        $now = now();

        Collection::make($authors)
            ->chunk(500)
            ->each(function (Collection $chunk) use ($now) {
                Author::query()->upsert(
                    $chunk->map(fn (array $author) => [
                        'source' => ShamelaAuthors::SOURCE,
                        'source_id' => $author['source_id'],
                        'display_name' => $author['display_name'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all(),
                    ['source', 'source_id'],
                    ['display_name', 'updated_at']
                );
            });

        $this->info('Imported '.count($authors).' authors from '.ShamelaAuthors::SOURCE.'.');

        return self::SUCCESS;
    }
}
