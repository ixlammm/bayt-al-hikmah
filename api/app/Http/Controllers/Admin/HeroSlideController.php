<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\HeroSlide;
use App\Models\HeroSlideBook;
use App\Support\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class HeroSlideController extends Controller
{
    public function index(): View
    {
        return view('admin.hero-slides.index');
    }

    public function data(): JsonResponse
    {
        return response()->json([
            'slides' => $this->payload(),
        ]);
    }

    /**
     * Searchable published books for the shelf book picker popup.
     */
    public function books(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));

        $books = Book::query()
            ->published()
            ->with(['library', 'images'])
            ->when($query !== '', function ($builder) use ($query) {
                $like = '%'.$query.'%';

                $builder->where(function ($inner) use ($like) {
                    $inner
                        ->where('title', 'like', $like)
                        ->orWhereHas('library', fn ($library) => $library->where('name', 'like', $like));
                });
            })
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (Book $book) => [
                'id' => $book->id,
                'title' => $book->title,
                'cover' => Media::url($book->images->first()?->path),
                'cover_blur' => $book->coverBlur(),
                'shop' => $book->library?->name ?? '',
            ])
            ->all();

        return response()->json(['books' => $books]);
    }

    public function save(Request $request): JsonResponse
    {
        $data = $request->validate([
            'slides' => ['present', 'array'],
            'slides.*.theme' => ['required', Rule::in(HeroSlide::THEMES)],
            'slides.*.eyebrow' => ['nullable', 'string', 'max:150'],
            'slides.*.title' => ['nullable', 'string', 'max:200'],
            'slides.*.subtitle' => ['nullable', 'string', 'max:300'],
            'slides.*.note' => ['nullable', 'string', 'max:150'],
            'slides.*.cta' => ['nullable', 'string', 'max:100'],
            'slides.*.href' => ['nullable', 'string', 'max:255'],
            'slides.*.is_visible' => ['nullable', 'boolean'],
            'slides.*.books' => ['nullable', 'array', 'max:'.HeroSlide::MAX_BOOKS],
            'slides.*.books.*.book_id' => ['required', 'integer', 'exists:books,id'],
            'slides.*.books.*.color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'slides.*.books.*.rotation' => ['nullable', 'integer', 'min:-60', 'max:60'],
        ]);

        foreach ($data['slides'] as $index => $slide) {
            if (trim((string) ($slide['title'] ?? '')) === '') {
                throw ValidationException::withMessages([
                    "slides.$index.title" => __('admin.hero.title_required'),
                ]);
            }
        }

        DB::transaction(function () use ($data) {
            // The hero editor edits the whole carousel at once, so a save
            // replaces the slides and their shelf book references.
            HeroSlide::query()->delete();

            foreach ($data['slides'] as $position => $slide) {
                $heroSlide = HeroSlide::query()->create([
                    'theme' => $slide['theme'],
                    'eyebrow' => $this->text($slide['eyebrow'] ?? null),
                    'title' => trim((string) $slide['title']),
                    'subtitle' => $this->text($slide['subtitle'] ?? null),
                    'note' => $this->text($slide['note'] ?? null),
                    'cta' => $this->text($slide['cta'] ?? null),
                    'href' => $this->text($slide['href'] ?? null),
                    'is_visible' => (bool) ($slide['is_visible'] ?? true),
                    'position' => $position,
                ]);

                foreach ($slide['books'] ?? [] as $bookPosition => $book) {
                    $heroSlide->books()->create([
                        'book_id' => (int) $book['book_id'],
                        'color' => $book['color'] ?? '#e9ddcb',
                        'rotation' => (int) ($book['rotation'] ?? 0),
                        'position' => $bookPosition,
                    ]);
                }
            }
        });

        return response()->json([
            'slides' => $this->payload(),
            'saved_at' => now()->toIso8601String(),
        ]);
    }

    private function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function payload(): array
    {
        return HeroSlide::query()
            ->ordered()
            ->with(['books.book.library', 'books.book.images'])
            ->get()
            ->map(fn (HeroSlide $slide) => [
                'id' => $slide->id,
                'theme' => $slide->theme,
                'eyebrow' => $slide->eyebrow ?? '',
                'title' => $slide->title,
                'subtitle' => $slide->subtitle ?? '',
                'note' => $slide->note ?? '',
                'cta' => $slide->cta ?? '',
                'href' => $slide->href ?? '',
                'is_visible' => $slide->is_visible,
                'books' => $slide->books
                    ->filter(fn (HeroSlideBook $book) => $book->book !== null)
                    ->map(fn (HeroSlideBook $book) => [
                        'id' => $book->id,
                        'book_id' => $book->book->id,
                        'title' => $book->book->title,
                        'image' => Media::url($book->book->images->first()?->path),
                        'image_blur' => $book->book->coverBlur(),
                        'shop' => $book->book->library?->name ?? '',
                        'color' => $book->color ?? '#e9ddcb',
                        'rotation' => (int) $book->rotation,
                    ])
                    ->values()
                    ->all(),
            ])
            ->all();
    }
}
