<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\NavItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MenuItemController extends Controller
{
    public function index(): View
    {
        return view('admin.menu.index');
    }

    public function data(): JsonResponse
    {
        return response()->json([
            'items' => $this->payload(),
            'categories' => $this->categories(),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $data = $request->validate([
            'items' => ['present', 'array'],
            'items.*.label' => ['required', 'string', 'max:100'],
            'items.*.href' => ['nullable', 'string', 'max:255'],
            'items.*.category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'items.*.is_visible' => ['nullable', 'boolean'],
            'items.*.promo_title' => ['nullable', 'string', 'max:150'],
            'items.*.promo_text' => ['nullable', 'string', 'max:255'],
            'items.*.promo_cta' => ['nullable', 'string', 'max:100'],
            'items.*.promo_href' => ['nullable', 'string', 'max:255'],
            'items.*.groups' => ['nullable', 'array'],
            'items.*.groups.*.title' => ['nullable', 'string', 'max:100'],
            'items.*.groups.*.links' => ['nullable', 'array'],
            'items.*.groups.*.links.*.label' => ['nullable', 'string', 'max:100'],
            'items.*.groups.*.links.*.href' => ['nullable', 'string', 'max:255'],
            'items.*.groups.*.links.*.category_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        DB::transaction(function () use ($data) {
            // The menu is edited as a whole tree in the admin, so a save replaces
            // it. Nothing else references these ids.
            NavItem::query()->delete();

            foreach ($data['items'] as $itemPosition => $item) {
                $hasPromo = filled($item['promo_title'] ?? null) || filled($item['promo_cta'] ?? null);

                $navItem = NavItem::create([
                    'label' => trim($item['label']),
                    'href' => filled($item['href'] ?? null) ? trim($item['href']) : null,
                    'category_id' => $item['category_id'] ?? null,
                    'is_visible' => (bool) ($item['is_visible'] ?? true),
                    'position' => $itemPosition,
                    'promo_title' => $hasPromo ? ($item['promo_title'] ?? null) : null,
                    'promo_text' => $hasPromo ? ($item['promo_text'] ?? null) : null,
                    'promo_cta' => $hasPromo ? ($item['promo_cta'] ?? null) : null,
                    'promo_href' => $hasPromo && filled($item['promo_href'] ?? null) ? $item['promo_href'] : null,
                ]);

                $groupPosition = 0;

                foreach ($item['groups'] ?? [] as $group) {
                    $title = trim((string) ($group['title'] ?? ''));
                    $links = collect($group['links'] ?? [])
                        ->filter(fn ($link) => filled($link['label'] ?? null))
                        ->values();

                    if ($title === '' && $links->isEmpty()) {
                        continue;
                    }

                    $navGroup = $navItem->groups()->create([
                        'title' => $title === '' ? null : $title,
                        'position' => $groupPosition++,
                    ]);

                    $navGroup->links()->createMany(
                        $links->map(fn ($link, $index) => [
                            'label' => trim($link['label']),
                            'href' => filled($link['href'] ?? null) ? trim($link['href']) : null,
                            'category_id' => $link['category_id'] ?? null,
                            'position' => $index,
                        ])->all()
                    );
                }
            }
        });

        return response()->json([
            'items' => $this->payload(),
            'categories' => $this->categories(),
            'saved_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * @return array<int, array{id: int, name: string, slug: string}>
     */
    private function categories(): array
    {
        return Category::query()
            ->ordered()
            ->get(['id', 'name', 'slug'])
            ->map(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function payload(): array
    {
        return NavItem::query()
            ->ordered()
            ->with('groups.links')
            ->get()
            ->map(fn (NavItem $item) => [
                'id' => $item->id,
                'label' => $item->label,
                'href' => $item->href,
                'category_id' => $item->category_id,
                'is_visible' => $item->is_visible,
                'promo_title' => $item->promo_title,
                'promo_text' => $item->promo_text,
                'promo_cta' => $item->promo_cta,
                'promo_href' => $item->promo_href,
                'groups' => $item->groups->map(fn ($group) => [
                    'id' => $group->id,
                    'title' => $group->title,
                    'links' => $group->links->map(fn ($link) => [
                        'id' => $link->id,
                        'label' => $link->label,
                        'href' => $link->href,
                        'category_id' => $link->category_id,
                    ])->all(),
                ])->all(),
            ])
            ->all();
    }
}
