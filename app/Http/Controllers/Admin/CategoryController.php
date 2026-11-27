<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(): View
    {
        return view('admin.categories.index', [
            'categories' => Category::query()
                ->withCount(['books', 'additionalBooks'])
                ->ordered()
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.categories.form', [
            'category' => new Category([
                'position' => (int) Category::query()->max('position') + 1,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $category = Category::query()->create($this->validated($request));

        return redirect()
            ->route('admin.categories.index')
            ->with('status', __('admin.flash.category_created', ['name' => $category->name]));
    }

    public function edit(Category $category): View
    {
        return view('admin.categories.form', ['category' => $category]);
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $category->update($this->validated($request, $category));

        return redirect()
            ->route('admin.categories.index')
            ->with('status', __('admin.flash.category_updated', ['name' => $category->name]));
    }

    public function destroy(Category $category): RedirectResponse
    {
        $bookCount = $category->books()->count() + $category->additionalBooks()->count();

        if ($bookCount > 0) {
            return redirect()
                ->route('admin.categories.index')
                ->with('error', __('admin.categories.delete_blocked', ['count' => $bookCount]));
        }

        $name = $category->name;
        $category->delete();

        return redirect()
            ->route('admin.categories.index')
            ->with('status', __('admin.flash.category_deleted', ['name' => $name]));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Category $category = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => [
                'required',
                'string',
                'max:140',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('categories', 'slug')->ignore($category?->id),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'position' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], [
            'slug.regex' => __('admin.categories.slug_format'),
        ]);

        $data['position'] = (int) ($data['position'] ?? 0);

        return $data;
    }
}
