<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Resolves a stored media path to a URL the storefront can load.
 * Absolute URLs (the seeded placeholders) pass through unchanged.
 */
class Media
{
    public static function url(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        if (preg_match('#^https?://#i', $path) === 1) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }

    /** Removes a stored file; absolute URLs (seed placeholders) are left alone. */
    public static function delete(?string $path): void
    {
        if (blank($path) || preg_match('#^https?://#i', $path) === 1) {
            return;
        }

        Storage::disk('public')->delete($path);
    }
}
