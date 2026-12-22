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
    /** Books shown per shelf row before it fills the desktop layout. */
    private const SHELF_SIZE = 5;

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
                        'image_blur' => $book->book->coverBlur(),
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

        $shelvesWithBooks = $categories
            ->map(function (Category $category) use ($relations) {
                $booksCount = (int) $category->getAttribute('books_count');

                $categoryBooks = Book::query()
                    ->published()
                    ->where('category_id', $category->id)
                    ->with($relations)
                    ->orderByDesc('id')
                    ->limit(12)
                    ->get();

                return compact('category', 'booksCount', 'categoryBooks');
            });

        $shortShelves = $shelvesWithBooks
            ->filter(fn (array $shelf) => $shelf['categoryBooks']->count() < self::SHELF_SIZE);

        $fillerPool = $shortShelves->isEmpty()
            ? collect()
            : Book::query()
                ->published()
                ->whereNotNull('category_id')
                ->with($relations)
                ->orderByDesc('id')
                ->limit(60)
                ->get();

        $usage = [];

        $shelves = $shelvesWithBooks
            ->map(function (array $shelf) use ($presenter, $fillerPool, &$usage) {
                ['category' => $category, 'booksCount' => $booksCount, 'categoryBooks' => $categoryBooks] = $shelf;

                $suggestions = collect();
                $needed = self::SHELF_SIZE - $categoryBooks->count();

                if ($needed > 0 && $fillerPool->isNotEmpty()) {
                    $suggestions = $fillerPool
                        ->filter(fn (Book $book) => $book->category_id !== $category->id)
                        ->sort(fn (Book $a, Book $b) => [$usage[$a->id] ?? 0, -$a->id] <=> [$usage[$b->id] ?? 0, -$b->id])
                        ->take($needed)
                        ->map(function (Book $book) use ($presenter, &$usage) {
                            $usage[$book->id] = ($usage[$book->id] ?? 0) + 1;
                            $payload = $presenter->payload($book);
                            $payload['shelf'] = $book->category ? [
                                'name' => $book->category->name,
                                'slug' => $book->category->slug,
                            ] : null;

                            return $payload;
                        })
                        ->values();
                }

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
                    'suggestions' => $suggestions->all(),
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
