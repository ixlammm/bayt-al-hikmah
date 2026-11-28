<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Author;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function search(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));

        $authors = Author::query()
            ->when($query !== '', fn ($builder) => $builder->where('display_name', 'like', '%'.$query.'%'))
            ->orderByRaw('source IS NULL')
            ->orderBy('display_name')
            ->orderBy('id')
            ->limit(48)
            ->get(['id', 'display_name', 'source'])
            ->unique('display_name')
            ->values();

        return response()->json(['authors' => $authors]);
    }

    public function store(Request $request): RedirectResponse
    {
        $author = Author::query()->create($this->validated($request));

        return redirect()
            ->route('admin.authors.index')
            ->with('status', __('admin.flash.author_created', ['name' => $author->display_name]));
    }

    public function edit(Author $author): View|RedirectResponse
    {
        if ($blocked = $this->blockSourced($author)) {
            return $blocked;
        }

        return view('admin.authors.form', ['author' => $author]);
    }

    public function update(Request $request, Author $author): RedirectResponse
    {
        if ($blocked = $this->blockSourced($author)) {
            return $blocked;
        }

        $author->update($this->validated($request));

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
     * Imported authors are owned by their source, so the panel only lets a
     * human edit the ones that were added by hand.
     */
    private function blockSourced(Author $author): ?RedirectResponse
    {
        if (blank($author->source)) {
            return null;
        }

        return redirect()
            ->route('admin.authors.index')
            ->with('error', __('admin.authors.edit_blocked', ['name' => $author->display_name]));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'display_name' => ['required', 'string', 'max:255'],
        ]);
    }
}
