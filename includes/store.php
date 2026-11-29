<?php

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH') && !defined('AFF_TESTING')) {
    http_response_code(403);
    exit;
}

function aff_option(string $name, mixed $default = null): mixed
{
    if (!function_exists('yourls_get_option')) {
        return $default;
    }
    $value = yourls_get_option($name);

    return $value === false || $value === null ? $default : $value;
}

function aff_set_option(string $name, mixed $value): void
{
    if (!function_exists('yourls_get_option')) {
        return;
    }
    if (yourls_get_option($name) === false) {
        yourls_add_option($name, $value);
        return;
    }
    yourls_update_option($name, $value);
}

/**
 * @return array<string, string>
 */
function aff_market_tags(): array
{
    $stored = aff_option('aff_market_tags', []);
    if (!is_array($stored)) {
        return [];
    }
    $tags = [];
    foreach ($stored as $id => $tag) {
        if (!is_string($id)) {
            continue;
        }
        $clean = aff_clean_tag(is_string($tag) ? $tag : '');
        if ($clean !== '') {
            $tags[strtolower($id)] = $clean;
        }
    }

    return $tags;
}

/**
 * @return array<string, array<string, mixed>>
 */
function aff_custom_markets(): array
{
    $stored = aff_option('aff_custom_markets', []);
    if (!is_array($stored)) {
        return [];
    }
    $markets = [];
    $tags = aff_market_tags();
    foreach ($stored as $id => $market) {
        if (!is_string($id) || !is_array($market) || isset(aff_builtin_markets()[$id])) {
            continue;
        }
        if (isset($tags[$id])) {
            $market['tag'] = $tags[$id];
        }
        $clean = aff_clean_market($id, $market, false);
        if ($clean !== null) {
            $markets[$clean['id']] = $clean;
        }
    }

    return $markets;
}

/**
 * @return array<string, bool>
 */
function aff_enabled_links(): array
{
    $stored = aff_option('aff_links', []);
    if (!is_array($stored)) {
        return [];
    }
    $links = [];
    foreach ($stored as $keyword => $enabled) {
        if (!is_string($keyword) || $keyword === '' || empty($enabled)) {
            continue;
        }
        $links[$keyword] = true;
    }

    return $links;
}

function aff_link_enabled(string $keyword): bool
{
    return $keyword !== '' && isset(aff_enabled_links()[$keyword]);
}

function aff_set_link_enabled(string $keyword, bool $enabled): bool
{
    $keyword = function_exists('yourls_sanitize_keyword') ? yourls_sanitize_keyword($keyword) : strtolower($keyword);
    if (!is_string($keyword) || !preg_match('/^[a-z0-9-]{1,200}$/', $keyword)) {
        return false;
    }
    if ($enabled && function_exists('yourls_get_keyword_longurl') && yourls_get_keyword_longurl($keyword) === false) {
        return false;
    }
    $links = aff_enabled_links();
    if ($enabled) {
        $links[$keyword] = true;
    } else {
        unset($links[$keyword]);
    }
    aff_set_option('aff_links', $links);

    return true;
}

/**
 * @return array<string, mixed>
 */
function aff_settings(): array
{
    $stored = aff_option('aff_settings', []);
    if (!is_array($stored)) {
        $stored = [];
    }
    $mode = (string) ($stored['mode'] ?? 'never');
    if (!in_array($mode, ['never', 'always', 'first'], true)) {
        $mode = 'never';
    }
    $auto = (int) ($stored['auto_seconds'] ?? 0);
    if ($auto !== 0 && ($auto < 5 || $auto > 30)) {
        $auto = 0;
    }
    $theme = (string) ($stored['theme'] ?? 'neutral');
    if (!isset(aff_themes()[$theme]) || !aff_theme_contrast_ok(aff_themes()[$theme])) {
        $theme = 'neutral';
    }

    return [
        'mode' => $mode,
        'auto_seconds' => $auto,
        'locale_switch' => !empty($stored['locale_switch']),
        'theme' => $theme,
        'logo' => (string) ($stored['logo'] ?? ''),
        'texts' => aff_merge_texts(is_array($stored['texts'] ?? null) ? $stored['texts'] : []),
    ];
}

/**
 * @param array<string, mixed> $input
 * @return array{ok: bool, error: string}
 */
function aff_save_settings(array $input): array
{
    $mode = (string) ($input['mode'] ?? 'never');
    if (!in_array($mode, ['never', 'always', 'first'], true)) {
        return ['ok' => false, 'error' => 'Disclosure must be never, always, or first visit.'];
    }
    $auto = (int) ($input['auto_seconds'] ?? 0);
    if ($auto !== 0 && ($auto < 5 || $auto > 30)) {
        return ['ok' => false, 'error' => 'Automatic continuation must be off, or between 5 and 30 seconds.'];
    }
    $theme = (string) ($input['theme'] ?? 'neutral');
    $themes = aff_themes();
    if (!isset($themes[$theme]) || !aff_theme_contrast_ok($themes[$theme])) {
        return ['ok' => false, 'error' => 'Choose a theme whose text contrast is at least 7:1.'];
    }
    $logo = (string) ($input['logo'] ?? '');
    if ($logo !== '') {
        $logo = aff_sanitize_svg($logo);
        if ($logo === '') {
            return ['ok' => false, 'error' => 'The logo SVG was empty or not safe to keep.'];
        }
    }
    $texts = aff_clean_texts(is_array($input['texts'] ?? null) ? $input['texts'] : []);
    aff_set_option('aff_settings', [
        'mode' => $mode,
        'auto_seconds' => $auto,
        'locale_switch' => !empty($input['locale_switch']),
        'theme' => $theme,
        'logo' => $logo,
        'texts' => $texts,
    ]);

    return ['ok' => true, 'error' => ''];
}

function aff_set_market_tag(string $id, string $tag): bool
{
    $id = strtolower($id);
    $markets = aff_markets();
    if (!isset($markets[$id])) {
        return false;
    }
    $clean = aff_clean_tag($tag);
    if ($tag !== '' && $clean === '') {
        return false;
    }
    $tags = aff_market_tags();
    if ($clean === '') {
        unset($tags[$id]);
    } else {
        $tags[$id] = $clean;
    }
    aff_set_option('aff_market_tags', $tags);

    return true;
}

/**
 * @param array<string, mixed> $input
 * @return array{ok: bool, error: string, id: string}
 */
function aff_save_custom_market(array $input): array
{
    $id = strtolower(trim((string) ($input['id'] ?? '')));
    if (isset(aff_builtin_markets()[$id])) {
        return ['ok' => false, 'error' => 'That marketplace is already built in. Set its tag instead.', 'id' => $id];
    }
    $market = aff_clean_market($id, [
        'label' => (string) ($input['label'] ?? $id),
        'hosts' => array_map('trim', explode(',', (string) ($input['hosts'] ?? ''))),
        'mode' => (string) ($input['mode'] ?? 'param'),
        'tag_param' => (string) ($input['tag_param'] ?? 'tag'),
        'template' => (string) ($input['template'] ?? ''),
        'tag' => (string) ($input['tag'] ?? ''),
        'locale' => (string) ($input['locale'] ?? ''),
        'family' => 'custom',
    ], false);
    if ($market === null) {
        return ['ok' => false, 'error' => 'Check the marketplace id, https hosts, and tag. A template must be https and contain {url} and {tag}.', 'id' => $id];
    }
    $stored = aff_option('aff_custom_markets', []);
    if (!is_array($stored)) {
        $stored = [];
    }
    $stored[$market['id']] = $market;
    aff_set_option('aff_custom_markets', $stored);
    if ($market['tag'] !== '') {
        aff_set_market_tag($market['id'], $market['tag']);
    }

    return ['ok' => true, 'error' => '', 'id' => $market['id']];
}
