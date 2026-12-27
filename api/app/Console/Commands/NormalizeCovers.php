<?php

namespace App\Console\Commands;

use App\Models\Book;
use App\Models\BookImage;
use App\Services\Covers\CoverNormalizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

class NormalizeCovers extends Command
{
    protected $signature = 'covers:normalize
        {--source= : Only normalize books with this source (e.g. telegram)}
        {--book= : Normalize the cover of one book id}
        {--dry-run : Report covers that would be normalized without writing files}';

    protected $description = 'Normalize brightness and uneven lighting on stored book covers';

    public function handle(CoverNormalizer $normalizer): int
    {
        if (! config('covers.normalizer_enabled', false)) {
            $this->warn('Cover normalization is disabled. Set COVER_NORMALIZE_ENABLED=true to enable it.');

            return self::SUCCESS;
        }

        $query = Book::query()->with('images');

        $bookOption = $this->option('book');

        if ($bookOption !== null && $bookOption !== '') {
            if (! ctype_digit((string) $bookOption)) {
                $this->error('The --book option must be a numeric book id.');

                return self::FAILURE;
            }

            $query->whereKey((int) $bookOption);
        }

        $source = $this->option('source');

        if (is_string($source) && $source !== '') {
            $query->where('source', $source);
        }

        $pending = [];

        foreach ($query->orderBy('id')->get() as $book) {
            /** @var BookImage|null $image */
            $image = $book->images->first();

            if (! $image || ! is_string($image->path) || $image->path === '') {
                continue;
            }

            if (! Storage::disk('public')->exists($image->path)) {
                continue;
            }

            $bytes = Storage::disk('public')->get($image->path);

            if (! is_string($bytes) || $bytes === '' || @getimagesizefromstring($bytes) === false) {
                continue;
            }

            $pending[$book->id] = [
                'book' => $book,
                'image' => $image,
                'path' => $image->path,
                'bytes' => $bytes,
            ];
        }

        if ($pending === []) {
            $this->info('No covers found to normalize.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $normalized = [];

        if (! $dryRun) {
            try {
                $normalized = $normalizer->normalizeMany(
                    array_map(fn (array $item) => $item['bytes'], $pending)
                );
            } catch (Throwable) {
                $normalized = [];
            }
        }

        $processed = 0;
        $failed = 0;

        foreach ($pending as $bookId => $item) {
            if ($dryRun) {
                $this->line("Book #{$bookId}: would normalize {$item['path']}");
                $processed++;

                continue;
            }

            $result = $normalized[$bookId] ?? null;

            if ($result === null) {
                $failed++;
                $this->warn("Book #{$bookId}: normalization unavailable, kept the original cover.");

                continue;
            }

            $base = preg_replace('/\.[^.]+$/', '', $item['path']) ?: $item['path'];
            $newPath = $base.'.'.$result['extension'];

            if (! Storage::disk('public')->put($newPath, $result['bytes'])) {
                $failed++;
                $this->warn("Book #{$bookId}: could not save the normalized cover.");

                continue;
            }

            if ($newPath !== $item['path']) {
                Storage::disk('public')->delete($item['path']);
                $item['image']->update(['path' => $newPath]);
            } else {
                $item['book']->refreshCoverBlur();
            }

            $processed++;
        }

        if ($dryRun) {
            $this->info("Would normalize {$processed} cover(s).");

            return self::SUCCESS;
        }

        $this->info("Normalized {$processed} cover(s).");

        if ($failed > 0) {
            $this->warn("{$failed} cover(s) could not be normalized.");
        }

        return $processed === 0 && $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
