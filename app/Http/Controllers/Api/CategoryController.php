<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Category;
use App\Support\Media;
use App\Support\RichText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public category page data: one `/slug` page in the storefront.
 * Includes books whose primary category it is and books listing it additionally.
 */
class CategoryController extends Controller
{
    public function __invoke(Request $request, string $slug): JsonResponse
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
                ->map(fn (Book $book) => [
                    'id' => $book->id,
                    'title' => $book->title,
                    'volumes_count' => $book->volumes_count,
                    'paper_quality' => $book->paper_quality,
                    'verifier' => $book->verifier,
                    'publisher' => $book->publisher,
                    'details' => $book->details,
                    'price' => $book->price,
                    'details_html' => RichText::toHtml($book->details),
                    'index' => $book->indexTree(),
                    'cover' => Media::url($book->images->first()?->path),
                    'images' => $book->images
                        ->map(fn ($image) => Media::url($image->path))
                        ->filter()
                        ->values()
                        ->all(),
                    'authors' => $book->authors->pluck('name')->all(),
                    'categories' => $book->allCategories()
                        ->map(fn (Category $category) => [
                            'name' => $category->name,
                            'slug' => $category->slug,
                        ])
                        ->all(),
                    'library' => $book->library ? [
                        'name' => $book->library->name,
                        'slug' => $book->library->slug,
                        'picture' => Media::url($book->library->picture),
                        'is_verified' => $book->library->is_verified,
                        'is_partner' => $book->library->is_partner,
                        'has_physical_location' => $book->library->has_physical_location,
                    ] : null,
                ])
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
