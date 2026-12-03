<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Whitelist sanitizer for imported article HTML.
 * Keeps structure (headings, lists, tables, links, images, YouTube/Maps iframes); drops classes, styles, handlers.
 * With $allowWidgets the interactive parts of calculators (form controls, inline <script>/<style>) are kept too.
 */
class HtmlSanitizer
{
    private const TAGS = [
        'p', 'br', 'hr', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup',
        'a', 'img', 'figure', 'figcaption', 'blockquote', 'pre', 'code', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
        'caption', 'div', 'span', 'iframe', 'picture', 'source', 'details', 'summary', 'mark', 'small',
    ];
    private const WIDGET_TAGS = ['form', 'input', 'select', 'option', 'optgroup', 'textarea', 'button', 'label', 'output', 'fieldset', 'legend', 'script', 'style', 'canvas', 'svg', 'path', 'g', 'circle', 'rect', 'line', 'polyline', 'text'];
    private const ATTRS = ['href', 'src', 'srcset', 'alt', 'title', 'colspan', 'rowspan', 'width', 'height', 'loading', 'allowfullscreen', 'frameborder'];
    private const WIDGET_ATTRS = ['id', 'class', 'name', 'type', 'value', 'min', 'max', 'step', 'placeholder', 'for', 'checked', 'selected', 'disabled',
        'readonly', 'required', 'data-*', 'aria-*', 'role', 'style', 'onclick', 'oninput', 'onchange', 'onsubmit', 'viewbox', 'd', 'fill', 'stroke', 'x', 'y', 'cx', 'cy', 'r'];

    public static function clean(string $html, bool $allowWidgets = false, ?callable $rewriteUrl = null): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="__root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        $root = $doc->getElementById('__root');
        if (! $root) {
            return '';
        }
        self::walk($root, $allowWidgets, $rewriteUrl);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        $out = preg_replace('#<(p|div|span)>\s*(&nbsp;|\xc2\xa0)?\s*</\1>#u', '', $out);   // empty wrappers

        return trim($out);
    }

    private static function walk(DOMNode $node, bool $widgets, ?callable $rewrite): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_COMMENT_NODE) {
                $node->removeChild($child);
                continue;
            }
            if (! $child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if ($tag === 'h1') {                                       // the page already has an H1
                $child = self::rename($child, 'h2');
                $tag = 'h2';
            }
            $allowed = in_array($tag, self::TAGS, true) || ($widgets && in_array($tag, self::WIDGET_TAGS, true));
            if (! $allowed) {
                if (in_array($tag, ['script', 'style', 'noscript', 'form', 'button', 'input', 'select', 'textarea', 'nav', 'header', 'footer', 'svg', 'object', 'embed'], true)) {
                    $node->removeChild($child);                        // drop with content
                } else {
                    while ($child->firstChild) {                       // unwrap unknown tags, keep text
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                }
                continue;
            }
            if ($tag === 'iframe' && ! preg_match('#^(https?:)?//(www\.)?(youtube(-nocookie)?\.com|player\.vimeo\.com|(www\.)?google\.com/maps|maps\.google\.com)#i', $child->getAttribute('src'))) {
                $node->removeChild($child);
                continue;
            }
            foreach (iterator_to_array($child->attributes) as $attr) {
                $name = strtolower($attr->name);
                $ok = in_array($name, self::ATTRS, true)
                    || ($widgets && (in_array($name, self::WIDGET_ATTRS, true) || str_starts_with($name, 'data-') || str_starts_with($name, 'aria-')));
                if (! $ok || (in_array($name, ['href', 'src'], true) && preg_match('#^\s*(javascript|vbscript|data):#i', $attr->value) && ! str_starts_with($attr->value, 'data:image/'))) {
                    $child->removeAttribute($attr->name);
                }
            }
            if ($rewrite) {
                foreach (['href', 'src'] as $a) {
                    if ($child->hasAttribute($a)) {
                        $child->setAttribute($a, $rewrite($child->getAttribute($a), $tag, $a));
                    }
                }
                if ($child->hasAttribute('srcset')) {
                    $child->removeAttribute('srcset');                 // rewritten src is enough
                }
            }
            if ($tag === 'a' && preg_match('#^https?://#', $child->getAttribute('href'))) {
                $child->setAttribute('rel', 'noopener');
            }
            if ($tag === 'img') {
                $child->setAttribute('loading', 'lazy');
            }
            if ($tag !== 'script' && $tag !== 'style') {
                self::walk($child, $widgets, $rewrite);
            }
        }
    }

    private static function rename(DOMElement $el, string $tag): DOMElement
    {
        $new = $el->ownerDocument->createElement($tag);
        while ($el->firstChild) {
            $new->appendChild($el->firstChild);
        }
        $el->parentNode->replaceChild($new, $el);

        return $new;
    }
}
