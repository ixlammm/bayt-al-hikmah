<?php

namespace App\Services;

use App\Models\Category;
use App\Models\NavItem;
use App\Models\TopBarMessage;

/**
 * Builds the payload the storefront reads from `GET /api/site`.
 */
class SiteContent
{
    /**
     * @return array{nav: array<int, array<string, mixed>>, topBar: array<int, string>}
     */
    public static function payload(): array
    {
        return [
            'nav' => self::navigation(),
            'topBar' => self::topBarMessages(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function navigation(): array
    {
        return NavItem::query()
            ->visible()
            ->ordered()
            ->with(['category', 'groups.links.category'])
            ->get()
            ->map(fn (NavItem $item) => [
                'label' => $item->label,
                'href' => self::href($item->category, $item->href),
                'groups' => $item->groups
                    ->filter(fn ($group) => $group->links->isNotEmpty())
                    ->map(fn ($group) => [
                        'title' => filled($group->title) ? $group->title : null,
                        'links' => $group->links
                            ->map(fn ($link) => [
                                'label' => $link->label,
                                'href' => self::href($link->category, $link->href),
                            ])
                            ->all(),
                    ])
                    ->values()
                    ->all(),
                'promo' => $item->hasPromo() ? [
                    'title' => $item->promo_title,
                    'text' => $item->promo_text,
                    'cta' => $item->promo_cta,
                    'href' => filled($item->promo_href) ? $item->promo_href : '#',
                ] : null,
            ])
            ->values()
            ->all();
    }

    /**
     * A menu entry pointed at a category navigates to /slug; otherwise the
     * stored href is used, falling back to "#" for unfinished links.
     */
    private static function href(?Category $category, ?string $href): string
    {
        if ($category instanceof Category) {
            return $category->url();
        }

        return filled($href) ? $href : '#';
    }

    /**
     * @return array<int, string>
     */
    public static function topBarMessages(): array
    {
        return TopBarMessage::query()
            ->active()
            ->ordered()
            ->pluck('content')
            ->all();
    }
}
