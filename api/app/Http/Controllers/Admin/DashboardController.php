<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HeroSlide;
use App\Models\NavGroup;
use App\Models\NavItem;
use App\Models\TopBarMessage;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $groupSizes = NavGroup::query()
            ->withCount('links')
            ->orderBy('position')
            ->orderBy('id')
            ->pluck('links_count')
            ->map(fn ($count) => (int) $count)
            ->all();

        return view('admin.dashboard', [
            'navItemCount' => NavItem::count(),
            'hiddenItemCount' => NavItem::where('is_visible', false)->count(),
            'topBarMessageCount' => TopBarMessage::count(),
            'activeMessageCount' => TopBarMessage::where('is_active', true)->count(),
            'groupCount' => count($groupSizes),
            'linkCount' => array_sum($groupSizes),
            'groupSizes' => $groupSizes,
            'navPreview' => NavItem::visible()->ordered()->pluck('label'),
            'firstMessage' => TopBarMessage::active()->ordered()->first(),
            'heroSlideCount' => HeroSlide::count(),
            'heroVisibleCount' => HeroSlide::where('is_visible', true)->count(),
            'firstHero' => HeroSlide::visible()->ordered()->with('books')->first(),
        ]);
    }
}
