<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Category;
use App\Support\PublicBookPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public category page data: one `/slug` page in the storefront.
 * Includes books whose primary category it is and books listing it additionally.
 */
class CategoryController extends Controller
{
    public function __invoke(Request $request, string $slug, PublicBookPresenter $presenter): JsonResponse
    {
        $category = Category::query()->where('slug', $slug)->firstOrFail();

        $books = Book::query()
            ->where('status', Book::STATUS_PUBLISHED)
            ->where(function ($query) use ($category) {
                $query
                    ->where('category_id', $category->id)
                    ->orWhereHas('categories', fn ($inner) => $inner->where('categories.id', $category->id));
            })
            ->with(['library', 'authors', 'images', 'indexNodes', 'category', 'categories'])
            ->orderByDesc('books.id')
            ->paginate(24)
            ->withQueryString();

        return response()->json([
            'category' => [
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'books_count' => $books->total(),
            ],
            'books' => collect($books->items())
                ->map(fn (Book $book) => $presenter->payload($book))
                ->all(),
            'meta' => [
                'current_page' => $books->currentPage(),
                'last_page' => $books->lastPage(),
                'per_page' => $books->perPage(),
                'total' => $books->total(),
            ],
        ]);
    }
}
