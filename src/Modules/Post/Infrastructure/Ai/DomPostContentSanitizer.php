<?php

declare(strict_types=1);

namespace Modules\Post\Infrastructure\Ai;

use DOMDocument;
use DOMElement;
use DOMNode;
use Modules\Post\Domain\Ports\PostHtmlSanitizerPort;

final readonly class DomPostContentSanitizer implements PostHtmlSanitizerPort
{
    /** @var list<string> */
    private const array ALLOWED_TAGS = ['p', 'h2', 'h3', 'ul', 'ol', 'li', 'strong', 'em', 'blockquote', 'a', 'br'];

    /** @var list<string> */
    private const array DROP_CONTENT_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template',
        'xmp', 'plaintext', 'noembed', 'noframes', 'noscript', 'textarea', 'title',
    ];

    public function sanitize(string $html): string
    {
        $document = new DOMDocument;
        $document->preserveWhiteSpace = true;
        $previous = libxml_use_internal_errors(true);

        try {
            $document->loadHTML(
                '<?xml encoding="UTF-8"><div id="post-content">'.$html.'</div>',
                LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
            );

            $wrapper = $document->getElementById('post-content');

            if ($wrapper === null) {
                return '';
            }

            // Snapshot the child list: sanitizeNode() removes or unwraps nodes.
            // Iterating the live DOMNodeList skips the following sibling after
            // a removed node, leaving its attributes unsanitized.
            foreach (iterator_to_array($wrapper->childNodes) as $node) {
                $this->sanitizeNode($node);
            }

            $output = '';

            foreach (iterator_to_array($wrapper->childNodes) as $node) {
                $output .= $document->saveHTML($node);
            }

            return $this->hasReadableText($output) ? $output : '';
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function sanitizeNode(DOMNode $node): void
    {
        if ($node instanceof DOMElement) {
            $tag = strtolower($node->tagName);

            if (in_array($tag, self::DROP_CONTENT_TAGS, true)) {
                $node->parentNode?->removeChild($node);

                return;
            }

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                foreach (iterator_to_array($node->childNodes) as $child) {
                    $this->sanitizeNode($child);
                }

                $this->unwrap($node);

                return;
            }

            foreach (iterator_to_array($node->attributes) as $attribute) {
                if ($tag !== 'a' || $attribute->name !== 'href' || ! $this->safeHref($attribute->value)) {
                    $node->removeAttribute($attribute->name);
                }
            }
        }

        foreach (iterator_to_array($node->childNodes) as $child) {
            $this->sanitizeNode($child);
        }
    }

    private function unwrap(DOMElement $element): void
    {
        $parent = $element->parentNode;

        if ($parent === null) {
            return;
        }

        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }

    private function hasReadableText(string $html): bool
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);
        $normalized = preg_replace(
            '/^[\s\p{Z}\p{Default_Ignorable_Code_Point}]+|[\s\p{Z}\p{Default_Ignorable_Code_Point}]+$/u',
            '',
            $text,
        );

        return $normalized !== null && $normalized !== '';
    }

    private function safeHref(string $href): bool
    {
        $value = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if (
            $value === ''
            || str_starts_with($value, '//')
            || str_contains($value, '\\')
            || preg_match('/[\x00-\x20]/', $value) === 1
        ) {
            return false;
        }

        $scheme = parse_url($value, PHP_URL_SCHEME);

        if ($scheme === false) {
            return false;
        }

        if ($scheme === null) {
            return ! str_starts_with($value, '\\');
        }

        return in_array(strtolower($scheme), ['http', 'https', 'mailto'], true);
    }
}
