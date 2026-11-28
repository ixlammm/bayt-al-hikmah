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
use Illuminate\View\View;

class BookController extends Controller
{
    public function index(): View
    {
        return view('admin.books.index', [
            'books' => Book::query()
                ->with(['category', 'library'])
                ->withCount('authors')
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

            $this->syncAuthors($book, (string) ($data['authors'] ?? ''));
            $this->syncCategories($book, $data);
            $this->storeImages($book, $request);

            return $book;
        });

        return redirect()
            ->route('admin.books.index')
            ->with('status', __('admin.flash.book_created', ['title' => $book->title]));
    }

    public function edit(Book $book): View
    {
        $book->load(['authors', 'images']);

        return view('admin.books.form', $this->formData($book));
    }

    public function update(Request $request, Book $book): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($request, $data, $book) {
            $book->update($this->attributes($data));

            $this->syncAuthors($book, (string) ($data['authors'] ?? ''));
            $this->syncCategories($book, $data);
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
        return [
            'book' => $book,
            'categories' => Category::query()->ordered()->get(),
            'libraries' => Library::query()->orderBy('name')->get(),
            'authorsText' => $book->exists ? $book->authors->pluck('display_name')->implode('، ') : '',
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
            'authors' => ['nullable', 'string', 'max:1000'],
            'volumes_count' => ['required', 'integer', 'min:1', 'max:100'],
            'paper_quality' => ['nullable', 'string', 'max:100'],
            'verifier' => ['nullable', 'string', 'max:150'],
            'details' => ['nullable', 'string', 'max:5000'],
            'book_index' => ['nullable', 'string', 'max:10000'],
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
            'paper_quality' => $data['paper_quality'] ?? null,
            'verifier' => $data['verifier'] ?? null,
            'details' => $data['details'] ?? null,
            'book_index' => $data['book_index'] ?? null,
        ];
    }

    private function syncAuthors(Book $book, string $value): void
    {
        $names = collect(preg_split('/[,،\n]+/u', $value) ?: [])
            ->map(fn (string $name) => trim($name))
            ->filter()
            ->unique()
            ->values();

        $ids = $names
            ->map(fn (string $name) => Author::query()->firstOrCreate(['display_name' => $name])->id)
            ->all();

        $book->authors()->sync(
            collect($ids)->mapWithKeys(fn (int $id, int $index) => [$id => ['position' => $index]])->all()
        );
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
