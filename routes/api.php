<?php

use App\Http\Controllers\Api\SiteContentController;
use Illuminate\Support\Facades\Route;

// Public read-only content for the storefront.
Route::get('site', SiteContentController::class)->name('api.site');
