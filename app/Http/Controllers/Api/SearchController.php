<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Category;
use App\Models\Library;
use App\Support\ArabicSearch;
use App\Support\LibraryPresenter;
use App\Support\Media;
use App\Support\PublicBookPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Smart storefront search across books (title, description, authors,
 * publisher, verifier, categories, store), stores and categories.
 */
class SearchController extends Controller
{
    /** Number of book suggestions returned for the top search bar. */
    private const SUGGESTION_LIMIT = 5;

    public function __invoke(
        Request $request,
        PublicBookPresenter $bookPresenter,
        LibraryPresenter $libraryPresenter
    ): JsonResponse {
        $phrase = $this->phrase($request);
        $tokens = ArabicSearch::tokens($phrase);

        if ($tokens === []) {
            return response()->json($this->emptyPayload($phrase));
        }

        $books = $this->scoredBooks($tokens, $phrase)
            ->take(24)
            ->values();

        $libraries = Library::query()
            ->withCount(['books' => fn ($query) => $query->where('status', Book::STATUS_PUBLISHED)])
            ->get()
            ->map(function (Library $library) use ($tokens, $phrase) {
                $library->published_books_count = (int) $library->getAttribute('books_count');
                $score = ArabicSearch::score([
                    [$library->name, 12],
                    [$library->description, 5],
                    [$library->physical_location, 4],
                ], $tokens, $phrase);

                return ['library' => $library, 'score' => $score];
            })
            ->filter(fn (array $item) => $item['score'] > 0)
            ->sortBy([['score', 'desc'], ['library.id', 'desc']])
            ->take(12)
            ->values();

        $categories = Category::query()
            ->orderBy('position')
            ->get()
            ->map(function (Category $category) use ($tokens, $phrase) {
                $score = ArabicSearch::score([
                    [$category->name, 12],
                    [$category->description, 4],
                ], $tokens, $phrase);

                return ['category' => $category, 'score' => $score];
            })
            ->filter(fn (array $item) => $item['score'] > 0)
            ->sortBy([['score', 'desc']])
            ->take(8)
            ->values();

        return response()->json([
            'query' => $phrase,
            'books' => $books->map(fn (array $item) => $bookPresenter->payload($item['book']))->all(),
            'libraries' => $libraries->map(fn (array $item) => $libraryPresenter->summary($item['library']))->all(),
            'categories' => $categories
                ->map(fn (array $item) => [
                    'name' => $item['category']->name,
                    'slug' => $item['category']->slug,
                    'description' => $item['category']->description,
                ])
                ->all(),
            'meta' => [
                'books_total' => $books->count(),
                'libraries_total' => $libraries->count(),
                'categories_total' => $categories->count(),
            ],
        ]);
    }

    /**
     * Lightweight book suggestions for the header search bar's autocomplete.
     */
    public function suggestions(Request $request): JsonResponse
    {
        $phrase = $this->phrase($request);
        $tokens = ArabicSearch::tokens($phrase);

        if ($tokens === []) {
            return response()->json([
                'query' => $phrase,
                'suggestions' => [],
            ]);
        }

        $suggestions = $this->scoredBooks($tokens, $phrase)
            ->take(self::SUGGESTION_LIMIT)
            ->values()
            ->map(function (array $item) {
                $book = $item['book'];

                return [
                    'id' => $book->id,
                    'title' => $book->title,
                    'cover' => Media::url($book->images->first()?->path),
                    'cover_blur' => $book->coverBlur(),
                    'authors' => $book->authors->pluck('name')->all(),
                    'library' => $book->library ? [
                        'name' => $book->library->name,
                        'slug' => $book->library->slug,
                    ] : null,
                ];
            })
            ->all();

        return response()->json([
            'query' => $phrase,
            'suggestions' => $suggestions,
        ]);
    }

    private function phrase(Request $request): string
    {
        $phrase = trim((string) $request->query('q', ''));

        return mb_substr($phrase, 0, 120);
    }

    /**
     * Published books ranked by relevance for the normalized query tokens.
     *
     * @param  list<string>  $tokens
     * @return Collection<int, array{book: Book, score: int}>
     */
    private function scoredBooks(array $tokens, string $phrase): Collection
    {
        return Book::query()
            ->published()
            ->with(['library', 'authors', 'images', 'indexNodes', 'category', 'categories'])
            ->orderByDesc('id')
            ->get()
            ->map(function (Book $book) use ($tokens, $phrase) {
                $categories = $book->allCategories()->pluck('name')->implode(' ');
                $score = ArabicSearch::score([
                    [$book->title, 12],
                    [$book->authors->pluck('name')->implode(' '), 8],
                    [$book->library?->name, 6],
                    [$categories, 5],
                    [$book->publisher, 4],
                    [$book->verifier, 4],
                    [$book->details, 3],
                    [$book->library?->description, 2],
                ], $tokens, $phrase);

                return ['book' => $book, 'score' => $score];
            })
            ->filter(fn (array $item) => $item['score'] > 0)
            ->sortBy([['score', 'desc'], ['book.id', 'desc']])
            ->values();
    }

    /** @return array<string, mixed> */
    private function emptyPayload(string $phrase): array
    {
        return [
            'query' => $phrase,
            'books' => [],
            'libraries' => [],
            'categories' => [],
            'meta' => [
                'books_total' => 0,
                'libraries_total' => 0,
                'categories_total' => 0,
            ],
        ];
    }
}
