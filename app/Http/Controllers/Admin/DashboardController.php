<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NavItem;
use App\Models\TopBarMessage;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.dashboard', [
            'navItemCount' => NavItem::count(),
            'hiddenItemCount' => NavItem::where('is_visible', false)->count(),
            'topBarMessageCount' => TopBarMessage::count(),
            'activeMessageCount' => TopBarMessage::where('is_active', true)->count(),
            'navPreview' => NavItem::visible()->ordered()->pluck('label'),
            'firstMessage' => TopBarMessage::active()->ordered()->first(),
        ]);
    }
}
