<?php

namespace App\Support;

use App\Models\Category;
use App\Models\NavItem;
use Illuminate\Support\Collection;

/**
 * The category selector the seller sees: menu sections, their groups and the
 * leaf categories under them. The Telegram extraction prompt uses the same
 * tree, so the AI can only suggest a category the owner can actually pick.
 */
class StoreCategoryTree
{
    /** @return list<array{id: int, label: string, groups: list<array{id: int, title: string, categories: list<array{id: int, name: string, slug: string}>}>, categories: list<array{id: int, name: string, slug: string}>}> */
    public function sections(): array
    {
        return NavItem::query()
            ->visible()
            ->ordered()
            ->with(['category', 'groups.links.category'])
            ->get()
            ->map(function (NavItem $item) {
                $groups = $item->groups
                    ->map(function ($group) {
                        $categories = $group->links
                            ->map(fn ($link) => $link->category)
                            ->filter()
                            ->unique('id')
                            ->values();

                        return [
                            'id' => $group->id,
                            'title' => $group->title ?? '',
                            'categories' => $categories
                                ->map(fn (Category $category) => $this->category($category))
                                ->all(),
                        ];
                    })
                    ->filter(fn (array $group) => $group['categories'] !== [])
                    ->values();

                $direct = $item->category ? [$this->category($item->category)] : [];

                if ($groups->isEmpty() && $direct === []) {
                    return null;
                }

                return [
                    'id' => $item->id,
                    'label' => $item->label,
                    'groups' => $groups->all(),
                    'categories' => $direct,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * One line per category, grouped by its section and group. Deduplicated
     * by category id because a category may be linked from several places.
     *
     * @return list<string>
     */
    public function promptLines(): array
    {
        $lines = [];
        $seen = [];

        foreach ($this->sections() as $section) {
            foreach ($section['categories'] as $category) {
                $this->addPromptLine($lines, $seen, $category, $section['label']);
            }

            foreach ($section['groups'] as $group) {
                foreach ($group['categories'] as $category) {
                    $path = $section['label'];
                    if (($group['title'] ?? '') !== '') {
                        $path .= ' > '.$group['title'];
                    }
                    $this->addPromptLine($lines, $seen, $category, $path);
                }
            }
        }

        return $lines;
    }

    /** @return list<int> */
    public function ids(): array
    {
        return $this->byId()->keys()->map(fn ($id) => (int) $id)->all();
    }

    /** @return Collection<int, array{id: int, name: string, slug: string}> */
    public function byId(): Collection
    {
        $categories = collect();

        foreach ($this->sections() as $section) {
            foreach ([$section['categories'], ...array_column($section['groups'], 'categories')] as $group) {
                foreach ($group as $category) {
                    $categories->put($category['id'], $category);
                }
            }
        }

        return $categories;
    }

    /** @return array{id: int, name: string, slug: string} */
    private function category(Category $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'slug' => $category->slug,
        ];
    }

    /**
     * @param  list<string>  $lines
     * @param  array<int, bool>  $seen
     * @param  array{id: int, name: string, slug: string}  $category
     */
    private function addPromptLine(array &$lines, array &$seen, array $category, string $path): void
    {
        if (isset($seen[$category['id']])) {
            return;
        }

        $seen[$category['id']] = true;
        $lines[] = $category['id'].': '.$path.' > '.$category['name'];
    }
}
