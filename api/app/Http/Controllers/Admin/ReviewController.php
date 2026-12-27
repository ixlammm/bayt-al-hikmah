<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Category;
use App\Models\Library;
use Illuminate\Database\Eloquent\Builder;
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
        $filters = $this->filters($request);

        $books = $this->queue($filters)
            ->with(['library', 'category', 'authors', 'images'])
            ->paginate(20)
            ->withQueryString();

        return view('admin.reviews.index', [
            'books' => $books,
            'libraries' => Library::query()->orderBy('name')->get(['id', 'name']),
            'categories' => Category::query()->ordered()->get(['id', 'name']),
            'filters' => $filters,
        ]);
    }

    /** One review at a time, with every detail of the book on screen. */
    public function show(Request $request, Book $book): View
    {
        abort_unless($book->status === Book::STATUS_UNDER_REVIEW, 404);

        $filters = $this->filters($request);
        $ids = $this->queue($filters)->pluck('id')->all();
        $index = array_search($book->id, $ids, true);

        $book->load(['library', 'category', 'categories', 'authors', 'images', 'indexNodes']);

        return view('admin.reviews.show', [
            'book' => $book,
            'position' => $index === false ? 1 : $index + 1,
            'total' => count($ids),
            'previousId' => $index !== false && $index > 0 ? $ids[$index - 1] : null,
            'nextId' => $index !== false && $index < count($ids) - 1 ? $ids[$index + 1] : null,
            'filters' => $filters,
        ]);
    }

    public function accept(Request $request, Book $book): RedirectResponse
    {
        abort_unless($book->status === Book::STATUS_UNDER_REVIEW, 404);

        $title = $book->title;
        $book->update([
            'status' => Book::STATUS_PUBLISHED,
            'review_message' => null,
            'reviewed_at' => now(),
        ]);

        return $this->afterReview($request, __('admin.flash.book_accepted', ['title' => $title]));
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

        return $this->afterReview($request, __('admin.flash.book_rejected', ['title' => $title]));
    }

    /** After a decision, move to the next queued book when in focus mode. */
    private function afterReview(Request $request, string $message): RedirectResponse
    {
        if (! $request->boolean('focus')) {
            return back()->with('status', $message);
        }

        $query = array_filter($this->filters($request), fn ($value) => $value !== '' && $value !== null);
        $next = $request->integer('next');

        if ($next > 0 && Book::query()->whereKey($next)->where('status', Book::STATUS_UNDER_REVIEW)->exists()) {
            return redirect()
                ->route('admin.reviews.show', ['book' => $next] + $query)
                ->with('status', $message);
        }

        return redirect()
            ->route('admin.reviews.index', $query)
            ->with('status', $message);
    }

    /**
     * @return array{q: string, library: string, category: string, sort: string}
     */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'library' => ['nullable', 'integer', 'exists:libraries,id'],
            'category' => ['nullable', 'integer', 'exists:categories,id'],
            'sort' => ['nullable', Rule::in(['oldest', 'newest', 'title'])],
        ]);

        return [
            'q' => $data['q'] ?? '',
            'library' => (string) ($data['library'] ?? ''),
            'category' => (string) ($data['category'] ?? ''),
            'sort' => $data['sort'] ?? 'oldest',
        ];
    }

    /**
     * @param  array{q: string, library: string, category: string, sort: string}  $filters
     */
    private function queue(array $filters): Builder
    {
        return Book::query()
            ->where('status', Book::STATUS_UNDER_REVIEW)
            ->when($filters['q'] !== '', fn ($query) => $query->where('title', 'like', '%'.$filters['q'].'%'))
            ->when($filters['library'] !== '', fn ($query) => $query->where('library_id', (int) $filters['library']))
            ->when($filters['category'] !== '', fn ($query) => $query->where('category_id', (int) $filters['category']))
            ->when($filters['sort'] === 'newest', fn ($query) => $query->orderByDesc('id'))
            ->when($filters['sort'] === 'title', fn ($query) => $query->orderBy('title'))
            ->when($filters['sort'] === 'oldest', fn ($query) => $query->orderBy('id'));
    }
}
