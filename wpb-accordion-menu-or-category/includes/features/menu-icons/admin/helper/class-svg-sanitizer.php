<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Strips executable content (scripts, event handlers, external refs) from an
 * uploaded/edited SVG before it is written back to the media library. This is
 * the server-side gate for WPBean_ME_REST_Term_Icon_Controller — the React
 * SVG editor also sanitizes client-side (DOMPurify) before serializing, but
 * that pass is not trusted since the request body can be crafted directly.
 */
class WPBean_ME_Svg_Sanitizer
{
    private static $disallowed_tags = array(
        'script', 'foreignobject', 'iframe', 'embed', 'object', 'audio', 'video', 'link', 'meta', 'base',
    );

    /**
     * @param string $svg Raw SVG markup.
     * @return string|WP_Error Sanitized SVG markup, or a WP_Error if it isn't valid SVG.
     */
    public static function sanitize(string $svg)
    {
        $svg = trim($svg);

        if ($svg === '') {
            return new WP_Error('wpbean_me_svg_empty', __('The SVG file is empty.', 'wpb-accordion-menu-or-category'));
        }

        // Icons never need a DTD; refusing one blocks entity-expansion (XXE / "billion laughs") payloads outright.
        if (preg_match('/<!(DOCTYPE|ENTITY)/i', $svg)) {
            return new WP_Error('wpbean_me_svg_invalid', __('This does not look like a valid SVG file.', 'wpb-accordion-menu-or-category'));
        }

        if (PHP_VERSION_ID < 80000 && function_exists('libxml_disable_entity_loader')) {
            libxml_disable_entity_loader(true);
        }

        $previous_state = libxml_use_internal_errors(true);
        $dom            = new DOMDocument();
        $loaded         = $dom->loadXML($svg, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous_state);

        if (! $loaded || ! $dom->documentElement || strtolower($dom->documentElement->localName) !== 'svg') {
            return new WP_Error('wpbean_me_svg_invalid', __('This does not look like a valid SVG file.', 'wpb-accordion-menu-or-category'));
        }

        self::strip_attributes($dom->documentElement);
        self::strip_node($dom->documentElement);

        return $dom->saveXML($dom->documentElement);
    }

    /**
     * Recursively removes disallowed elements and sanitizes the rest.
     */
    private static function strip_node(DOMElement $el)
    {
        // Snapshot first: we remove nodes from $el while iterating its children.
        $children = iterator_to_array($el->childNodes);

        foreach ($children as $child) {
            if ($child->nodeType === XML_ELEMENT_NODE) {
                $tag = strtolower($child->localName);

                if (in_array($tag, self::$disallowed_tags, true) || self::animates_link($child)) {
                    $el->removeChild($child);
                    continue;
                }

                if ($tag === 'style') {
                    $child->textContent = self::sanitize_css_text($child->textContent);
                }

                self::strip_attributes($child);
                self::strip_node($child);
            } elseif ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE) {
                $el->removeChild($child);
            }
        }
    }

    /**
     * Removes event-handler attributes, unsafe href/xlink:href targets, and
     * dangerous inline style content from a single element.
     */
    private static function strip_attributes(DOMElement $el)
    {
        $to_remove = array();

        foreach ($el->attributes as $attr) {
            $name  = strtolower($attr->nodeName);
            $local = strtolower((string) $attr->localName);
            $value = (string) $attr->nodeValue;

            if (strpos($local, 'on') === 0) {
                $to_remove[] = $attr->nodeName;
                continue;
            }

            // Match href under any namespace prefix (xlink:href, a custom alias of it, or plain href).
            if ('href' === $local && ! self::is_safe_ref($value)) {
                $to_remove[] = $attr->nodeName;
                continue;
            }

            if ($name === 'style' && preg_match('/expression\s*\(|javascript\s*:|@import/i', $value)) {
                $to_remove[] = $attr->nodeName;
            }
        }

        foreach ($to_remove as $name) {
            $el->removeAttribute($name);
        }
    }

    private static function is_safe_ref(string $value): bool
    {
        // Browsers ignore whitespace/control characters inside a URL scheme,
        // so "java\tscript:" must be treated the same as "javascript:".
        $value = preg_replace('/[\x00-\x20]+/', '', $value);

        if ($value === '' || $value[0] === '#') {
            return true;
        }

        return ! preg_match('/^(javascript|data|vbscript):/i', $value);
    }

    /**
     * True for <set>/<animate*> elements that would swap an href to an
     * unsafe URL at runtime, e.g. <set attributeName="href" to="javascript:...">.
     */
    private static function animates_link(DOMElement $el): bool
    {
        if (! in_array(strtolower($el->localName), array('set', 'animate', 'animatemotion', 'animatetransform'), true)) {
            return false;
        }

        $target = strtolower((string) $el->getAttribute('attributeName'));
        if ('href' !== $target && 'xlink:href' !== $target && substr($target, -5) !== ':href') {
            return false;
        }

        foreach (array('to', 'from', 'by', 'values') as $attr) {
            if ($el->hasAttribute($attr)) {
                foreach (explode(';', $el->getAttribute($attr)) as $part) {
                    if (! self::is_safe_ref($part)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    private static function sanitize_css_text(string $css): string
    {
        $css = preg_replace('/@import[^;]*;?/i', '', $css);
        $css = preg_replace('/expression\s*\([^)]*\)/i', '', $css);
        $css = preg_replace('/javascript\s*:/i', '', $css);

        return (string) $css;
    }
}
