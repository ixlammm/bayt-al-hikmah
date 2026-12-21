<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Category;
use App\Models\HeroSlide;
use App\Models\HeroSlideBook;
use App\Support\Media;
use App\Support\PublicBookPresenter;
use Illuminate\Http\JsonResponse;

/**
 * Storefront home page: the hero carousel cards, the newest published books
 * and a shelf for every category that has published primary-category books.
 */
class HomeController extends Controller
{
    public function __invoke(PublicBookPresenter $presenter): JsonResponse
    {
        $relations = ['library', 'authors', 'images', 'indexNodes', 'category', 'categories'];

        $hero = HeroSlide::query()
            ->visible()
            ->ordered()
            ->with(['books.book.library', 'books.book.images'])
            ->get()
            ->map(fn (HeroSlide $slide) => [
                'id' => $slide->id,
                'theme' => $slide->theme,
                'eyebrow' => $slide->eyebrow,
                'title' => $slide->title,
                'subtitle' => $slide->subtitle,
                'note' => $slide->note,
                'cta' => $slide->cta,
                'href' => filled($slide->href) ? $slide->href : '#',
                'books' => $slide->books
                    ->filter(fn (HeroSlideBook $book) => $book->book !== null && $book->book->status === Book::STATUS_PUBLISHED)
                    ->map(fn (HeroSlideBook $book) => [
                        'id' => $book->book->id,
                        'title' => $book->book->title,
                        'image' => Media::url($book->book->images->first()?->path),
                        'library' => [
                            'name' => $book->book->library?->name ?? '',
                            'slug' => $book->book->library?->slug ?? '',
                        ],
                        'href' => '/books/'.$book->book->id,
                        'color' => $book->color ?? '#e9ddcb',
                        'rotation' => (int) $book->rotation,
                    ])
                    ->values()
                    ->all(),
            ])
            ->all();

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
            ->orderBy('id')
            ->get();

        $shelves = $categories
            ->map(function (Category $category) use ($relations, $presenter) {
                $booksCount = (int) $category->getAttribute('books_count');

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
                        'books_count' => $booksCount,
                    ],
                    'books' => $categoryBooks
                        ->map(fn (Book $book) => $presenter->payload($book))
                        ->all(),
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'hero' => $hero,
            'books' => $books->map(fn (Book $book) => $presenter->payload($book))->all(),
            'shelves' => $shelves,
        ]);
    }
}
