<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Support;

use Dom\Element;
use Dom\HTMLDocument;

/**
 * Whether an HTML template is a still page: it runs nothing and loads nothing.
 * The page is parsed the way a browser parses it, and what is not listed here is
 * refused. A reference is an anchor in the same page or an inline picture or
 * font, judged by its bytes.
 */
final readonly class InertHtml
{
    /** Text, tables and vector drawing: what a document or a converter writes. */
    private const array ELEMENTS = [
        'html', 'head', 'title', 'meta', 'style', 'body',
        'div', 'span', 'p', 'br', 'hr', 'wbr', 'a', 'img',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'dl', 'dt', 'dd',
        'table', 'caption', 'colgroup', 'col', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
        'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'del', 'ins', 'small', 'big', 'sub', 'sup',
        'font', 'center', 'blockquote', 'q', 'cite', 'pre', 'code', 'time', 'abbr', 'mark', 'address',
        'section', 'article', 'header', 'footer', 'main', 'nav', 'aside', 'figure', 'figcaption', 'label',
        'svg', 'g', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'tspan',
        'defs', 'desc', 'symbol', 'use', 'image', 'clippath', 'mask', 'pattern', 'lineargradient',
        'radialgradient', 'stop',
    ];

    /** Many times a long converted document. */
    private const int MAX_TAGS = 100_000;

    /** Each of these makes a request on its own or carries a page of its own. */
    private const array FORBIDDEN_ATTRIBUTES = ['srcset', 'srcdoc', 'ping'];

    private const array URL_ATTRIBUTES = ['src', 'href', 'background'];

    /** Attributes whose value is read as CSS, SVG presentation ones included. */
    private const array CSS_ATTRIBUTES = [
        'style', 'fill', 'stroke', 'filter', 'mask', 'cursor', 'clip-path',
        'marker', 'marker-start', 'marker-mid', 'marker-end',
    ];

    /** A backslash can spell any of the others, or `url`, as an escape. */
    private const string UNSAFE_CSS = '~\\\\|@import|expression\s*\(|-moz-binding|(?:image-set|image|cross-fade|src)\s*\(~i';

    /** A well-formed `url()` with its target, or else a bare one, which is refused. */
    private const string CSS_URL = '~url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)"\']*))\s*\)|url\(~i';

    private const string DATA_URI = '~^data:(?:image/(?:png|jpe?g|gif|webp)|font/[a-z0-9.+-]+|application/(?:x-)?font-[a-z0-9.+-]+);base64,~i';

    private const array PICTURES = [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP];

    /** WOFF, WOFF2, TrueType, OpenType and collection signatures. */
    private const array FONT_SIGNATURES = ['wOFF', 'wOF2', "\0\1\0\0", 'true', 'OTTO', 'ttcf'];

    public function accepts(string $html): bool
    {
        if (preg_match('~^\s*(?:<!doctype html|<html[\s>])~i', $html) !== 1 || stripos($html, '<?php') !== false) {
            return false;
        }

        // Parsing costs memory by the node, so it is not started on a page this dense.
        if (substr_count($html, '<') > self::MAX_TAGS) {
            return false;
        }

        // The encoding is fixed, and `<meta>` may not name another one.
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');

        foreach ($document->querySelectorAll('*') as $element) {
            if (! $this->isStill($element)) {
                return false;
            }
        }

        return true;
    }

    private function isStill(Element $element): bool
    {
        $tag = strtolower((string) $element->localName);

        if (! in_array($tag, self::ELEMENTS, true)) {
            return false;
        }

        if ($tag === 'meta' && ! $this->isPlainMeta($element)) {
            return false;
        }

        if ($tag === 'style' && ! $this->isInertCss((string) $element->textContent)) {
            return false;
        }

        foreach ($element->attributes as $attribute) {
            $name = strtolower((string) $attribute->localName);
            $value = (string) $attribute->value;

            // Every attribute that starts with `on` is an event handler.
            if (str_starts_with($name, 'on') || in_array($name, self::FORBIDDEN_ATTRIBUTES, true)) {
                return false;
            }

            if (in_array($name, self::URL_ATTRIBUTES, true) && ! $this->isInertReference($value)) {
                return false;
            }

            if (in_array($name, self::CSS_ATTRIBUTES, true) && ! $this->isInertCss($value)) {
                return false;
            }
        }

        return true;
    }

    /** Only the charset and the viewport: no refresh, cookie or policy. */
    private function isPlainMeta(Element $meta): bool
    {
        $charset = $meta->getAttribute('charset');
        $equivalent = $meta->getAttribute('http-equiv');

        if ($charset !== null && strcasecmp($charset, 'utf-8') !== 0) {
            return false;
        }

        return $equivalent === null
            || (strcasecmp($equivalent, 'content-type') === 0
                && stripos((string) $meta->getAttribute('content'), 'charset=utf-8') !== false);
    }

    private function isInertCss(string $css): bool
    {
        // `!== 0` and `=== false`: a pattern that fails to run must refuse.
        if (preg_match(self::UNSAFE_CSS, $css) !== 0 || preg_match_all(self::CSS_URL, $css, $urls, PREG_SET_ORDER) === false) {
            return false;
        }

        foreach ($urls as $url) {
            // The last group that matched holds the target; a bare `url(` has none.
            if (count($url) === 1 || ! $this->isInertReference($url[count($url) - 1])) {
                return false;
            }
        }

        return true;
    }

    private function isInertReference(string $reference): bool
    {
        // Browsers strip these before reading a URL.
        $reference = trim($reference, "\x00..\x20");

        if ($reference === '' || str_starts_with($reference, '#')) {
            return true;
        }

        if (preg_match(self::DATA_URI, $reference, $prefix) !== 1) {
            return false;
        }

        $bytes = base64_decode(substr($reference, strlen($prefix[0])), true);

        if ($bytes === false) {
            return false;
        }

        // The renderer picks the format from the bytes, so an SVG named a picture is still an SVG.
        return in_array(substr($bytes, 0, 4), self::FONT_SIGNATURES, true)
            || in_array((@getimagesizefromstring($bytes) ?: [2 => null])[2], self::PICTURES, true);
    }
}
