<?php

namespace App\Support;

use League\CommonMark\CommonMarkConverter;

/**
 * Renders the rich-text (Markdown) fields edited in the admin. Raw HTML is
 * stripped and unsafe links are removed, so the result is safe to print.
 */
class RichText
{
    public static function toHtml(?string $markdown): string
    {
        if (blank($markdown)) {
            return '';
        }

        $converter = new CommonMarkConverter([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
        ]);

        return trim($converter->convert($markdown)->getContent());
    }
}
