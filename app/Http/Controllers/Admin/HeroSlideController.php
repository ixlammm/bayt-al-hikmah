<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\HeroSlide;
use App\Support\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HeroSlideController extends Controller
{
    public function index(): View
    {
        return view('admin.hero-slides.index', [
            'slides' => HeroSlide::query()
                ->with('books')
                ->withCount('books')
                ->ordered()
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.hero-slides.form', $this->formData(new HeroSlide([
            'theme' => HeroSlide::THEMES[0],
            'is_visible' => true,
            'position' => (int) HeroSlide::query()->max('position') + 1,
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $slide = DB::transaction(function () use ($data, $request) {
            $slide = HeroSlide::query()->create($this->attributes($data));
            $this->syncBooks($slide, $data['books'] ?? [], $request);

            return $slide;
        });

        return redirect()
            ->route('admin.hero-slides.index')
            ->with('status', __('admin.flash.hero_created', ['title' => $slide->title]));
    }

    public function edit(HeroSlide $heroSlide): View
    {
        $heroSlide->load('books');

        return view('admin.hero-slides.form', $this->formData($heroSlide));
    }

    public function update(Request $request, HeroSlide $heroSlide): RedirectResponse
    {
        $data = $this->validated($request);
        $heroSlide->load('books');
        $oldImages = $heroSlide->books->pluck('image')->filter()->all();

        DB::transaction(function () use ($heroSlide, $data, $request) {
            $heroSlide->update($this->attributes($data));
            $this->syncBooks($heroSlide, $data['books'] ?? [], $request);
        });

        $newImages = $heroSlide->load('books')->books->pluck('image')->filter()->all();

        foreach (array_diff($oldImages, $newImages) as $image) {
            Media::delete($image);
        }

        return redirect()
            ->route('admin.hero-slides.index')
            ->with('status', __('admin.flash.hero_updated', ['title' => $heroSlide->title]));
    }

    public function destroy(HeroSlide $heroSlide): RedirectResponse
    {
        $title = $heroSlide->title;
        $heroSlide->load('books');
        $heroSlide->books->each(fn ($book) => Media::delete($book->image));
        $heroSlide->delete();

        return redirect()
            ->route('admin.hero-slides.index')
            ->with('status', __('admin.flash.hero_deleted', ['title' => $title]));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(HeroSlide $slide): array
    {
        $catalogueCovers = Book::query()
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

        return [
            'slide' => $slide,
            'themes' => HeroSlide::THEMES,
            'catalogueCovers' => $catalogueCovers,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'theme' => ['required', Rule::in(HeroSlide::THEMES)],
            'eyebrow' => ['nullable', 'string', 'max:150'],
            'title' => ['required', 'string', 'max:200'],
            'subtitle' => ['nullable', 'string', 'max:300'],
            'note' => ['nullable', 'string', 'max:150'],
            'cta' => ['nullable', 'string', 'max:100'],
            'href' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_visible' => ['nullable', 'boolean'],
            'books' => ['nullable', 'array', 'max:4'],
            'books.*.id' => ['nullable', 'integer'],
            'books.*.title' => ['nullable', 'string', 'max:150'],
            'books.*.image_url' => ['nullable', 'string', 'max:500'],
            'books.*.image_upload' => ['nullable', 'image', 'max:4096'],
            'books.*.remove_image' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'theme' => $data['theme'],
            'eyebrow' => filled($data['eyebrow'] ?? null) ? trim($data['eyebrow']) : null,
            'title' => trim($data['title']),
            'subtitle' => filled($data['subtitle'] ?? null) ? trim($data['subtitle']) : null,
            'note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
            'cta' => filled($data['cta'] ?? null) ? trim($data['cta']) : null,
            'href' => filled($data['href'] ?? null) ? trim($data['href']) : null,
            'is_visible' => (bool) ($data['is_visible'] ?? false),
            'position' => (int) ($data['position'] ?? 0),
        ];
    }

    /**
     * Replaces the slide's shelf books with the submitted slots. Uploads win
     * over the URL field, then a removed flag clears the image, otherwise the
     * current image stays.
     *
     * @param  array<int, array<string, mixed>>  $books
     */
    private function syncBooks(HeroSlide $slide, array $books, Request $request): void
    {
        $existing = $slide->books()->get()->keyBy('id');
        $uploads = $request->file('books', []);

        $slide->books()->delete();

        foreach ($books as $position => $book) {
            $current = $existing->get((int) ($book['id'] ?? 0))?->image;
            $upload = is_array($uploads) ? ($uploads[$position]['image_upload'] ?? null) : null;
            $url = trim((string) ($book['image_url'] ?? ''));
            $title = trim((string) ($book['title'] ?? ''));

            if ($upload !== null) {
                $image = $upload->store('hero', 'public');
            } elseif ($url !== '') {
                $image = $url;
            } elseif ((bool) ($book['remove_image'] ?? false)) {
                $image = null;
            } else {
                $image = $current;
            }

            if ($image === null && $title === '') {
                continue;
            }

            $slide->books()->create([
                'title' => $title === '' ? null : $title,
                'image' => $image,
                'position' => (int) $position,
            ]);
        }
    }
}
