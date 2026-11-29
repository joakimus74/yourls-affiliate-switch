<?php

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH') && !defined('AFF_TESTING')) {
    http_response_code(403);
    exit;
}

/**
 * Add this installation's affiliate tag, drop other tags and known tracking
 * parameters, and optionally move an Amazon product to another locale.
 *
 * Context keys: markets, market (manual id), locale_switch (bool), language,
 * locale_map. When markets is omitted, saved markets are used.
 */
function aff_rewrite_url(string $url, array $context = []): string
{
    $parts = parse_url(trim($url));
    if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || isset($parts['user'])) {
        return $url;
    }
    $scheme = strtolower((string) $parts['scheme']);
    if (!in_array($scheme, ['http', 'https'], true)) {
        return $url;
    }
    $markets = isset($context['markets']) && is_array($context['markets']) ? $context['markets'] : aff_markets();
    $source = aff_match_market((string) $parts['host'], $markets);
    if ($source === null) {
        return $url;
    }
    $target = $source;
    $asin = aff_extract_asin((string) ($parts['path'] ?? ''));
    $manual = strtolower((string) ($context['market'] ?? ''));
    if ($manual !== '' && isset($markets[$manual]) && is_array($markets[$manual]) && (string) ($markets[$manual]['tag'] ?? '') !== '') {
        $target = $markets[$manual];
        if ($asin !== null && (string) ($target['family'] ?? '') === 'amazon' && (string) ($source['family'] ?? '') === 'amazon') {
            $parts['host'] = (string) $target['host'];
            $parts['path'] = '/dp/' . $asin;
        }
    } elseif (!empty($context['locale_switch']) && $asin !== null && (string) ($source['family'] ?? '') === 'amazon') {
        $lang = strtolower(substr((string) ($context['language'] ?? ''), 0, 2));
        $map = isset($context['locale_map']) && is_array($context['locale_map']) ? $context['locale_map'] : aff_locale_map();
        $mapped = is_string($map[$lang] ?? null) ? (string) $map[$lang] : '';
        if ($mapped !== '' && isset($markets[$mapped]) && is_array($markets[$mapped]) && (string) ($markets[$mapped]['tag'] ?? '') !== '' && (string) ($markets[$mapped]['family'] ?? '') === 'amazon') {
            $target = $markets[$mapped];
            $parts['host'] = (string) $target['host'];
            $parts['path'] = '/dp/' . $asin;
        }
    }
    $clean = aff_clean_destination($parts, $target);
    if ((string) ($target['mode'] ?? 'param') === 'template') {
        return aff_apply_template($target, $clean);
    }

    return $clean;
}

/**
 * @param array<string, array<string, mixed>> $markets
 * @return array<string, mixed>|null
 */
function aff_match_market(string $host, array $markets): ?array
{
    $host = strtolower($host);
    $host = (string) preg_replace('/:\d+$/', '', $host);
    $host = (string) preg_replace('/\.+$/', '', $host);
    foreach ($markets as $market) {
        if (!is_array($market)) {
            continue;
        }
        foreach ((array) ($market['hosts'] ?? []) as $candidate) {
            if (strtolower((string) $candidate) === $host) {
                return $market;
            }
        }
    }

    return null;
}

function aff_extract_asin(string $path): ?string
{
    if (preg_match('#/(?:dp|gp/product|gp/aw/d|gp/offer-listing)/([A-Za-z0-9]{10})(?:/|$)#', $path, $match)) {
        return strtoupper($match[1]);
    }

    return null;
}

/**
 * @param array<string, mixed> $parts
 * @param array<string, mixed> $market
 */
function aff_clean_destination(array $parts, array $market): string
{
    $query = [];
    parse_str((string) ($parts['query'] ?? ''), $parsed);
    if (!is_array($parsed)) {
        $parsed = [];
    }
    $tagParam = strtolower((string) ($market['tag_param'] ?? 'tag'));
    foreach ($parsed as $key => $value) {
        $name = strtolower((string) $key);
        if ($name === $tagParam || aff_is_tracking_param($name, $market)) {
            continue;
        }
        if (is_array($value)) {
            continue;
        }
        $query[$name] = (string) $value;
    }
    $tag = (string) ($market['tag'] ?? '');
    if ($tag !== '') {
        $query[$tagParam] = $tag;
    }
    $host = strtolower((string) ($parts['host'] ?? ''));
    if ((string) ($market['family'] ?? '') === 'amazon') {
        $host = (string) $market['host'];
    }
    $path = (string) ($parts['path'] ?? '/');
    if ($path === '') {
        $path = '/';
    }
    $url = 'https://' . $host . $path;
    if ($query !== []) {
        $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    return $url;
}

/**
 * @param array<string, mixed> $market
 */
function aff_is_tracking_param(string $name, array $market): bool
{
    if (str_starts_with($name, 'pd_rd_') || str_starts_with($name, 'pf_rd_') || str_starts_with($name, 'ref_')) {
        return (string) ($market['family'] ?? '') === 'amazon';
    }
    $amazon = [
        'tag', 'linkcode', 'camp', 'creative', 'creativeasin', 'ascsubtag', 'linkid', 'ref',
        'qid', 'sr', 'keywords', 'dib', 'dib_tag', 'sprefix', 'crid', 'sp_csd', 'content-id',
        '_encoding', 'smid',
    ];
    if ((string) ($market['family'] ?? '') === 'amazon' && in_array($name, $amazon, true)) {
        return true;
    }
    foreach ((array) ($market['strip'] ?? []) as $extra) {
        if (strtolower((string) $extra) === $name) {
            return true;
        }
    }

    return false;
}

/**
 * @param array<string, mixed> $market
 */
function aff_apply_template(array $market, string $cleanUrl): string
{
    $template = (string) ($market['template'] ?? '');
    $tag = (string) ($market['tag'] ?? '');
    if ($tag === '' || !aff_template_is_safe($template)) {
        return $cleanUrl;
    }

    return str_replace(['{url}', '{tag}'], [rawurlencode($cleanUrl), rawurlencode($tag)], $template);
}

function aff_primary_language(string $header): string
{
    $best = '';
    $bestQ = -1.0;
    foreach (explode(',', $header) as $part) {
        $part = trim($part);
        if ($part === '') {
            continue;
        }
        $bits = explode(';', $part);
        $tag = strtolower(trim($bits[0]));
        $q = 1.0;
        if (isset($bits[1]) && preg_match('/q=([0-9.]+)/', $bits[1], $match)) {
            $q = (float) $match[1];
        }
        if ($q > $bestQ && preg_match('/^[a-z]{2}/', $tag)) {
            $bestQ = $q;
            $best = substr($tag, 0, 2);
        }
    }

    return $best;
}
