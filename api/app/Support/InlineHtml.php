<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Cleans the small subset of inline HTML allowed in CMS copy (top bar messages).
 * Anything outside the allowlist is unwrapped or dropped, and link targets are
 * restricted to http(s), mailto and in-site paths.
 */
class InlineHtml
{
    private const ALLOWED_TAGS = ['strong', 'b', 'em', 'i', 'u', 'span', 'br', 'a'];

    /** Tags whose whole subtree is dropped rather than unwrapped. */
    private const DROP_TAGS = ['script', 'style', 'iframe', 'object', 'embed', 'noscript', 'template', 'svg', 'math'];

    private const ALLOWED_LINK_SCHEMES = ['http://', 'https://', 'mailto:', '/', '#'];

    public static function clean(?string $html): string
    {
        $html = trim((string) $html);

        if ($html === '') {
            return '';
        }

        $root = self::parse($html);

        if (! $root) {
            return e(strip_tags($html));
        }

        self::walk($root);

        $output = '';

        foreach ($root->childNodes as $child) {
            $output .= $root->ownerDocument->saveHTML($child);
        }

        return trim($output);
    }

    /**
     * Turns the inline HTML produced before the rich text editor into Markdown,
     * so existing top bar messages open cleanly in the editor.
     */
    public static function toMarkdown(?string $html): string
    {
        $html = trim((string) $html);

        if ($html === '') {
            return '';
        }

        $root = self::parse($html);

        if (! $root) {
            return trim(strip_tags($html));
        }

        $markdown = self::nodeToMarkdown($root);

        return trim((string) preg_replace('/\s+/u', ' ', $markdown));
    }

    private static function parse(string $html): ?DOMElement
    {
        $document = new DOMDocument;

        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="utf-8"?><div id="root">'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $document->getElementById('root');
    }

    private static function walk(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROP_TAGS, true)) {
                $child->parentNode?->removeChild($child);

                continue;
            }

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                self::walk($child);
                self::unwrap($child);

                continue;
            }

            self::cleanAttributes($child, $tag);
            self::walk($child);
        }
    }

    private static function nodeToMarkdown(DOMNode $node): string
    {
        $output = '';

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $output .= $child->nodeValue;

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);
            $inner = self::nodeToMarkdown($child);

            $output .= match ($tag) {
                'strong', 'b' => '**'.$inner.'**',
                'em', 'i' => '*'.$inner.'*',
                'a' => filled($child->getAttribute('href'))
                    ? '['.$inner.']('.$child->getAttribute('href').')'
                    : $inner,
                'br' => ' ',
                default => $inner,
            };
        }

        return $output;
    }

    private static function cleanAttributes(DOMElement $element, string $tag): void
    {
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->nodeName);

            $keep = $tag === 'a'
                && $name === 'href'
                && self::isSafeHref($attribute->nodeValue);

            if (! $keep) {
                $element->removeAttribute($attribute->nodeName);
            }
        }
    }

    private static function isSafeHref(?string $href): bool
    {
        $href = trim((string) $href);

        foreach (self::ALLOWED_LINK_SCHEMES as $scheme) {
            if (str_starts_with(strtolower($href), $scheme)) {
                return true;
            }
        }

        return false;
    }

    private static function unwrap(DOMElement $element): void
    {
        $parent = $element->parentNode;

        if (! $parent) {
            return;
        }

        while ($element->firstChild) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }
}
