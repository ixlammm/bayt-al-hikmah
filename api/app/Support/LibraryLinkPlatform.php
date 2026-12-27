<?php

namespace App\Support;

/**
 * Recognises the social, maps and website links a library can publish,
 * so the storefront can render the right icon without asking for the platform.
 */
class LibraryLinkPlatform
{
    /** @var array<string, array<int, string>> */
    private const HOSTS = [
        'facebook' => ['facebook.com', 'fb.com', 'm.facebook.com'],
        'instagram' => ['instagram.com', 'instagr.am'],
        'x' => ['x.com', 'twitter.com', 't.co'],
        'youtube' => ['youtube.com', 'youtu.be', 'm.youtube.com'],
        'tiktok' => ['tiktok.com', 'vm.tiktok.com'],
        'snapchat' => ['snapchat.com'],
        'telegram' => ['t.me', 'telegram.me', 'telegram.org'],
        'whatsapp' => ['wa.me', 'whatsapp.com', 'api.whatsapp.com'],
        'linkedin' => ['linkedin.com'],
        'google_maps' => ['maps.google.com', 'maps.app.goo.gl', 'goo.gl', 'google.com', 'g.co'],
    ];

    public static function detect(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }

        $host = parse_url(trim($url), PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        $host = strtolower(preg_replace('/^www\./', '', $host) ?? $host);

        foreach (self::HOSTS as $platform => $hosts) {
            foreach ($hosts as $candidate) {
                if ($host === $candidate || str_ends_with($host, '.'.$candidate)) {
                    // google.com is only Maps when the path points at /maps.
                    if ($candidate === 'google.com' && ! str_contains((string) parse_url($url, PHP_URL_PATH), 'maps')) {
                        continue;
                    }

                    return $platform;
                }
            }
        }

        return null;
    }
}
