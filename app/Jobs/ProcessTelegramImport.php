<?php

namespace App\Jobs;

use App\Enums\PointReason;
use App\Exceptions\InsufficientPoints;
use App\Exceptions\TelegramScraperException;
use App\Models\Book;
use App\Models\TelegramImport;
use App\Models\TelegramImportBook;
use App\Services\Covers\StoreCoverFinder;
use App\Services\PointLedger;
use App\Services\Telegram\AuthorMatcher;
use App\Services\Telegram\BookExtractor;
use App\Services\Telegram\CoverDownloader;
use App\Services\Telegram\TelegramScraper;
use App\Support\Telegram\PostSanitizer;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * One Telegram import: scrape, sanitize, extract, verify authors, charge per
 * extracted book, and leave the candidates for the owner to review.
 */
class ProcessTelegramImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 300;

    public int $backoff = 30;

    public function __construct(public readonly int $importId) {}

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('telegram-import-'.$this->importId))->expireAfter(600)->dontRelease(),
        ];
    }

    public function handle(
        TelegramScraper $scraper,
        PostSanitizer $sanitizer,
        BookExtractor $extractor,
        AuthorMatcher $matcher,
        PointLedger $ledger,
        CoverDownloader $covers,
        StoreCoverFinder $storeCovers,
    ): void {
        $import = TelegramImport::query()->with('library')->find($this->importId);

        if (! $import || $import->status !== TelegramImport::STATUS_QUEUED) {
            return;
        }

        $import->update([
            'status' => TelegramImport::STATUS_SCRAPING,
            'started_at' => now(),
            'error' => null,
        ]);

        $cost = max(1, (int) config('points.telegram_book', 25));
        $capacity = intdiv((int) $import->library->points_balance, $cost);

        if ($capacity <= 0) {
            $this->stop($import, 'This store does not have enough points for another import.');

            return;
        }

        $requestedBooks = max(1, (int) $import->requested_limit);
        $targetBooks = min($requestedBooks, $capacity);
        $batchSize = max(1, (int) config('telegram.scrape_batch', 20));
        $maxPostsScanned = max(1, (int) config('telegram.max_posts_scanned_per_import', 200));

        $created = 0;
        $failed = 0;
        $pointsStopped = false;
        $bookIndexes = [];
        $createdItems = [];
        $authorTargets = [];
        $questions = [];
        $currentPosts = [];

        // Candidates are persisted as soon as their extraction batch arrives,
        // so the review page can show and edit them while the rest of the
        // import is still running.
        $processExtractedBooks = function (array $batchBooks) use (
            &$created,
            &$failed,
            &$pointsStopped,
            &$bookIndexes,
            &$createdItems,
            &$authorTargets,
            &$questions,
            &$currentPosts,
            $targetBooks,
            $cost,
            $import,
            $ledger,
        ): void {
            foreach ($batchBooks as $messageId => $items) {
                $messageId = (int) $messageId;

                foreach ($items as $book) {
                    if ($created >= $targetBooks) {
                        return;
                    }

                    $bookIndex = $bookIndexes[$messageId] ?? 0;
                    $bookIndexes[$messageId] = $bookIndex + 1;
                    $post = $this->postFor($currentPosts, $messageId);
                    $authorNames = is_array($book['authors'] ?? null) ? $book['authors'] : [];
                    $pendingAuthors = array_map(fn (string $name) => [
                        'name' => $name,
                        'status' => 'unmatched',
                        'matched' => null,
                        'candidates' => [],
                    ], $authorNames);

                    try {
                        $candidate = DB::transaction(function () use ($import, $post, $book, $pendingAuthors, $cost, $ledger, $bookIndex) {
                            $candidate = TelegramImportBook::query()->create([
                                'telegram_import_id' => $import->id,
                                'library_id' => $import->library_id,
                                'channel' => $import->channel,
                                'message_id' => $post['id'],
                                'book_index' => $bookIndex,
                                'message_url' => $post['url'] ?: null,
                                'posted_at' => $post['date'] ? Carbon::parse($post['date']) : null,
                                'source_text' => $post['text'],
                                'title' => $book['title'],
                                'volumes_count' => $book['volumes_count'],
                                'paper_quality' => $book['paper_quality'],
                                'verifier' => $book['verifier'],
                                'publisher' => $book['publisher'],
                                'price' => $book['price'] ?? null,
                                'details' => $book['details'],
                                'category_id' => $book['category_id'],
                                'author_matches' => $pendingAuthors,
                                'status' => TelegramImportBook::STATUS_EXTRACTED,
                            ]);

                            $ledger->spend(
                                $import->library,
                                $cost,
                                PointReason::TelegramExtract,
                                'telegram_import_book',
                                $candidate->id,
                                'Telegram import: '.$import->channel,
                            );

                            return $candidate;
                        });
                    } catch (InsufficientPoints) {
                        $pointsStopped = true;

                        return;
                    } catch (Throwable) {
                        $failed++;

                        continue;
                    }

                    $created++;
                    $import->increment('points_spent', $cost);
                    $import->increment('books_found');
                    $createdItems[] = [
                        'candidate' => $candidate,
                        'media' => is_array($post['media'] ?? null) ? $post['media'] : [],
                    ];
                    $authorTargets[] = [
                        'candidate' => $candidate,
                        'names' => $authorNames,
                    ];

                    foreach ($authorNames as $name) {
                        $questions[] = ['name' => $name, 'title' => $book['title']];
                    }
                }
            }
        };

        $before = null;
        $fetchedRaw = 0;
        $exhausted = false;
        $scanLimited = false;
        $seenPostIds = [];
        $firstPage = true;
        $fetchError = false;

        while ($created < $targetBooks && $fetchedRaw < $maxPostsScanned) {
            try {
                $page = $scraper->fetchPage($import->channel, $batchSize, $before);
            } catch (TelegramScraperException $exception) {
                if ($firstPage && $created === 0) {
                    $this->stop($import, $exception->getMessage());

                    return;
                }

                $fetchError = true;
                break;
            }

            if ($firstPage) {
                $import->update(['status' => TelegramImport::STATUS_EXTRACTING]);
                $firstPage = false;
            }

            $rawCount = count($page['posts']);
            $fetchedRaw += $rawCount;
            $posts = $this->preparePosts($import, $page['posts'], $sanitizer);
            $posts = array_values(array_filter($posts, function (array $post) use (&$seenPostIds): bool {
                $id = (int) ($post['id'] ?? 0);

                if ($id <= 0 || isset($seenPostIds[$id])) {
                    return false;
                }

                $seenPostIds[$id] = true;

                return true;
            }));

            if ($posts !== []) {
                $import->increment('posts_scanned', count($posts));
                $currentPosts = $posts;

                try {
                    $extracted = $extractor->extract($posts, $processExtractedBooks);
                    $failed += count($extracted['failed']);
                } catch (Throwable $exception) {
                    if ($created === 0) {
                        $this->stop($import, 'The posts could not be read right now.');
                        report($exception);

                        return;
                    }

                    $failed += count($posts);
                    $fetchError = true;
                    break;
                }
            }

            if ($created >= $targetBooks) {
                break;
            }

            if (! $page['has_more']) {
                $exhausted = true;
                break;
            }

            $nextBefore = $page['next_before'];

            if ($nextBefore === null || ($before !== null && $nextBefore >= $before)) {
                $exhausted = true;
                break;
            }

            $before = $nextBefore;

            if ($fetchedRaw >= $maxPostsScanned) {
                $scanLimited = true;
                break;
            }
        }

        if ($created < $targetBooks && $fetchedRaw >= $maxPostsScanned && ! $exhausted && ! $fetchError) {
            $scanLimited = true;
        }

        if ($authorTargets !== [] && $questions !== []) {
            $matches = $matcher->matchMany($questions);
            $matchPosition = 0;

            foreach ($authorTargets as $target) {
                $authorMatches = [];

                foreach ($target['names'] as $name) {
                    $authorMatches[] = $matches[$matchPosition++] ?? [
                        'name' => $name,
                        'status' => 'unmatched',
                        'matched' => null,
                        'candidates' => [],
                    ];
                }

                $target['candidate']->update(['author_matches' => $authorMatches]);
            }
        }

        // Cover downloads and store matching are network-heavy: run them in
        // parallel in batches instead of one book at a time, updating each
        // candidate as soon as its batch finishes.
        if ($createdItems !== []) {
            $coverPaths = $covers->downloadMany($import, $createdItems);
            $withCover = [];

            foreach ($createdItems as $item) {
                $candidate = $item['candidate'];
                $path = $coverPaths[(int) $candidate->id] ?? null;

                if ($path === null) {
                    continue;
                }

                $candidate->update(['cover_path' => $path]);
                $withCover[] = $candidate;
            }

            if ($withCover !== []) {
                $candidatesById = [];

                foreach ($withCover as $candidate) {
                    $candidatesById[(int) $candidate->id] = $candidate;
                }

                $storeCovers->findMany($import, $withCover, function (array $found) use ($candidatesById): void {
                    foreach ($found as $candidateId => $matched) {
                        $candidate = $candidatesById[(int) $candidateId] ?? null;

                        if ($candidate === null) {
                            continue;
                        }

                        $telegramCover = $candidate->cover_path;
                        $candidate->update([
                            'cover_path' => $matched['path'],
                            'source_match' => $matched['match'],
                        ]);

                        if (is_string($telegramCover) && $telegramCover !== '' && $telegramCover !== $matched['path']) {
                            Storage::disk('public')->delete($telegramCover);
                        }
                    }
                });
            }
        }

        $limitReached = $pointsStopped || ($capacity < $requestedBooks && $created >= $capacity);

        $import->refresh();
        $import->update(['failed_posts' => $failed, 'limit_reached' => $limitReached]);

        if ($created === 0 && $failed > 0) {
            $this->stop($import, 'The posts could not be read. No points were spent.');

            return;
        }

        $note = null;

        if ($failed > 0) {
            $note = $failed.' post'.($failed === 1 ? '' : 's').' could not be read.';
        }

        if ($limitReached) {
            $note = trim(($note ? $note.' ' : '').'The points balance stopped the import early.');
        }

        if ($exhausted && $created < $requestedBooks && ! $limitReached) {
            $note = trim(($note ? $note.' ' : '').'Only '.$created.' of '.$requestedBooks.' requested books were found in this channel.');
        }

        if ($scanLimited && $created < $targetBooks) {
            $note = trim(($note ? $note.' ' : '').'Stopped after reading '.$maxPostsScanned.' posts.');
        }

        if ($fetchError && $created < $requestedBooks) {
            $note = trim(($note ? $note.' ' : '').'The channel could not be read further.');
        }

        if ($created === 0 && $note === null) {
            $note = 'No new book posts were found in that channel.';
        }

        $this->finish($import, $created, $failed, $limitReached, $note);

        Log::info('telegram import finished', [
            'import_id' => $import->id,
            'posts' => $import->posts_scanned,
            'books' => $created,
            'failed_posts' => $failed,
        ]);
    }

    /** @var array<int, int> */
    private array $nextBookIndex = [];

    /**
     * @param  list<array{id: int, channel: string, url: string, date: ?string, text: string, media: array<int, array<string, mixed>>}>  $posts
     * @return list<array{id: int, channel: string, url: string, date: ?string, text: string, media: array<int, array<string, mixed>>}>
     */
    private function preparePosts(TelegramImport $import, array $posts, PostSanitizer $sanitizer): array
    {
        $seenMessages = TelegramImportBook::query()
            ->where('library_id', $import->library_id)
            ->where('channel', $import->channel)
            ->pluck('message_id')
            ->all();

        $seenSources = Book::query()
            ->where('library_id', $import->library_id)
            ->where('source', 'telegram')
            ->where('source_id', 'like', $import->channel.':%')
            ->pluck('source_id')
            ->map(fn (string $source) => (int) explode(':', $source)[1])
            ->all();

        $seen = array_flip(array_merge($seenMessages, $seenSources));
        $clean = [];

        foreach ($posts as $post) {
            $id = (int) ($post['id'] ?? 0);

            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }

            $text = $sanitizer->clean((string) ($post['text'] ?? ''));

            if ($text === '') {
                continue;
            }

            $post['text'] = $text;
            $clean[] = $post;
        }

        usort($clean, function (array $a, array $b) {
            return [$b['date'] ?? '', $b['id']] <=> [$a['date'] ?? '', $a['id']];
        });

        return $clean;
    }

    /**
     * @param  array<int, list<array<string, mixed>>>  $books
     */
    private function countBooks(array $books): int
    {
        return array_sum(array_map('count', $books));
    }

    /**
     * @param  list<array{id: int, channel: string, url: string, date: ?string, text: string, media: array<int, array<string, mixed>>}>  $posts
     * @return array{id: int, channel: string, url: string, date: ?string, text: string, media: array<int, array<string, mixed>>}
     */
    private function postFor(array $posts, int $messageId): array
    {
        foreach ($posts as $post) {
            if ($post['id'] === $messageId) {
                return $post;
            }
        }

        return [
            'id' => $messageId,
            'channel' => '',
            'url' => '',
            'date' => null,
            'text' => '',
            'media' => [],
        ];
    }

    private function bookIndex(TelegramImport $import, int $messageId, mixed $candidate): int
    {
        return $this->nextBookIndex[$messageId] ?? 0;
    }

    private function finish(TelegramImport $import, int $created, int $failed, bool $limitReached, ?string $note): void
    {
        $import->update([
            'status' => $created > 0 ? TelegramImport::STATUS_REVIEW : TelegramImport::STATUS_COMPLETED,
            'error' => $note,
            'limit_reached' => $limitReached,
            'finished_at' => now(),
        ]);
    }

    private function stop(TelegramImport $import, string $message): void
    {
        $import->update([
            'status' => TelegramImport::STATUS_FAILED,
            'error' => $message,
            'finished_at' => now(),
        ]);
    }

    public function failed(Throwable $exception): void
    {
        $import = TelegramImport::query()->find($this->importId);

        if (! $import) {
            return;
        }

        $import->update([
            'status' => $import->books_found > 0
                ? TelegramImport::STATUS_REVIEW
                : TelegramImport::STATUS_FAILED,
            'error' => 'The import stopped unexpectedly.'.($import->books_found > 0 ? ' The books already read are still available.' : ''),
            'finished_at' => now(),
        ]);

        report($exception);
    }
}
