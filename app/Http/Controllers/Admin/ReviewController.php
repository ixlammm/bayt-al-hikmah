<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Category;
use App\Models\Library;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The moderation queue: seller books waiting to be published.
 */
class ReviewController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'library' => ['nullable', 'integer', 'exists:libraries,id'],
            'category' => ['nullable', 'integer', 'exists:categories,id'],
            'sort' => ['nullable', Rule::in(['oldest', 'newest', 'title'])],
        ]);

        $sort = $filters['sort'] ?? 'oldest';

        $books = Book::query()
            ->where('status', Book::STATUS_UNDER_REVIEW)
            ->with(['library', 'category', 'authors', 'images'])
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->where('title', 'like', '%'.$term.'%'))
            ->when($filters['library'] ?? null, fn ($query, $id) => $query->where('library_id', (int) $id))
            ->when($filters['category'] ?? null, fn ($query, $id) => $query->where('category_id', (int) $id))
            ->when($sort === 'newest', fn ($query) => $query->orderByDesc('id'))
            ->when($sort === 'title', fn ($query) => $query->orderBy('title'))
            ->when($sort === 'oldest', fn ($query) => $query->orderBy('id'))
            ->paginate(20)
            ->withQueryString();

        return view('admin.reviews.index', [
            'books' => $books,
            'libraries' => Library::query()->orderBy('name')->get(['id', 'name']),
            'categories' => Category::query()->ordered()->get(['id', 'name']),
            'filters' => [
                'q' => $filters['q'] ?? '',
                'library' => $filters['library'] ?? '',
                'category' => $filters['category'] ?? '',
                'sort' => $sort,
            ],
        ]);
    }

    public function accept(Book $book): RedirectResponse
    {
        abort_unless($book->status === Book::STATUS_UNDER_REVIEW, 404);

        $title = $book->title;
        $book->update([
            'status' => Book::STATUS_PUBLISHED,
            'review_message' => null,
            'reviewed_at' => now(),
        ]);

        return back()->with('status', __('admin.flash.book_accepted', ['title' => $title]));
    }

    public function reject(Request $request, Book $book): RedirectResponse
    {
        abort_unless($book->status === Book::STATUS_UNDER_REVIEW, 404);

        $data = $request->validate([
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        $title = $book->title;
        $message = trim((string) ($data['message'] ?? ''));

        $book->update([
            'status' => Book::STATUS_DRAFT,
            'review_message' => $message !== '' ? $message : null,
            'reviewed_at' => now(),
        ]);

        return back()->with('status', __('admin.flash.book_rejected', ['title' => $title]));
    }
}
