<?php

namespace App\Support;

use DOMDocument;
use DOMXPath;

/**
 * Reads the author index at https://shamela.ws/authors.
 * Each entry is a link to /author/{id}; the link text is the display name.
 */
class ShamelaAuthors
{
    public const SOURCE = 'shamila.ws';

    public const INDEX_URL = 'https://shamela.ws/authors';

    /**
     * @return array<int, array{source_id: string, display_name: string}>
     */
    public static function parse(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        $previous = libxml_use_internal_errors(true);

        $document = new DOMDocument;
        $document->loadHTML(
            '<?xml encoding="UTF-8">'.$html,
            LIBXML_NOWARNING | LIBXML_NOERROR
        );

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $nodes = (new DOMXPath($document))->query('//a[contains(@href, "/author/")]');

        if ($nodes === false) {
            return [];
        }

        $authors = [];

        foreach ($nodes as $node) {
            if (preg_match('#(?:https?://[^/]+)?/author/(\d+)#', $node->getAttribute('href'), $matches) !== 1) {
                continue;
            }

            $name = trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');

            // Some entries are placeholders such as "-"; a name needs at
            // least one letter or number to be useful.
            if (preg_match('/[\p{L}\p{N}]/u', $name) !== 1) {
                continue;
            }

            // The index can render the same author twice (for example in a
            // letter heading and its list); keep the first occurrence.
            $authors[$matches[1]] ??= [
                'source_id' => $matches[1],
                'display_name' => $name,
            ];
        }

        return array_values($authors);
    }
}
