<?php

namespace App\Support\Telegram;

/**
 * Parses what a store owner types into a public channel username. Only
 * username-based channels work with the logged-out web preview; private
 * invite links and numeric channel ids are rejected before any request.
 */
class ChannelName
{
    public static function normalize(string $input): ?string
    {
        $value = trim($input);

        if ($value === '') {
            return null;
        }

        // Links copied from Telegram may carry ?single or #fragment.
        $value = preg_split('/[?#]/', $value, 2)[0] ?? $value;

        if (str_starts_with($value, '@')) {
            $value = substr($value, 1);
        }

        if (preg_match('#^(?:https?://)?(?:www\.)?(?:t\.me|telegram\.me)/(.+)$#i', $value, $matches) === 1) {
            $path = trim($matches[1], '/');
            $segments = explode('/', $path);

            if (($segments[0] ?? '') === 's') {
                array_shift($segments);
            }

            $value = $segments[0] ?? '';

            if ($value === '' || str_starts_with($value, '+') || in_array(strtolower($value), ['joinchat', 'c', 'addstickers'], true)) {
                return null;
            }
        }

        if (preg_match('/^[A-Za-z0-9_]{3,32}$/', $value) !== 1) {
            return null;
        }

        return $value;
    }
}
