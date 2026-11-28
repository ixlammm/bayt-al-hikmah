<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Author;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthorController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $authors = Author::query()
            ->withCount('books')
            ->when($search !== '', fn ($query) => $query->where('display_name', 'like', '%'.$search.'%'))
            ->orderBy('display_name')
            ->paginate(50)
            ->withQueryString();

        return view('admin.authors.index', [
            'authors' => $authors,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('admin.authors.form', ['author' => new Author]);
    }

    public function store(Request $request): RedirectResponse
    {
        $author = Author::query()->create($this->validated($request));

        return redirect()
            ->route('admin.authors.index')
            ->with('status', __('admin.flash.author_created', ['name' => $author->display_name]));
    }

    public function edit(Author $author): View
    {
        return view('admin.authors.form', ['author' => $author]);
    }

    public function update(Request $request, Author $author): RedirectResponse
    {
        $author->update($this->validated($request, $author));

        return redirect()
            ->route('admin.authors.index')
            ->with('status', __('admin.flash.author_updated', ['name' => $author->display_name]));
    }

    public function destroy(Author $author): RedirectResponse
    {
        $name = $author->display_name;
        $author->delete();

        return redirect()
            ->route('admin.authors.index')
            ->with('status', __('admin.flash.author_deleted', ['name' => $name]));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Author $author = null): array
    {
        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:255'],
            'source' => ['nullable', 'string', 'max:50'],
            'source_id' => ['nullable', 'string', 'max:100'],
        ]);

        $data['source'] = filled($data['source'] ?? null) ? trim($data['source']) : null;
        $data['source_id'] = filled($data['source_id'] ?? null) ? trim($data['source_id']) : null;

        if ($data['source'] !== null && $data['source_id'] !== null) {
            $duplicate = Author::query()
                ->where('source', $data['source'])
                ->where('source_id', $data['source_id'])
                ->when($author, fn ($query) => $query->whereKeyNot($author->getKey()))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'source_id' => __('admin.authors.duplicate'),
                ]);
            }
        }

        return $data;
    }
}
