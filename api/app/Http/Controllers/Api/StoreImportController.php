<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessTelegramImport;
use App\Models\Author;
use App\Models\Book;
use App\Models\Library;
use App\Models\TelegramImport;
use App\Models\TelegramImportBook;
use App\Services\Covers\CoverNormalizer;
use App\Support\BookPresenter;
use App\Support\Media;
use App\Support\Telegram\ChannelName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * A store owner's Telegram imports. Everything is scoped to the library
 * owned by the Firebase account; the actual scraping and AI work happens in
 * ProcessTelegramImport.
 */
class StoreImportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $library = $this->library($request);

        if (! $library) {
            return $this->noStore();
        }

        $imports = $library->telegramImports()
            ->withCount([
                'candidates as imported_count' => fn ($query) => $query->where('status', TelegramImportBook::STATUS_IMPORTED),
            ])
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (TelegramImport $import) => $this->summary($import));

        return response()->json([
            'imports' => $imports->all(),
            'points_balance' => $library->points_balance,
            'telegram_book_cost' => (int) config('points.telegram_book', 25),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $library = $this->library($request);

        if (! $library) {
            return $this->noStore();
        }

        $data = $request->validate([
            'channel' => ['required', 'string', 'max:200'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('telegram.max_books_per_import', 50)],
        ]);

        $channel = ChannelName::normalize($data['channel']);

        if ($channel === null) {
            return $this->error('Enter a public Telegram channel username or link.', 'invalid_channel', 422);
        }

        if ($library->telegramImports()->whereIn('status', TelegramImport::RUNNING_STATUSES)->exists()) {
            return $this->error('Another import is already running. Wait for it to finish.', 'import_running', 409);
        }

        $cost = max(1, (int) config('points.telegram_book', 25));

        if ($library->points_balance < $cost) {
            return $this->error('This store does not have enough points for another import.', 'no_points', 402);
        }

        $rateKey = 'telegram-import:'.$library->id;

        if (RateLimiter::tooManyAttempts($rateKey, 6)) {
            return $this->error('Too many imports. Try again later.', 'too_many_imports', 429);
        }

        RateLimiter::hit($rateKey, 3600);

        $import = $library->telegramImports()->create([
            'channel' => $channel,
            'status' => TelegramImport::STATUS_QUEUED,
            'requested_limit' => (int) ($data['limit'] ?? config('telegram.books_per_import', 30)),
        ]);

        ProcessTelegramImport::dispatch($import->id);

        $import->loadCount('candidates');
        $library->refresh();

        return response()->json([
            'import' => $this->payload($import),
            'points_balance' => $library->points_balance,
        ], 202);
    }

    public function show(Request $request, TelegramImport $import): JsonResponse
    {
        $library = $this->library($request);

        if (! $library) {
            return $this->noStore();
        }

        abort_unless($import->library_id === $library->id, 404);

        $import->load(['candidates.category', 'candidates.book']);

        return response()->json([
            'import' => $this->payload($import),
            'points_balance' => $library->refresh()->points_balance,
            'telegram_book_cost' => (int) config('points.telegram_book', 25),
        ]);
    }

    public function confirm(
        Request $request,
        TelegramImport $import,
        BookPresenter $presenter,
        CoverNormalizer $normalizer
    ): JsonResponse {
        $library = $this->library($request);

        if (! $library) {
            return $this->noStore();
        }

        abort_unless($import->library_id === $library->id, 404);

        $data = $request->validate([
            'books' => ['required', 'array', 'min:1', 'max:50'],
            'books.*.id' => ['required', 'integer'],
            'books.*.title' => ['required', 'string', 'max:200'],
            'books.*.category_id' => ['required', 'integer', 'exists:categories,id'],
            'books.*.authors' => ['nullable', 'array', 'max:20'],
            'books.*.authors.*.name' => ['nullable', 'string', 'max:255'],
            'books.*.authors.*.author_id' => ['nullable', 'integer', 'exists:authors,id'],
            'books.*.volumes_count' => ['required', 'integer', 'min:1', 'max:100'],
            'books.*.paper_quality' => ['nullable', 'string', 'max:100', Rule::in(config('catalogue.paper_qualities'))],
            'books.*.verifier' => ['nullable', 'string', 'max:150'],
            'books.*.publisher' => ['nullable', 'string', 'max:150'],
            'books.*.price' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'books.*.details' => ['nullable', 'string', 'max:20000'],
        ]);

        $created = DB::transaction(function () use ($import, $data, $library) {
            /** @var TelegramImport $locked */
            $locked = TelegramImport::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === TelegramImport::STATUS_COMPLETED) {
                return $locked->candidates()
                    ->where('status', TelegramImportBook::STATUS_IMPORTED)
                    ->with(['book.category', 'book.authors', 'book.images'])
                    ->get()
                    ->pluck('book')
                    ->filter()
                    ->values();
            }

            if (! in_array($locked->status, [TelegramImport::STATUS_REVIEW], true)) {
                abort(422, 'This import is not ready to confirm.');
            }

            $ids = collect($data['books'])->pluck('id')->map(fn ($id) => (int) $id);
            $candidates = $locked->candidates()->whereIn('id', $ids)->get()->keyBy('id');

            if ($candidates->count() !== $ids->unique()->count()) {
                abort(422, 'One of the selected books is no longer available.');
            }

            $books = collect();

            foreach ($data['books'] as $row) {
                /** @var TelegramImportBook $candidate */
                $candidate = $candidates->get((int) $row['id']);

                if (! $candidate || $candidate->status !== TelegramImportBook::STATUS_EXTRACTED) {
                    abort(422, 'One of the selected books is no longer available.');
                }

                $book = $library->books()->create([
                    'category_id' => (int) $row['category_id'],
                    'title' => trim($row['title']),
                    'volumes_count' => (int) $row['volumes_count'],
                    'paper_quality' => $row['paper_quality'] ?? null,
                    'verifier' => $row['verifier'] ?? null,
                    'publisher' => $row['publisher'] ?? null,
                    'price' => array_key_exists('price', $row)
                        ? (isset($row['price']) ? (int) $row['price'] : null)
                        : $candidate->price,
                    'details' => $row['details'] ?? null,
                    'status' => Book::STATUS_DRAFT,
                    'review_message' => null,
                    'reviewed_at' => null,
                    'source' => 'telegram',
                    'source_id' => $locked->channel.':'.$candidate->message_id.':'.$candidate->book_index,
                    'source_url' => $candidate->message_url,
                ]);

                $this->syncAuthors($book, $row['authors'] ?? []);
                $candidate->update([
                    'status' => TelegramImportBook::STATUS_IMPORTED,
                    'book_id' => $book->id,
                ]);

                $books->push($book);
            }

            $locked->candidates()
                ->where('status', TelegramImportBook::STATUS_EXTRACTED)
                ->update(['status' => TelegramImportBook::STATUS_SKIPPED]);

            $locked->update([
                'status' => TelegramImport::STATUS_COMPLETED,
                'finished_at' => now(),
            ]);

            return $books;
        });

        $createdCandidates = $import->candidates()
            ->whereIn('book_id', $created->pluck('id'))
            ->get()
            ->keyBy('book_id');

        $pendingCovers = [];

        foreach ($created as $book) {
            /** @var TelegramImportBook|null $candidate */
            $candidate = $createdCandidates->get($book->id);
            $source = $candidate?->cover_path;

            if (! $candidate || ! is_string($source) || $source === '') {
                continue;
            }

            if (! Storage::disk('public')->exists($source)) {
                continue;
            }

            $bytes = Storage::disk('public')->get($source);

            if (! is_string($bytes) || $bytes === '') {
                continue;
            }

            $pendingCovers[$book->id] = [
                'candidate' => $candidate,
                'source' => $source,
                'bytes' => $bytes,
            ];
        }

        $normalizedCovers = [];

        if ($pendingCovers !== []) {
            try {
                $normalizedCovers = $normalizer->normalizeMany(
                    array_map(fn (array $item) => $item['bytes'], $pendingCovers)
                );
            } catch (Throwable) {
                $normalizedCovers = [];
            }
        }

        foreach ($created as $book) {
            if (isset($pendingCovers[$book->id])) {
                $pending = $pendingCovers[$book->id];
                $this->attachCover(
                    $book,
                    $pending['candidate'],
                    $pending['source'],
                    $normalizedCovers[$book->id] ?? null
                );
            }

            $book->load(['category', 'authors', 'images']);
        }

        // Covers of candidates the owner skipped are no longer needed.
        Storage::disk('public')->deleteDirectory('imports/'.$import->id);

        return response()->json([
            'books' => $created->map(fn (Book $book) => $presenter->payload($book))->values()->all(),
            'import' => $this->payload($import->refresh()->load(['candidates.category', 'candidates.book'])),
            'points_balance' => $library->refresh()->points_balance,
        ]);
    }

    public function cancel(Request $request, TelegramImport $import): JsonResponse
    {
        $library = $this->library($request);

        if (! $library) {
            return $this->noStore();
        }

        abort_unless($import->library_id === $library->id, 404);

        if ($import->status === TelegramImport::STATUS_QUEUED) {
            $import->update([
                'status' => TelegramImport::STATUS_CANCELLED,
                'finished_at' => now(),
            ]);

            return response()->json(status: 204);
        }

        if ($import->status === TelegramImport::STATUS_CANCELLED) {
            return response()->json(status: 204);
        }

        return $this->error(
            'This import already read books, so it cannot be cancelled. You can still discard them in the preview.',
            'import_already_read',
            422,
        );
    }

    private function library(Request $request): ?Library
    {
        $uid = $request->attributes->get('firebase_uid');

        if (! is_string($uid) || $uid === '') {
            return null;
        }

        return Library::query()->where('firebase_uid', $uid)->first();
    }

    private function noStore(): JsonResponse
    {
        return response()->json([
            'message' => 'No store is linked to this account.',
            'code' => 'no_store',
        ], 403);
    }

    private function error(string $message, string $code, int $status): JsonResponse
    {
        return response()->json(['message' => $message, 'code' => $code], $status);
    }

    /** @param  array<int, array<string, mixed>>  $authors */
    private function syncAuthors(Book $book, array $authors): void
    {
        $position = 0;

        foreach ($authors as $line) {
            if (! is_array($line)) {
                continue;
            }

            $authorId = isset($line['author_id']) ? (int) $line['author_id'] : null;
            $name = trim((string) ($line['name'] ?? ''));
            $author = $authorId ? Author::query()->find($authorId) : null;

            if ($author && $name === '') {
                $name = $author->display_name;
            }

            if ($name === '' && ! $author) {
                continue;
            }

            $book->authors()->create([
                'author_id' => $author?->id,
                'name' => $name,
                'position' => $position++,
            ]);
        }
    }

    /** @param array{bytes: string, extension: string}|null $normalized */
    private function attachCover(
        Book $book,
        TelegramImportBook $candidate,
        string $source,
        ?array $normalized
    ): void {
        $directory = "books/{$book->id}";
        Storage::disk('public')->makeDirectory($directory);
        $target = null;

        if ($normalized !== null) {
            $target = "{$directory}/cover.{$normalized['extension']}";

            if (! Storage::disk('public')->put($target, $normalized['bytes'])) {
                $target = null;
            } elseif ($source !== $target) {
                Storage::disk('public')->delete($source);
            }
        }

        if ($target === null) {
            $extension = pathinfo($source, PATHINFO_EXTENSION) ?: 'jpg';
            $target = "{$directory}/cover.{$extension}";

            if (! Storage::disk('public')->move($source, $target)) {
                return;
            }
        }

        $book->images()->create([
            'path' => $target,
            'position' => 0,
        ]);

        $candidate->update(['cover_path' => null]);
    }

    /** @return array<string, mixed> */
    private function summary(TelegramImport $import): array
    {
        return [
            'id' => $import->id,
            'channel' => $import->channel,
            'status' => $import->status,
            'requested_limit' => $import->requested_limit,
            'posts_scanned' => $import->posts_scanned,
            'books_found' => $import->books_found,
            'imported_count' => (int) ($import->imported_count ?? 0),
            'points_spent' => $import->points_spent,
            'failed_posts' => $import->failed_posts,
            'limit_reached' => $import->limit_reached,
            'error' => $import->error,
            'created_at' => $import->created_at?->toIso8601String(),
            'started_at' => $import->started_at?->toIso8601String(),
            'finished_at' => $import->finished_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function payload(TelegramImport $import): array
    {
        return array_merge($this->summary($import), [
            'candidates' => $import->candidates
                ->map(fn (TelegramImportBook $candidate) => $this->candidate($candidate))
                ->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private function candidate(TelegramImportBook $candidate): array
    {
        return [
            'id' => $candidate->id,
            'message_id' => $candidate->message_id,
            'book_index' => $candidate->book_index,
            'message_url' => $candidate->message_url,
            'posted_at' => $candidate->posted_at?->toIso8601String(),
            'source_text' => $candidate->source_text,
            'title' => $candidate->title,
            'authors' => $candidate->author_matches ?? [],
            'verifier' => $candidate->verifier,
            'volumes_count' => $candidate->volumes_count,
            'paper_quality' => $candidate->paper_quality,
            'publisher' => $candidate->publisher,
            'price' => $candidate->price,
            'details' => $candidate->details,
            'category' => $candidate->category ? [
                'id' => $candidate->category->id,
                'name' => $candidate->category->name,
                'slug' => $candidate->category->slug,
            ] : null,
            'cover' => Media::url($candidate->cover_path),
            'source_match' => $candidate->source_match,
            'status' => $candidate->status,
            'book_id' => $candidate->book_id,
        ];
    }
}
