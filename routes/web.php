<?php

use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\MenuItemController;
use App\Http\Controllers\Admin\TopBarMessageController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [LoginController::class, 'create'])->name('login');
        Route::post('login', [LoginController::class, 'store'])->name('login.store');
    });

    Route::middleware('auth')->group(function () {
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

        Route::get('/', DashboardController::class)->name('dashboard');

        Route::resource('menu', MenuItemController::class)
            ->except('show')
            ->parameters(['menu' => 'menuItem']);

        Route::post('menu/{menuItem}/move/{direction}', [MenuItemController::class, 'move'])
            ->whereIn('direction', ['up', 'down'])
            ->name('menu.move');

        Route::resource('topbar', TopBarMessageController::class)
            ->except('show')
            ->parameters(['topbar' => 'message']);

        Route::post('topbar/{message}/move/{direction}', [TopBarMessageController::class, 'move'])
            ->whereIn('direction', ['up', 'down'])
            ->name('topbar.move');
    });
});
