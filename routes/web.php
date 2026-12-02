<?php

use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\AuthorController;
use App\Http\Controllers\Admin\BookController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\LibraryController;
use App\Http\Controllers\Admin\MenuItemController;
use App\Http\Controllers\Admin\ReviewController;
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

        Route::get('menu', [MenuItemController::class, 'index'])->name('menu.index');
        Route::get('menu/data', [MenuItemController::class, 'data'])->name('menu.data');
        Route::put('menu/data', [MenuItemController::class, 'save'])->name('menu.save');

        Route::resource('categories', CategoryController::class)->except(['show']);
        Route::resource('libraries', LibraryController::class)->except(['show']);
        Route::resource('books', BookController::class)->except(['show']);

        Route::get('reviews', [ReviewController::class, 'index'])->name('reviews.index');
        Route::get('reviews/{book}', [ReviewController::class, 'show'])->name('reviews.show');
        Route::post('reviews/{book}/accept', [ReviewController::class, 'accept'])->name('reviews.accept');
        Route::post('reviews/{book}/reject', [ReviewController::class, 'reject'])->name('reviews.reject');
        Route::get('authors/search', [AuthorController::class, 'search'])->name('authors.search');
        Route::resource('authors', AuthorController::class)->except(['show']);

        Route::get('topbar', [TopBarMessageController::class, 'index'])->name('topbar.index');
        Route::get('topbar/data', [TopBarMessageController::class, 'data'])->name('topbar.data');
        Route::put('topbar/data', [TopBarMessageController::class, 'save'])->name('topbar.save');
    });
});
