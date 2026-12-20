<?php

use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\IpCheckController;
use App\Http\Controllers\Api\SiteContentController;
use App\Http\Controllers\Api\StoreBookController;
use App\Http\Controllers\Api\StoreController;
use App\Http\Controllers\Api\StoreImportController;
use App\Http\Controllers\Api\StorePointsController;
use Illuminate\Support\Facades\Route;

// Public read-only content for the storefront.
Route::get('site', SiteContentController::class)->name('api.site');
Route::get('categories/{slug}', CategoryController::class)->name('api.categories.show');

// Diagnostic: the current request's ipguard verdict (uses the Cloudflare headers).
Route::get('ip-check', IpCheckController::class)->name('api.ip-check');

// Seller registration (creating or completing a store) is a sensitive action:
// the ipguard check runs before the Firebase auth check.
Route::post('store', [StoreController::class, 'store'])
    ->middleware(['ipguard', 'firebase'])
    ->name('api.store.store');

// The signed-in seller's store, authenticated with a Firebase ID token.
Route::middleware('firebase')->group(function () {
    Route::get('store', [StoreController::class, 'show'])->name('api.store.show');

    Route::get('store/books', [StoreBookController::class, 'index'])->name('api.store.books.index');
    Route::get('store/books/meta', [StoreBookController::class, 'meta'])->name('api.store.books.meta');
    Route::get('store/authors', [StoreBookController::class, 'authors'])->name('api.store.authors');
    Route::get('store/points', StorePointsController::class)->name('api.store.points');
    Route::get('store/imports', [StoreImportController::class, 'index'])->name('api.store.imports.index');
    Route::post('store/imports', [StoreImportController::class, 'store'])->name('api.store.imports.store');
    Route::get('store/imports/{import}', [StoreImportController::class, 'show'])->name('api.store.imports.show');
    Route::post('store/imports/{import}/confirm', [StoreImportController::class, 'confirm'])->name('api.store.imports.confirm');
    Route::delete('store/imports/{import}', [StoreImportController::class, 'cancel'])->name('api.store.imports.cancel');
    Route::post('store/books', [StoreBookController::class, 'store'])->name('api.store.books.store');
    Route::post('store/books/{book}/status', [StoreBookController::class, 'status'])->name('api.store.books.status');
    Route::get('store/books/{book}', [StoreBookController::class, 'show'])->name('api.store.books.show');
    Route::put('store/books/{book}', [StoreBookController::class, 'update'])->name('api.store.books.update');
    Route::delete('store/books/{book}', [StoreBookController::class, 'destroy'])->name('api.store.books.destroy');
});
