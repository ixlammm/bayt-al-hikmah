<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Builds a tiny inline data-URL preview of a book cover. The frontend shows
 * it as a blurred background while the full cover image downloads.
 */
class CoverBlur
{
    public static function forPath(?string $path): ?string
    {
        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $path) === 1) {
            return null;
        }

        if (! extension_loaded('gd') || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        try {
            if (! Storage::disk('public')->exists($path)) {
                return null;
            }

            $bytes = Storage::disk('public')->get($path);

            if (! is_string($bytes) || $bytes === '') {
                return null;
            }

            $info = @getimagesizefromstring($bytes);

            if ($info === false) {
                return null;
            }

            [$sourceWidth, $sourceHeight] = $info;

            if ($sourceWidth <= 0 || $sourceHeight <= 0 || $sourceWidth * $sourceHeight > 40_000_000) {
                return null;
            }

            $source = @imagecreatefromstring($bytes);

            if ($source === false) {
                return null;
            }

            if (! imageistruecolor($source)) {
                @imagepalettetotruecolor($source);
            }

            $width = max(8, min(32, (int) config('catalogue.cover_blur_width', 16)));
            $height = max(1, (int) round($sourceHeight * $width / $sourceWidth));
            $small = imagecreatetruecolor($width, $height);

            if ($small === false) {
                imagedestroy($source);

                return null;
            }

            $background = imagecolorallocate($small, 245, 242, 235);
            imagefill($small, 0, 0, $background);
            imagecopyresampled($small, $source, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);
            imagedestroy($source);
            imagefilter($small, IMG_FILTER_GAUSSIAN_BLUR);

            ob_start();
            imagejpeg($small, null, 45);
            $jpeg = ob_get_clean();
            imagedestroy($small);

            if (! is_string($jpeg) || $jpeg === '') {
                return null;
            }

            return 'data:image/jpeg;base64,'.base64_encode($jpeg);
        } catch (Throwable) {
            return null;
        }
    }
}
