<?php

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH') && !defined('AFF_TESTING')) {
    http_response_code(403);
    exit;
}

/**
 * Keep a small set of drawing elements. Scripts, event handlers, and external
 * references are removed. Returns an empty string when nothing safe remains.
 */
function aff_sanitize_svg(string $svg): string
{
    $svg = preg_replace('/^\xEF\xBB\xBF/', '', $svg) ?? '';
    $svg = trim($svg);
    if ($svg === '' || strlen($svg) > 100000 || !str_contains(strtolower($svg), '<svg')) {
        return '';
    }
    if (!preg_match('/<svg\b[^>]*>.*<\/svg>/is', $svg, $match)) {
        return '';
    }
    $svg = $match[0];
    $previous = libxml_use_internal_errors(true);
    $document = new DOMDocument();
    $loaded = $document->loadXML($svg, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if ($loaded !== true || $document->documentElement === null || strtolower($document->documentElement->nodeName) !== 'svg') {
        return '';
    }

    aff_sanitize_svg_node($document->documentElement);
    $result = $document->saveXML($document->documentElement);

    return is_string($result) ? $result : '';
}

function aff_sanitize_svg_node(DOMNode $node): void
{
    if (!$node instanceof DOMElement) {
        return;
    }
    $allowed = [
        'svg' => ['viewbox', 'xmlns', 'width', 'height', 'role', 'aria-hidden'],
        'g' => ['transform', 'fill', 'stroke', 'stroke-width', 'opacity'],
        'path' => ['d', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'transform', 'opacity'],
        'rect' => ['x', 'y', 'width', 'height', 'rx', 'ry', 'fill', 'stroke', 'stroke-width', 'transform', 'opacity'],
        'circle' => ['cx', 'cy', 'r', 'fill', 'stroke', 'stroke-width', 'transform', 'opacity'],
        'ellipse' => ['cx', 'cy', 'rx', 'ry', 'fill', 'stroke', 'stroke-width', 'transform', 'opacity'],
        'polygon' => ['points', 'fill', 'stroke', 'stroke-width', 'transform', 'opacity'],
        'polyline' => ['points', 'fill', 'stroke', 'stroke-width', 'transform', 'opacity'],
        'line' => ['x1', 'y1', 'x2', 'y2', 'stroke', 'stroke-width', 'stroke-linecap', 'transform', 'opacity'],
        'text' => ['x', 'y', 'fill', 'font-size', 'font-family', 'text-anchor', 'letter-spacing', 'transform'],
        'tspan' => ['x', 'y', 'fill', 'font-size'],
        'title' => [],
        'desc' => [],
    ];
    $name = strtolower($node->nodeName);
    if (!isset($allowed[$name])) {
        $parent = $node->parentNode;
        if ($parent !== null) {
            $parent->removeChild($node);
        }

        return;
    }
    if ($node->hasAttributes()) {
        $remove = [];
        foreach (iterator_to_array($node->attributes) as $attribute) {
            $attr = strtolower($attribute->name);
            $value = trim($attribute->value);
            if (str_starts_with($attr, 'on') || str_contains($attr, 'href') || $attr === 'style' || !in_array($attr, $allowed[$name], true)) {
                $remove[] = $attribute->name;
                continue;
            }
            if (!aff_svg_attribute_is_safe($attr, $value)) {
                $remove[] = $attribute->name;
            }
        }
        foreach ($remove as $attrName) {
            $node->removeAttribute($attrName);
        }
    }
    if ($name === 'svg' && !$node->hasAttribute('xmlns')) {
        $node->setAttribute('xmlns', 'http://www.w3.org/2000/svg');
    }
    $children = [];
    foreach ($node->childNodes as $child) {
        $children[] = $child;
    }
    foreach ($children as $child) {
        if ($child instanceof DOMElement) {
            aff_sanitize_svg_node($child);
        } elseif (!$child instanceof DOMText || !in_array($name, ['text', 'tspan', 'title', 'desc'], true)) {
            if ($child->parentNode !== null && !$child instanceof DOMText) {
                $child->parentNode->removeChild($child);
            }
        }
    }
}

function aff_svg_attribute_is_safe(string $name, string $value): bool
{
    $lower = strtolower($value);
    if (str_contains($lower, 'url(') || str_contains($lower, 'javascript:') || str_contains($lower, '<') || str_contains($value, "\0")) {
        return false;
    }
    if (in_array($name, ['fill', 'stroke'], true)) {
        return $value === 'none' || aff_normalize_hex($value) !== null || preg_match('/^[a-z]{3,20}$/', $lower) === 1;
    }
    if ($name === 'opacity') {
        return is_numeric($value) && (float) $value >= 0 && (float) $value <= 1;
    }
    if ($name === 'transform') {
        return preg_match('/^(?:(?:translate|scale|rotate)\([0-9eE.+\-\s,]+\)\s*)+$/', $value) === 1;
    }
    if ($name === 'font-family') {
        return preg_match('/^[A-Za-z0-9 ,"-]{1,80}$/', $value) === 1;
    }
    if ($name === 'd' || $name === 'points') {
        return preg_match('/^[0-9eE.+\-\s,MmLlHhVvCcSsQqTtAaZz]+$/', $value) === 1;
    }
    if ($name === 'xmlns') {
        return $value === 'http://www.w3.org/2000/svg';
    }
    if ($name === 'viewbox') {
        return preg_match('/^[0-9eE.+\-\s]+$/', $value) === 1;
    }
    if ($name === 'role') {
        return $value === 'img';
    }
    if ($name === 'aria-hidden') {
        return $value === 'true';
    }

    return preg_match('/^-?[0-9]+(?:\.[0-9]+)?(?:px|%)?$/', $value) === 1;
}

function aff_png_is_safe(string $bytes): bool
{
    if (strlen($bytes) < 24 || strlen($bytes) > 500000 || !str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
        return false;
    }
    $lower = strtolower($bytes);

    return !str_contains($lower, '<script') && !str_contains($lower, '<?php') && !str_contains($lower, 'javascript:');
}
