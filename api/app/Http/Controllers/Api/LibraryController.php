<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Library;
use App\Support\LibraryPresenter;
use App\Support\PublicBookPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public stores directory (`/stores`) and one store page (`/stores/{slug}`).
 */
class LibraryController extends Controller
{
    public function index(Request $request, LibraryPresenter $presenter): JsonResponse
    {
        $libraries = Library::query()
            ->withCount(['books' => fn ($query) => $query->where('status', Book::STATUS_PUBLISHED)])
            ->orderByDesc('is_verified')
            ->orderByDesc('is_partner')
            ->orderBy('name')
            ->paginate(24)
            ->withQueryString();

        $libraries->getCollection()->transform(function (Library $library) use ($presenter) {
            $library->published_books_count = (int) $library->getAttribute('books_count');

            return $presenter->summary($library);
        });

        return response()->json([
            'libraries' => $libraries->items(),
            'meta' => [
                'current_page' => $libraries->currentPage(),
                'last_page' => $libraries->lastPage(),
                'per_page' => $libraries->perPage(),
                'total' => $libraries->total(),
            ],
        ]);
    }

    public function show(Request $request, string $slug, LibraryPresenter $presenter, PublicBookPresenter $bookPresenter): JsonResponse
    {
        $library = Library::query()
            ->where('slug', $slug)
            ->withCount(['books' => fn ($query) => $query->where('status', Book::STATUS_PUBLISHED)])
            ->firstOrFail();

        $library->published_books_count = (int) $library->getAttribute('books_count');

        $books = Book::query()
            ->published()
            ->where('library_id', $library->id)
            ->with(['library', 'authors', 'images', 'indexNodes', 'category', 'categories'])
            ->orderByDesc('books.id')
            ->paginate(24)
            ->withQueryString();

        return response()->json([
            'library' => $presenter->detail($library),
            'books' => collect($books->items())
                ->map(fn (Book $book) => $bookPresenter->payload($book))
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
