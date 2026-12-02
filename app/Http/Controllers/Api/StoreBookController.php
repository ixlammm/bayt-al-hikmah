<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Author;
use App\Models\Book;
use App\Models\BookImage;
use App\Models\Category;
use App\Models\Library;
use App\Models\NavItem;
use App\Support\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The signed-in seller's catalogue: books inside the library owned by their
 * Firebase account. Every query is scoped to that library.
 */
class StoreBookController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $library = $this->library($request);
        if (! $library) {
            return $this->noStore();
        }

        $books = $library->books()
            ->with(['category', 'authors', 'images'])
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'books' => $books->map(fn (Book $book) => $this->payload($book))->all(),
        ]);
    }

    public function meta(): JsonResponse
    {
        $sections = NavItem::query()
            ->visible()
            ->ordered()
            ->with(['category', 'groups.links.category'])
            ->get()
            ->map(function (NavItem $item) {
                $groups = $item->groups
                    ->map(function ($group) {
                        $categories = $group->links
                            ->map(fn ($link) => $link->category)
                            ->filter()
                            ->unique('id')
                            ->values();

                        return [
                            'id' => $group->id,
                            'title' => $group->title,
                            'categories' => $categories
                                ->map(fn (Category $category) => [
                                    'id' => $category->id,
                                    'name' => $category->name,
                                    'slug' => $category->slug,
                                ])
                                ->all(),
                        ];
                    })
                    ->filter(fn (array $group) => $group['categories'] !== [])
                    ->values();

                $direct = $item->category ? [[
                    'id' => $item->category->id,
                    'name' => $item->category->name,
                    'slug' => $item->category->slug,
                ]] : [];

                if ($groups->isEmpty() && $direct === []) {
                    return null;
                }

                return [
                    'id' => $item->id,
                    'label' => $item->label,
                    'groups' => $groups->all(),
                    'categories' => $direct,
                ];
            })
            ->filter()
            ->values();

        return response()->json([
            'category_sections' => $sections,
            'paper_qualities' => config('catalogue.paper_qualities'),
        ]);
    }

    public function authors(Request $request): JsonResponse
    {
        $library = $this->library($request);
        if (! $library) {
            return $this->noStore();
        }

        $query = trim((string) $request->query('q', ''));
        if (mb_strlen($query) < 2) {
            return response()->json(['authors' => []]);
        }

        $authors = Author::query()
            ->where('display_name', 'like', '%'.addcslashes($query, '%_\\').'%')
            ->orderBy('display_name')
            ->limit(10)
            ->get(['id', 'display_name']);

        return response()->json([
            'authors' => $authors
                ->map(fn (Author $author) => [
                    'id' => $author->id,
                    'name' => $author->display_name,
                ])
                ->all(),
        ]);
    }

    public function show(Request $request, Book $book): JsonResponse
    {
        $library = $this->library($request);
        if (! $library) {
            return $this->noStore();
        }

        abort_unless($book->library_id === $library->id, 404);

        $book->load(['category', 'authors', 'images']);

        return response()->json(['book' => $this->payload($book)]);
    }

    public function store(Request $request): JsonResponse
    {
        $library = $this->library($request);
        if (! $library) {
            return $this->noStore();
        }

        $data = $this->validated($request);
        $requested = $data['status'] ?? Book::STATUS_PUBLISHED;
        $status = ! $library->is_trusted && $requested === Book::STATUS_PUBLISHED
            ? Book::STATUS_UNDER_REVIEW
            : $requested;

        $book = DB::transaction(function () use ($request, $data, $library, $status) {
            $book = $library->books()->create(array_merge($this->attributes($data), [
                'status' => $status,
                'review_message' => null,
                'reviewed_at' => null,
            ]));

            $this->syncAuthors($book, $data['authors'] ?? []);
            $this->storeImages($book, $request);

            return $book;
        });

        $book->load(['category', 'authors', 'images']);

        return response()->json(['book' => $this->payload($book)], 201);
    }

    public function update(Request $request, Book $book): JsonResponse
    {
        $library = $this->library($request);
        if (! $library) {
            return $this->noStore();
        }

        abort_unless($book->library_id === $library->id, 404);

        $data = $this->validated($request);
        $requested = $data['status'] ?? $book->status;
        $status = ! $library->is_trusted && $requested === Book::STATUS_PUBLISHED
            ? Book::STATUS_UNDER_REVIEW
            : $requested;

        DB::transaction(function () use ($request, $data, $book, $status) {
            $book->update(array_merge($this->attributes($data), [
                'status' => $status,
                'review_message' => null,
                'reviewed_at' => null,
            ]));

            $this->syncAuthors($book, $data['authors'] ?? []);
            $this->removeImages($book, $request);
            $this->storeImages($book, $request);
        });

        $book->load(['category', 'authors', 'images']);

        return response()->json(['book' => $this->payload($book)]);
    }

    /** Switches a book between a private draft and publishing (which may need review). */
    public function status(Request $request, Book $book): JsonResponse
    {
        $library = $this->library($request);
        if (! $library) {
            return $this->noStore();
        }

        abort_unless($book->library_id === $library->id, 404);

        $data = $request->validate([
            'status' => ['required', Rule::in([Book::STATUS_DRAFT, Book::STATUS_PUBLISHED])],
        ]);

        if ($data['status'] === Book::STATUS_DRAFT) {
            $book->update(['status' => Book::STATUS_DRAFT]);
        } elseif ($library->is_trusted || $book->status === Book::STATUS_PUBLISHED) {
            $book->update([
                'status' => Book::STATUS_PUBLISHED,
                'review_message' => null,
                'reviewed_at' => null,
            ]);
        } else {
            $book->update([
                'status' => Book::STATUS_UNDER_REVIEW,
                'review_message' => null,
                'reviewed_at' => null,
            ]);
        }

        $book->load(['category', 'authors', 'images']);

        return response()->json(['book' => $this->payload($book)]);
    }

    public function destroy(Request $request, Book $book): JsonResponse
    {
        $library = $this->library($request);
        if (! $library) {
            return $this->noStore();
        }

        abort_unless($book->library_id === $library->id, 404);

        $book->load('images');
        $book->images->each(fn (BookImage $image) => Media::delete($image->path));
        $book->delete();

        return response()->json(status: 204);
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
        ], 403);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'authors' => ['nullable', 'array', 'max:20'],
            'authors.*' => ['nullable', 'string', 'max:255'],
            'volumes_count' => ['required', 'integer', 'min:1', 'max:100'],
            'paper_quality' => ['nullable', 'string', 'max:100', Rule::in(config('catalogue.paper_qualities'))],
            'verifier' => ['nullable', 'string', 'max:150'],
            'details' => ['nullable', 'string', 'max:20000'],
            'status' => ['nullable', Rule::in([Book::STATUS_DRAFT, Book::STATUS_PUBLISHED])],
            'images' => ['nullable', 'array', 'max:5'],
            'images.*' => ['image', 'max:4096'],
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['integer'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'title' => trim($data['title']),
            'category_id' => (int) $data['category_id'],
            'volumes_count' => (int) $data['volumes_count'],
            'paper_quality' => $data['paper_quality'] ?? null,
            'verifier' => $data['verifier'] ?? null,
            'details' => $data['details'] ?? null,
        ];
    }

    /**
     * @param  array<int, string|null>  $names
     */
    private function syncAuthors(Book $book, array $names): void
    {
        $book->authors()->delete();

        $names = collect($names)
            ->map(fn ($name) => trim((string) preg_replace('/\s+/u', ' ', (string) $name)))
            ->filter()
            ->unique()
            ->values();

        $authors = Author::query()
            ->whereIn('display_name', $names)
            ->get()
            ->groupBy('display_name')
            ->map(fn ($group) => $group->firstWhere('source', '!=', null) ?? $group->first());

        $names->each(function (string $name, int $position) use ($book, $authors) {
            $book->authors()->create([
                'author_id' => $authors->get($name)?->id,
                'name' => $name,
                'position' => $position,
            ]);
        });
    }

    private function removeImages(Book $book, Request $request): void
    {
        $ids = collect($request->input('remove_images', []))->map(fn ($id) => (int) $id);

        if ($ids->isEmpty()) {
            return;
        }

        $book->images()
            ->whereIn('id', $ids)
            ->get()
            ->each(function (BookImage $image) {
                Media::delete($image->path);
                $image->delete();
            });
    }

    private function storeImages(Book $book, Request $request): void
    {
        $files = $request->file('images', []);

        if ($files === []) {
            return;
        }

        $position = (int) $book->images()->max('position');

        foreach ($files as $file) {
            $book->images()->create([
                'path' => $file->store('books', 'public'),
                'position' => ++$position,
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function payload(Book $book): array
    {
        return [
            'id' => $book->id,
            'title' => $book->title,
            'category' => $book->category ? [
                'id' => $book->category->id,
                'name' => $book->category->name,
                'slug' => $book->category->slug,
            ] : null,
            'authors' => $book->authors->pluck('name')->all(),
            'volumes_count' => $book->volumes_count,
            'paper_quality' => $book->paper_quality,
            'verifier' => $book->verifier,
            'details' => $book->details,
            'status' => $book->status,
            'review_message' => $book->review_message,
            'reviewed_at' => $book->reviewed_at?->toIso8601String(),
            'cover' => Media::url($book->images->first()?->path),
            'images' => $book->images
                ->map(fn (BookImage $image) => [
                    'id' => $image->id,
                    'url' => Media::url($image->path),
                ])
                ->all(),
            'created_at' => $book->created_at?->toIso8601String(),
        ];
    }
}
