<?php

namespace App\Services;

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
            ->with('groups.links')
            ->get()
            ->map(fn (NavItem $item) => [
                'label' => $item->label,
                'href' => filled($item->href) ? $item->href : '#',
                'groups' => $item->groups
                    ->filter(fn ($group) => $group->links->isNotEmpty())
                    ->map(fn ($group) => [
                        'title' => filled($group->title) ? $group->title : null,
                        'links' => $group->links
                            ->map(fn ($link) => [
                                'label' => $link->label,
                                'href' => filled($link->href) ? $link->href : '#',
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
