<?php

namespace App\Support;

use League\CommonMark\CommonMarkConverter;

/**
 * Converts the Markdown produced by the admin rich text editor into the single
 * line of sanitized inline HTML the storefront top bar renders.
 */
class Markdown
{
    private const BLOCK_TAGS = 'p|li|h[1-6]|blockquote|div|ul|ol|pre|table|tr|td|th|hr';

    public static function toInlineHtml(?string $markdown): string
    {
        $markdown = trim((string) $markdown);

        if ($markdown === '') {
            return '';
        }

        $converter = new CommonMarkConverter([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        $html = (string) $converter->convert($markdown);

        // The top bar is one line: block boundaries become spaces before the
        // sanitizer unwraps those tags.
        $html = (string) preg_replace('#<br\s*/?>#i', ' ', $html);
        $html = (string) preg_replace('#</('.self::BLOCK_TAGS.')>#i', ' </$1>', $html);
        $html = (string) preg_replace('#<('.self::BLOCK_TAGS.')(\s[^>]*)?>#i', ' ', $html);

        $inline = InlineHtml::clean($html);

        return trim((string) preg_replace('/\s+/u', ' ', $inline));
    }
}
