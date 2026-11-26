<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NavItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MenuItemController extends Controller
{
    public function index(): View
    {
        return view('admin.menu.index', [
            'items' => NavItem::query()->ordered()->withCount('groups')->get(),
            'totalItems' => NavItem::count(),
        ]);
    }

    public function create(): View
    {
        $item = new NavItem(['is_visible' => true]);

        return view('admin.menu.form', [
            'item' => $item,
            'groups' => collect(),
            'action' => route('admin.menu.store'),
            'method' => 'POST',
            'title' => __('admin.menu.create_title'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $item = DB::transaction(function () use ($data) {
            $item = NavItem::create([
                ...$this->itemAttributes($data),
                'position' => (NavItem::max('position') ?? -1) + 1,
            ]);

            $this->syncGroups($item, $data['groups'] ?? []);

            return $item;
        });

        return redirect()
            ->route('admin.menu.index')
            ->with('status', __('admin.flash.menu_created', ['label' => $item->label]));
    }

    public function edit(NavItem $menuItem): View
    {
        $menuItem->load('groups.links');

        return view('admin.menu.form', [
            'item' => $menuItem,
            'groups' => $menuItem->groups,
            'action' => route('admin.menu.update', $menuItem),
            'method' => 'PUT',
            'title' => __('admin.menu.edit_title', ['label' => $menuItem->label]),
        ]);
    }

    public function update(Request $request, NavItem $menuItem): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($data, $menuItem) {
            $menuItem->update($this->itemAttributes($data));
            $this->syncGroups($menuItem, $data['groups'] ?? []);
        });

        return redirect()
            ->route('admin.menu.index')
            ->with('status', __('admin.flash.menu_updated', ['label' => $menuItem->label]));
    }

    public function destroy(NavItem $menuItem): RedirectResponse
    {
        $label = $menuItem->label;
        $menuItem->delete();

        return redirect()
            ->route('admin.menu.index')
            ->with('status', __('admin.flash.menu_deleted', ['label' => $label]));
    }

    public function move(Request $request, NavItem $menuItem, string $direction): RedirectResponse
    {
        abort_unless(in_array($direction, ['up', 'down'], true), 404);

        DB::transaction(function () use ($menuItem, $direction) {
            $items = NavItem::query()->ordered()->get()->values();
            $index = $items->search(fn (NavItem $item) => $item->is($menuItem));
            $target = $direction === 'up' ? $index - 1 : $index + 1;

            if ($index === false || $target < 0 || $target >= $items->count()) {
                return;
            }

            $ordered = $items->all();
            [$ordered[$index], $ordered[$target]] = [$ordered[$target], $ordered[$index]];

            foreach ($ordered as $position => $item) {
                if ($item->position !== $position) {
                    $item->update(['position' => $position]);
                }
            }
        });

        return redirect()->route('admin.menu.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'href' => ['nullable', 'string', 'max:255'],
            'is_visible' => ['nullable', 'boolean'],
            'promo_title' => ['nullable', 'string', 'max:150'],
            'promo_text' => ['nullable', 'string', 'max:255'],
            'promo_cta' => ['nullable', 'string', 'max:100'],
            'promo_href' => ['nullable', 'string', 'max:255'],
            'groups' => ['nullable', 'array'],
            'groups.*.title' => ['nullable', 'string', 'max:100'],
            'groups.*.links' => ['nullable', 'array'],
            'groups.*.links.*.label' => ['nullable', 'string', 'max:100'],
            'groups.*.links.*.href' => ['nullable', 'string', 'max:255'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function itemAttributes(array $data): array
    {
        $hasPromo = filled($data['promo_title'] ?? null) || filled($data['promo_cta'] ?? null);

        return [
            'label' => trim($data['label']),
            'href' => filled($data['href'] ?? null) ? trim($data['href']) : null,
            'is_visible' => (bool) ($data['is_visible'] ?? false),
            'promo_title' => $hasPromo ? ($data['promo_title'] ?? null) : null,
            'promo_text' => $hasPromo ? ($data['promo_text'] ?? null) : null,
            'promo_cta' => $hasPromo ? ($data['promo_cta'] ?? null) : null,
            'promo_href' => $hasPromo && filled($data['promo_href'] ?? null) ? $data['promo_href'] : null,
        ];
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $groups
     */
    private function syncGroups(NavItem $item, array $groups): void
    {
        $item->groups()->delete();

        $position = 0;

        foreach ($groups as $group) {
            $title = trim((string) ($group['title'] ?? ''));
            $links = collect($group['links'] ?? [])
                ->filter(fn ($link) => filled($link['label'] ?? null))
                ->values();

            if ($title === '' && $links->isEmpty()) {
                continue;
            }

            $navGroup = $item->groups()->create([
                'title' => $title === '' ? null : $title,
                'position' => $position++,
            ]);

            $navGroup->links()->createMany(
                $links->map(fn ($link, $index) => [
                    'label' => trim($link['label']),
                    'href' => filled($link['href'] ?? null) ? trim($link['href']) : null,
                    'position' => $index,
                ])->all()
            );
        }
    }
}
