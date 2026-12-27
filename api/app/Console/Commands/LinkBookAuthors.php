<?php

namespace App\Console\Commands;

use App\Models\Author;
use App\Models\BookAuthor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LinkBookAuthors extends Command
{
    protected $signature = 'authors:link-books
        {--delete-manual : Delete the authors that have no source after linking}
        {--dry-run : Report the changes without saving them}';

    protected $description = 'Point book author lines at existing sourced authors, keeping text when no match exists';

    public function handle(): int
    {
        $aliases = config('catalogue.author_aliases', []);
        $dryRun = (bool) $this->option('dry-run');
        $linked = [];
        $unmatched = [];
        $alreadyLinked = 0;

        $rows = BookAuthor::query()
            ->with('book:id,title')
            ->orderBy('id')
            ->get();

        $apply = function () use ($rows, $aliases, $dryRun, &$linked, &$unmatched, &$alreadyLinked) {
            foreach ($rows as $line) {
                $target = $aliases[$line->name] ?? $line->name;

                $author = Author::query()
                    ->where('display_name', $target)
                    ->whereNotNull('source')
                    ->orderBy('id')
                    ->first();

                if (! $author) {
                    $unmatched[] = [
                        $line->book?->title ?? '#'.$line->book_id,
                        $line->name,
                        'No sourced author with this name',
                    ];

                    continue;
                }

                if ($line->author_id === $author->id && $line->name === $author->display_name) {
                    $alreadyLinked++;

                    continue;
                }

                $was = $line->name;

                if (! $dryRun) {
                    $line->update([
                        'author_id' => $author->id,
                        'name' => $author->display_name,
                    ]);
                }

                $linked[] = [
                    $line->book?->title ?? '#'.$line->book_id,
                    $was,
                    $author->display_name,
                    $author->source,
                ];
            }
        };

        if ($dryRun) {
            $apply();
        } else {
            DB::transaction($apply);
        }

        if ($linked !== []) {
            $this->table(['Book', 'Was', 'Linked to', 'Source'], $linked);
        }

        if ($unmatched !== []) {
            $this->warn('These author lines have no matching sourced author and stay as text:');
            $this->table(['Book', 'Typed name', 'Result'], $unmatched);
        }

        $manual = Author::query()->whereNull('source')->orderBy('display_name')->pluck('display_name');

        if ($this->option('delete-manual') && $manual->isNotEmpty()) {
            if (! $dryRun) {
                Author::query()->whereNull('source')->delete();
            }

            $this->line(($dryRun ? 'Would delete' : 'Deleted').' '.$manual->count().' manual authors:');
            $this->line('  '.$manual->implode('، '));
        }

        $this->info(sprintf(
            '%s %d author lines, %d already linked, %d left as text.',
            $dryRun ? 'Would link' : 'Linked',
            count($linked),
            $alreadyLinked,
            count($unmatched)
        ));

        if ($dryRun) {
            $this->comment('Dry run: nothing was saved.');
        }

        return self::SUCCESS;
    }
}
