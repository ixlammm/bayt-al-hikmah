<?php

use App\Http\Controllers\Admin\AdvancedController;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\AuthorController;
use App\Http\Controllers\Admin\BookController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CrowdSecAdminController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\HeroSlideController;
use App\Http\Controllers\Admin\IpGuardAdminController;
use App\Http\Controllers\Admin\LibraryController;
use App\Http\Controllers\Admin\MenuItemController;
use App\Http\Controllers\Admin\ReviewController;
use App\Http\Controllers\Admin\TopBarMessageController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureIpIsAllowed;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

Route::prefix('admin')->middleware(EnsureIpIsAllowed::class)->name('admin.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [LoginController::class, 'create'])->name('login');
        Route::post('login', [LoginController::class, 'store'])->name('login.store');
    });

    Route::middleware(['auth', EnsureAccountIsActive::class])->group(function () {
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

        Route::get('/', DashboardController::class)->name('dashboard');

        Route::middleware('permission:menu')->group(function () {
            Route::get('menu', [MenuItemController::class, 'index'])->name('menu.index');
            Route::get('menu/data', [MenuItemController::class, 'data'])->name('menu.data');
            Route::put('menu/data', [MenuItemController::class, 'save'])->name('menu.save');
        });

        Route::middleware('permission:topbar')->group(function () {
            Route::get('topbar', [TopBarMessageController::class, 'index'])->name('topbar.index');
            Route::get('topbar/data', [TopBarMessageController::class, 'data'])->name('topbar.data');
            Route::put('topbar/data', [TopBarMessageController::class, 'save'])->name('topbar.save');
        });

        Route::middleware('permission:hero')->prefix('hero-slides')->name('hero-slides.')->group(function () {
            Route::get('/', [HeroSlideController::class, 'index'])->name('index');
            Route::get('data', [HeroSlideController::class, 'data'])->name('data');
            Route::put('data', [HeroSlideController::class, 'save'])->name('save');
            Route::post('media', [HeroSlideController::class, 'upload'])->name('media');
            Route::delete('media', [HeroSlideController::class, 'deleteMedia'])->name('media.destroy');
        });

        Route::middleware('permission:categories')->group(function () {
            Route::resource('categories', CategoryController::class)->except(['show']);
        });

        Route::middleware('permission:libraries')->group(function () {
            Route::resource('libraries', LibraryController::class)->except(['show']);
        });

        Route::middleware('permission:books')->group(function () {
            Route::resource('books', BookController::class)->except(['show']);
        });

        Route::middleware('permission:reviews')->group(function () {
            Route::get('reviews', [ReviewController::class, 'index'])->name('reviews.index');
            Route::get('reviews/{book}', [ReviewController::class, 'show'])->name('reviews.show');
            Route::post('reviews/{book}/accept', [ReviewController::class, 'accept'])->name('reviews.accept');
            Route::post('reviews/{book}/reject', [ReviewController::class, 'reject'])->name('reviews.reject');
        });

        Route::middleware('permission:authors')->group(function () {
            Route::get('authors/search', [AuthorController::class, 'search'])->name('authors.search');
            Route::resource('authors', AuthorController::class)->except(['show']);
        });

        Route::prefix('advanced')->group(function () {
            Route::get('/', [AdvancedController::class, 'index'])->name('advanced.index');

            Route::middleware('permission:users')->group(function () {
                Route::resource('users', UserController::class)->except(['show']);
            });

            Route::middleware('permission:ipguard')->prefix('ipguard')->name('ipguard.')->group(function () {
                Route::get('/', [IpGuardAdminController::class, 'index'])->name('index');
                Route::get('lookup', [IpGuardAdminController::class, 'lookup'])->name('lookup');
                Route::get('ip/{ip}', [IpGuardAdminController::class, 'show'])->name('show')->where('ip', '[^/]+');
            });

            Route::middleware('permission:crowdsec')->prefix('crowdsec')->name('crowdsec.')->group(function () {
                Route::get('/', [CrowdSecAdminController::class, 'index'])->name('index');
            });
        });
    });
});
