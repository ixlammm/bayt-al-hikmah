<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Author;
use App\Models\Book;
use App\Models\BookImage;
use App\Models\Category;
use App\Models\Library;
use App\Support\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BookController extends Controller
{
    public function index(): View
    {
        return view('admin.books.index', [
            'books' => Book::query()
                ->with(['category', 'library', 'authors'])
                ->orderByDesc('id')
                ->paginate(25),
        ]);
    }

    public function create(): View
    {
        return view('admin.books.form', $this->formData(new Book(['volumes_count' => 1])));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $book = DB::transaction(function () use ($request, $data) {
            $book = Book::query()->create($this->attributes($data));

            $this->syncAuthors($book, $data['authors'] ?? []);
            $this->syncCategories($book, $data);
            $this->syncIndex($book, $data['index'] ?? null);
            $this->storeImages($book, $request);

            return $book;
        });

        return redirect()
            ->route('admin.books.index')
            ->with('status', __('admin.flash.book_created', ['title' => $book->title]));
    }

    public function edit(Book $book): View
    {
        $book->load(['authors', 'images', 'indexNodes']);

        return view('admin.books.form', $this->formData($book));
    }

    public function update(Request $request, Book $book): RedirectResponse
    {
        $data = $this->validated($request);
        $data['_current_quantity'] = $book->quantity;

        DB::transaction(function () use ($request, $data, $book) {
            $book->update($this->attributes($data));

            $this->syncAuthors($book, $data['authors'] ?? []);
            $this->syncCategories($book, $data);
            $this->syncIndex($book, $data['index'] ?? null);
            $this->removeImages($book, $request);
            $this->storeImages($book, $request);
        });

        return redirect()
            ->route('admin.books.index')
            ->with('status', __('admin.flash.book_updated', ['title' => $book->title]));
    }

    public function destroy(Book $book): RedirectResponse
    {
        $title = $book->title;

        $book->load('images');
        $book->images->each(fn (BookImage $image) => Media::delete($image->path));
        $book->delete();

        return redirect()
            ->route('admin.books.index')
            ->with('status', __('admin.flash.book_deleted', ['title' => $title]));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Book $book): array
    {
        $book->loadMissing(['authors', 'indexNodes']);

        return [
            'book' => $book,
            'categories' => Category::query()->ordered()->get(),
            'libraries' => Library::query()->orderBy('name')->get(),
            'authorNames' => $book->exists ? $book->authors->pluck('name')->all() : [],
            'paperQualities' => config('catalogue.paper_qualities'),
            'indexJson' => json_encode($book->exists ? $book->indexTree() : [], JSON_UNESCAPED_UNICODE),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'library_id' => ['required', 'integer', 'exists:libraries,id'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'extra_categories' => ['nullable', 'array'],
            'extra_categories.*' => ['integer', 'exists:categories,id'],
            'authors' => ['nullable', 'array', 'max:20'],
            'authors.*' => ['nullable', 'string', 'max:255'],
            'volumes_count' => ['required', 'integer', 'min:1', 'max:100'],
            'quantity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'paper_quality' => ['nullable', 'string', 'max:100', Rule::in(config('catalogue.paper_qualities'))],
            'verifier' => ['nullable', 'string', 'max:150'],
            'publisher' => ['nullable', 'string', 'max:150'],
            'price' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'details' => ['nullable', 'string', 'max:20000'],
            'status' => ['nullable', Rule::in(Book::STATUSES)],
            'index' => ['nullable', 'string', 'max:100000'],
            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => ['image', 'max:4096'],
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['integer'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'title' => $data['title'],
            'library_id' => (int) $data['library_id'],
            'category_id' => (int) $data['category_id'],
            'volumes_count' => (int) $data['volumes_count'],
            'quantity' => array_key_exists('quantity', $data) && $data['quantity'] !== null
                ? (int) $data['quantity']
                : (isset($data['_current_quantity']) ? (int) $data['_current_quantity'] : 1),
            'paper_quality' => $data['paper_quality'] ?? null,
            'verifier' => $data['verifier'] ?? null,
            'publisher' => $data['publisher'] ?? null,
            'price' => isset($data['price']) ? (int) $data['price'] : null,
            'details' => $data['details'] ?? null,
            'status' => $data['status'] ?? Book::STATUS_PUBLISHED,
        ];
    }

    /**
     * Each name becomes an author line. A name that matches an existing
     * author stores that reference; otherwise the line keeps just the text.
     *
     * @param  array<int, string|null>  $names
     */
    private function syncAuthors(Book $book, array $names): void
    {
        $book->authors()->delete();

        $names = collect($names)
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->unique()
            ->values();

        $authors = Author::query()
            ->whereIn('display_name', $names)
            ->get()
            ->groupBy('display_name')
            ->map(fn ($group) => $group->firstWhere('source', '!=', null) ?? $group->first());

        $names->each(function (string $name, int $position) use ($book, $authors) {
            $book->authors()->create([
                'author_id' => $authors->get($name)?->id,
                'name' => $name,
                'position' => $position,
            ]);
        });
    }

    /**
     * Replaces the book's index with the nested tree submitted by the editor.
     */
    private function syncIndex(Book $book, ?string $json): void
    {
        $book->indexNodes()->delete();

        $payload = json_decode((string) $json, true);

        if (! is_array($payload)) {
            return;
        }

        $position = 0;
        $remaining = 1000;

        $this->createIndexNodes($book, $payload, null, $position, 0, $remaining);
    }

    /**
     * @param  array<int, mixed>  $nodes
     */
    private function createIndexNodes(
        Book $book,
        array $nodes,
        ?int $parentId,
        int &$position,
        int $depth,
        int &$remaining
    ): void {
        if ($depth > 8) {
            return;
        }

        foreach ($nodes as $node) {
            if ($remaining <= 0) {
                return;
            }

            if (! is_array($node)) {
                continue;
            }

            $title = trim((string) ($node['title'] ?? ''));
            $children = is_array($node['children'] ?? null) ? $node['children'] : [];
            $childPosition = 0;

            if ($title === '') {
                // Blank sections are dropped but their children are kept in place.
                $this->createIndexNodes($book, $children, $parentId, $position, $depth + 1, $remaining);

                continue;
            }

            $created = $book->indexNodes()->create([
                'parent_id' => $parentId,
                'title' => mb_substr($title, 0, 255),
                'position' => $position++,
            ]);
            $remaining--;

            $this->createIndexNodes($book, $children, $created->id, $childPosition, $depth + 1, $remaining);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncCategories(Book $book, array $data): void
    {
        $primary = (int) $data['category_id'];

        $extra = collect($data['extra_categories'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => $id === $primary)
            ->unique()
            ->values()
            ->all();

        $book->categories()->sync($extra);
    }

    private function removeImages(Book $book, Request $request): void
    {
        $ids = collect($request->input('remove_images', []))->map(fn ($id) => (int) $id);

        if ($ids->isEmpty()) {
            return;
        }

        $book->images()
            ->whereIn('id', $ids)
            ->get()
            ->each(function (BookImage $image) {
                Media::delete($image->path);
                $image->delete();
            });
    }

    private function storeImages(Book $book, Request $request): void
    {
        $files = $request->file('images', []);

        if ($files === []) {
            return;
        }

        $position = (int) $book->images()->max('position');

        foreach ($files as $file) {
            $book->images()->create([
                'path' => $file->store('books', 'public'),
                'position' => ++$position,
            ]);
        }
    }
}
