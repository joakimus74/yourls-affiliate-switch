<?php

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH') && !defined('AFF_TESTING')) {
    http_response_code(403);
    exit;
}

/**
 * Built-in marketplaces. More can be added with the aff_marketplaces filter
 * or saved from the admin as custom entries. Tags are filled in from settings.
 *
 * @return array<string, array<string, mixed>>
 */
function aff_builtin_markets(): array
{
    return [
        'amazon-se' => aff_amazon_market('amazon-se', 'Amazon Sweden', 'www.amazon.se', 'sv'),
        'amazon-com' => aff_amazon_market('amazon-com', 'Amazon United States', 'www.amazon.com', 'en'),
        'amazon-de' => aff_amazon_market('amazon-de', 'Amazon Germany', 'www.amazon.de', 'de'),
    ];
}

/**
 * @return array<string, mixed>
 */
function aff_amazon_market(string $id, string $label, string $host, string $locale): array
{
    $bare = (string) preg_replace('/^www\./', '', $host);

    return [
        'id' => $id,
        'label' => $label,
        'hosts' => array_values(array_unique([$host, $bare, 'smile.' . $bare])),
        'host' => $host,
        'mode' => 'param',
        'tag_param' => 'tag',
        'family' => 'amazon',
        'locale' => $locale,
        'tag' => '',
        'builtin' => true,
        'template' => '',
        'strip' => [],
    ];
}

/**
 * @return array<string, string>
 */
function aff_locale_map(): array
{
    $map = [
        'sv' => 'amazon-se',
        'de' => 'amazon-de',
        'en' => 'amazon-com',
    ];
    if (function_exists('yourls_apply_filter')) {
        $filtered = yourls_apply_filter('aff_locale_map', $map);
        if (is_array($filtered)) {
            $map = [];
            foreach ($filtered as $lang => $id) {
                if (is_string($lang) && is_string($id) && preg_match('/^[a-z]{2}$/', $lang)) {
                    $map[$lang] = $id;
                }
            }
        }
    }

    return $map;
}

/**
 * @return array<string, array<string, mixed>>
 */
function aff_markets(): array
{
    $markets = aff_builtin_markets();
    if (function_exists('yourls_apply_filter')) {
        $filtered = yourls_apply_filter('aff_marketplaces', $markets);
        if (is_array($filtered)) {
            foreach ($filtered as $id => $market) {
                if (!is_string($id) || !is_array($market)) {
                    continue;
                }
                $clean = aff_clean_market($id, $market, isset($markets[$id]));
                if ($clean !== null) {
                    $markets[$id] = isset($markets[$id]) ? array_merge($markets[$id], ['label' => $clean['label']]) : $clean;
                }
            }
        }
    }
    $tags = aff_market_tags();
    foreach ($tags as $id => $tag) {
        if (isset($markets[$id])) {
            $markets[$id]['tag'] = $tag;
        }
    }
    foreach (aff_custom_markets() as $id => $market) {
        if (!isset($markets[$id])) {
            $markets[$id] = $market;
        }
    }

    return $markets;
}

/**
 * @param array<string, mixed> $market
 * @return array<string, mixed>|null
 */
function aff_clean_market(string $id, array $market, bool $builtin): ?array
{
    $id = strtolower($id);
    if (!preg_match('/^[a-z0-9][a-z0-9-]{0,40}$/', $id)) {
        return null;
    }
    $mode = (string) ($market['mode'] ?? 'param');
    if (!in_array($mode, ['param', 'template'], true)) {
        return null;
    }
    $hosts = [];
    foreach ((array) ($market['hosts'] ?? []) as $host) {
        $host = strtolower(trim((string) $host));
        $host = (string) preg_replace('/:\d+$/', '', $host);
        if (preg_match('/^[a-z0-9.-]+\.[a-z]{2,24}$/', $host) && !str_contains($host, '..')) {
            $hosts[] = $host;
        }
    }
    $hosts = array_values(array_unique($hosts));
    if ($hosts === []) {
        return null;
    }
    $template = trim((string) ($market['template'] ?? ''));
    if ($mode === 'template' && !aff_template_is_safe($template)) {
        return null;
    }
    $tagParam = strtolower((string) ($market['tag_param'] ?? 'tag'));
    if (!preg_match('/^[a-z][a-z0-9_-]{0,30}$/', $tagParam)) {
        $tagParam = 'tag';
    }
    $tag = aff_clean_tag((string) ($market['tag'] ?? ''));
    $locale = strtolower((string) ($market['locale'] ?? ''));
    if (!preg_match('/^[a-z]{2}$/', $locale)) {
        $locale = '';
    }
    $label = trim(preg_replace('/[\x00-\x1F\x7F]/', '', (string) ($market['label'] ?? $id)) ?? $id);
    if ($label === '') {
        $label = $id;
    }

    return [
        'id' => $id,
        'label' => substr($label, 0, 80),
        'hosts' => $hosts,
        'host' => (string) ($market['host'] ?? $hosts[0]),
        'mode' => $mode,
        'tag_param' => $tagParam,
        'family' => $builtin ? (string) ($market['family'] ?? '') : (string) ($market['family'] ?? 'custom'),
        'locale' => $locale,
        'tag' => $tag,
        'builtin' => $builtin,
        'template' => $mode === 'template' ? $template : '',
        'strip' => [],
    ];
}

function aff_template_is_safe(string $template): bool
{
    if ($template === '' || strlen($template) > 500 || !str_contains($template, '{url}') || !str_contains($template, '{tag}')) {
        return false;
    }
    $probe = str_replace(['{url}', '{tag}'], ['https://example.com/item', 'tag'], $template);
    $parts = parse_url($probe);

    return is_array($parts)
        && ($parts['scheme'] ?? '') === 'https'
        && isset($parts['host'])
        && !isset($parts['user'])
        && !str_contains(strtolower($template), 'javascript:');
}

function aff_clean_tag(string $tag): string
{
    $tag = trim($tag);
    if ($tag === '') {
        return '';
    }
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/', $tag)) {
        return '';
    }

    return $tag;
}
