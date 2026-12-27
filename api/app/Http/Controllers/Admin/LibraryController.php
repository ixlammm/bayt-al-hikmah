<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Library;
use App\Models\LibraryLink;
use App\Support\LibraryLinkPlatform;
use App\Support\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LibraryController extends Controller
{
    public function index(): View
    {
        return view('admin.libraries.index', [
            'libraries' => Library::query()
                ->withCount('books')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.libraries.form', ['library' => new Library]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $picture = $this->media($request, 'picture', null, $data);
        $banner = $this->media($request, 'banner', null, $data);

        $library = DB::transaction(function () use ($data, $picture, $banner, $request) {
            $library = Library::query()->create(array_merge($this->attributes($data), [
                'picture' => $picture,
                'banner' => $banner,
            ]));

            $this->syncLinks($library, $request->input('links', []));

            return $library;
        });

        return redirect()
            ->route('admin.libraries.index')
            ->with('status', __('admin.flash.library_created', ['name' => $library->name]));
    }

    public function edit(Library $library): View
    {
        $library->load('links');

        return view('admin.libraries.form', ['library' => $library]);
    }

    public function update(Request $request, Library $library): RedirectResponse
    {
        $data = $this->validated($request, $library);
        $picture = $this->media($request, 'picture', $library->picture, $data);
        $banner = $this->media($request, 'banner', $library->banner, $data);

        $oldPicture = $library->picture;
        $oldBanner = $library->banner;

        DB::transaction(function () use ($library, $data, $picture, $banner, $request) {
            $library->update(array_merge($this->attributes($data), [
                'picture' => $picture,
                'banner' => $banner,
            ]));

            $this->syncLinks($library, $request->input('links', []));
        });

        if ($oldPicture !== $picture) {
            Media::delete($oldPicture);
        }

        if ($oldBanner !== $banner) {
            Media::delete($oldBanner);
        }

        return redirect()
            ->route('admin.libraries.index')
            ->with('status', __('admin.flash.library_updated', ['name' => $library->name]));
    }

    public function destroy(Library $library): RedirectResponse
    {
        $name = $library->name;
        $library->load('books.images');

        foreach ($library->books as $book) {
            $book->images->each(fn ($image) => Media::delete($image->path));
        }

        Media::delete($library->picture);
        Media::delete($library->banner);

        $library->delete();

        return redirect()
            ->route('admin.libraries.index')
            ->with('status', __('admin.flash.library_deleted', ['name' => $name]));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Library $library = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => [
                'required',
                'string',
                'max:160',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('libraries', 'slug')->ignore($library?->id),
            ],
            'picture_url' => ['nullable', 'string', 'max:500'],
            'picture_upload' => ['nullable', 'image', 'max:4096'],
            'banner_url' => ['nullable', 'string', 'max:500'],
            'banner_upload' => ['nullable', 'image', 'max:4096'],
            'remove_picture' => ['nullable', 'boolean'],
            'remove_banner' => ['nullable', 'boolean'],
            'has_physical_location' => ['nullable', 'boolean'],
            'physical_location' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'show_contact_details' => ['nullable', 'boolean'],
            'is_verified' => ['nullable', 'boolean'],
            'is_partner' => ['nullable', 'boolean'],
            'is_trusted' => ['nullable', 'boolean'],
            'links' => ['nullable', 'array', 'max:10'],
            'links.*' => ['nullable', 'url', 'max:500'],
        ], [
            'slug.regex' => __('admin.libraries.slug_format'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'name' => $data['name'],
            'slug' => $data['slug'],
            'has_physical_location' => (bool) ($data['has_physical_location'] ?? false),
            'physical_location' => ($data['has_physical_location'] ?? false)
                ? ($data['physical_location'] ?? null)
                : null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'show_contact_details' => (bool) ($data['show_contact_details'] ?? false),
            'is_verified' => (bool) ($data['is_verified'] ?? false),
            'is_partner' => (bool) ($data['is_partner'] ?? false),
            'is_trusted' => (bool) ($data['is_trusted'] ?? false),
        ];
    }

    /**
     * Picks the uploaded file, then the URL field, then the current path.
     *
     * @param  array<string, mixed>  $data
     */
    private function media(Request $request, string $field, ?string $current, array &$data): ?string
    {
        $upload = $request->file($field.'_upload');

        if ($upload !== null) {
            return $upload->store('libraries', 'public');
        }

        $url = trim((string) ($data[$field.'_url'] ?? ''));

        if ($url !== '') {
            return $url;
        }

        if ((bool) ($data['remove_'.$field] ?? false)) {
            return null;
        }

        return $current;
    }

    /**
     * @param  array<int, string|null>  $urls
     */
    private function syncLinks(Library $library, array $urls): void
    {
        $library->links()->delete();

        $position = 0;

        foreach ($urls as $url) {
            $url = trim((string) $url);

            if ($url === '') {
                continue;
            }

            LibraryLink::query()->create([
                'library_id' => $library->id,
                'url' => $url,
                'platform' => LibraryLinkPlatform::detect($url),
                'position' => $position++,
            ]);
        }
    }
}
