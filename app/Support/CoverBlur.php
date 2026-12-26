<?php

namespace App\Support;

use GdImage;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Builds a tiny inline blurred preview of a book cover. The frontend shows
 * it behind the full cover image while it downloads.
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

            $width = max(16, min(96, (int) config('catalogue.cover_blur_width', 48)));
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

            // A true separable Gaussian convolution; GD's built-in filter is
            // only a weak approximation and leaves detail looking pixelated.
            self::gaussianBlur($small, $width, $height, max(2.0, $width / 16));

            $encoded = null;
            $mime = 'image/webp';

            if (function_exists('imagewebp')) {
                ob_start();
                $ok = imagewebp($small, null, 80);
                $candidate = ob_get_clean();
                if ($ok && is_string($candidate) && $candidate !== '') {
                    $encoded = $candidate;
                }
            }

            if ($encoded === null) {
                $mime = 'image/jpeg';
                ob_start();
                $ok = imagejpeg($small, null, 80);
                $candidate = ob_get_clean();
                if ($ok && is_string($candidate) && $candidate !== '') {
                    $encoded = $candidate;
                }
            }

            imagedestroy($small);

            if ($encoded === null) {
                return null;
            }

            return 'data:'.$mime.';base64,'.base64_encode($encoded);
        } catch (Throwable) {
            return null;
        }
    }

    private static function gaussianBlur(GdImage $image, int $width, int $height, float $sigma): void
    {
        $radius = max(1, (int) ceil($sigma * 3));
        $kernel = [];
        $sum = 0.0;

        for ($i = -$radius; $i <= $radius; $i++) {
            $weight = exp(-($i * $i) / (2 * $sigma * $sigma));
            $kernel[$i + $radius] = $weight;
            $sum += $weight;
        }

        foreach ($kernel as $index => $weight) {
            $kernel[$index] = $weight / $sum;
        }

        $pixels = [];
        for ($y = 0; $y < $height; $y++) {
            $row = [];
            for ($x = 0; $x < $width; $x++) {
                $rgb = imagecolorat($image, $x, $y);
                $row[$x] = [($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF];
            }
            $pixels[$y] = $row;
        }

        $xSamples = self::sampleIndices($width, $radius);
        $ySamples = self::sampleIndices($height, $radius);

        $horizontal = [];
        for ($y = 0; $y < $height; $y++) {
            $row = $pixels[$y];
            $blurred = [];
            for ($x = 0; $x < $width; $x++) {
                $r = 0.0;
                $g = 0.0;
                $b = 0.0;
                $samples = $xSamples[$x];
                foreach ($kernel as $k => $weight) {
                    $pixel = $row[$samples[$k]];
                    $r += $pixel[0] * $weight;
                    $g += $pixel[1] * $weight;
                    $b += $pixel[2] * $weight;
                }
                $blurred[$x] = [$r, $g, $b];
            }
            $horizontal[$y] = $blurred;
        }

        for ($y = 0; $y < $height; $y++) {
            $samples = $ySamples[$y];
            for ($x = 0; $x < $width; $x++) {
                $r = 0.0;
                $g = 0.0;
                $b = 0.0;
                foreach ($kernel as $k => $weight) {
                    $pixel = $horizontal[$samples[$k]][$x];
                    $r += $pixel[0] * $weight;
                    $g += $pixel[1] * $weight;
                    $b += $pixel[2] * $weight;
                }
                $red = max(0, min(255, (int) round($r)));
                $green = max(0, min(255, (int) round($g)));
                $blue = max(0, min(255, (int) round($b)));
                imagesetpixel($image, $x, $y, ($red << 16) | ($green << 8) | $blue);
            }
        }
    }

    /** @return array<int, list<int>> */
    private static function sampleIndices(int $length, int $radius): array
    {
        $indices = [];
        for ($position = 0; $position < $length; $position++) {
            $samples = [];
            for ($offset = -$radius; $offset <= $radius; $offset++) {
                $samples[] = max(0, min($length - 1, $position + $offset));
            }
            $indices[$position] = $samples;
        }

        return $indices;
    }
}
