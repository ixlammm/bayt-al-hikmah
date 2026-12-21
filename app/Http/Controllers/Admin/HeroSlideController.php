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
            'catalogueCovers' => $this->catalogueCovers(),
        ]);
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
            'slides.*.books.*.title' => ['nullable', 'string', 'max:150'],
            'slides.*.books.*.image' => ['nullable', 'string', 'max:500'],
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

        $oldImages = HeroSlideBook::query()->pluck('image')->filter()->all();

        DB::transaction(function () use ($data) {
            // The hero editor edits the whole carousel at once, so a save
            // replaces the slides and their shelf books.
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
                        'title' => $this->text($book['title'] ?? null),
                        'image' => $this->text($book['image'] ?? null),
                        'color' => $book['color'] ?? '#e9ddcb',
                        'rotation' => (int) ($book['rotation'] ?? 0),
                        'position' => $bookPosition,
                    ]);
                }
            }
        });

        $newImages = HeroSlideBook::query()->pluck('image')->filter()->all();

        foreach (array_diff($oldImages, $newImages) as $image) {
            Media::delete($image);
        }

        return response()->json([
            'slides' => $this->payload(),
            'catalogueCovers' => $this->catalogueCovers(),
            'saved_at' => now()->toIso8601String(),
        ]);
    }

    public function upload(Request $request): JsonResponse
    {
        $data = $request->validate([
            'image' => ['required', 'image', 'max:4096'],
        ]);

        $path = $data['image']->store('hero', 'public');

        return response()->json([
            'path' => $path,
            'url' => Media::url($path),
        ], 201);
    }

    public function deleteMedia(Request $request): JsonResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string', 'max:500', 'regex:#^hero/[A-Za-z0-9._-]+$#'],
        ]);

        if (! HeroSlideBook::query()->where('image', $data['path'])->exists()) {
            Media::delete($data['path']);

            return response()->json(['deleted' => true]);
        }

        return response()->json(['deleted' => false]);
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
            ->with('books')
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
                'books' => $slide->books->map(fn (HeroSlideBook $book) => [
                    'id' => $book->id,
                    'title' => $book->title ?? '',
                    'image' => $book->image,
                    'image_url' => Media::url($book->image),
                    'color' => $book->color ?? '#e9ddcb',
                    'rotation' => (int) $book->rotation,
                ])->all(),
            ])
            ->all();
    }

    /**
     * @return array<int, array{title: string, image: string}>
     */
    private function catalogueCovers(): array
    {
        return Book::query()
            ->published()
            ->with('images')
            ->orderBy('title')
            ->get()
            ->map(fn (Book $book) => [
                'title' => $book->title,
                'image' => Media::url($book->images->first()?->path),
            ])
            ->filter(fn (array $cover) => filled($cover['image']))
            ->values()
            ->all();
    }
}
