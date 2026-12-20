<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Category;
use App\Models\Library;
use App\Support\ArabicSearch;
use App\Support\LibraryPresenter;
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
    public function __invoke(
        Request $request,
        PublicBookPresenter $bookPresenter,
        LibraryPresenter $libraryPresenter
    ): JsonResponse {
        $phrase = trim((string) $request->query('q', ''));
        $phrase = mb_substr($phrase, 0, 120);
        $tokens = ArabicSearch::tokens($phrase);

        if ($tokens === []) {
            return response()->json($this->emptyPayload($phrase));
        }

        $books = Book::query()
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
