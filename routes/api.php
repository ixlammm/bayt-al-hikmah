<?php

use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\SiteContentController;
use App\Http\Controllers\Api\StoreController;
use Illuminate\Support\Facades\Route;

// Public read-only content for the storefront.
Route::get('site', SiteContentController::class)->name('api.site');
Route::get('categories/{slug}', CategoryController::class)->name('api.categories.show');

// The signed-in seller's store, authenticated with a Firebase ID token.
Route::middleware('firebase')->group(function () {
    Route::get('store', [StoreController::class, 'show'])->name('api.store.show');
    Route::post('store', [StoreController::class, 'store'])->name('api.store.store');
});
