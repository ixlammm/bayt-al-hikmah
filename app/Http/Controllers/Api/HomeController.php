<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Category;
use App\Support\PublicBookPresenter;
use Illuminate\Http\JsonResponse;

/**
 * Storefront home page: the newest published books and a shelf per category
 * that has published books.
 */
class HomeController extends Controller
{
    public function __invoke(PublicBookPresenter $presenter): JsonResponse
    {
        $relations = ['library', 'authors', 'images', 'indexNodes', 'category', 'categories'];

        $books = Book::query()
            ->published()
            ->with($relations)
            ->orderByDesc('id')
            ->limit(12)
            ->get();

        $categories = Category::query()
            ->whereHas('books', fn ($query) => $query->where('status', Book::STATUS_PUBLISHED))
            ->withCount(['books' => fn ($query) => $query->where('status', Book::STATUS_PUBLISHED)])
            ->orderByDesc('books_count')
            ->orderBy('position')
            ->limit(6)
            ->get();

        $shelves = $categories
            ->map(function (Category $category) use ($relations, $presenter) {
                $categoryBooks = Book::query()
                    ->published()
                    ->where('category_id', $category->id)
                    ->with($relations)
                    ->orderByDesc('id')
                    ->limit(12)
                    ->get();

                return [
                    'category' => [
                        'name' => $category->name,
                        'slug' => $category->slug,
                        'description' => $category->description,
                        'books_count' => (int) $category->getAttribute('books_count'),
                    ],
                    'books' => $categoryBooks
                        ->map(fn (Book $book) => $presenter->payload($book))
                        ->all(),
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'books' => $books->map(fn (Book $book) => $presenter->payload($book))->all(),
            'shelves' => $shelves,
        ]);
    }
}
