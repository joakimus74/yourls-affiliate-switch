<?php

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH') && !defined('AFF_TESTING')) {
    http_response_code(403);
    exit;
}

function aff_maybe_public_page(): void
{
    $page = (string) ($_GET['aff_page'] ?? '');
    if ($page === 'disclosure') {
        aff_send_html(aff_render_disclosure(aff_disclosure_model()));
    }
    if ($page === 'preview') {
        aff_send_html(aff_render_interstitial(aff_visitor_model('', 'www.example.com', true)));
    }
}

function aff_pre_redirect(mixed $location, mixed $code = 301): void
{
    // YOURLS actions pass every argument in one array. A filter passes them separately.
    if (is_array($location)) {
        $code = $location[1] ?? $code;
        $location = $location[0] ?? '';
    }
    $keyword = aff_current_keyword();
    if (!is_string($location) || !aff_link_enabled($keyword)) {
        return;
    }
    $settings = aff_settings();
    if ($settings['mode'] === 'never' || aff_skip_interstitial() || ($settings['mode'] === 'first' && aff_cookie_seen())) {
        return;
    }
    $target = aff_rewrite_for_request($location);
    $host = parse_url($target, PHP_URL_HOST);
    aff_send_html(aff_render_interstitial(aff_visitor_model($keyword, is_string($host) ? $host : '', false)));
}

function aff_filter_location(mixed $location, mixed $code = 301): mixed
{
    if (!is_string($location) || !aff_link_enabled(aff_current_keyword())) {
        return $location;
    }
    $settings = aff_settings();
    if ($settings['mode'] === 'first' && aff_skip_interstitial()) {
        aff_set_seen_cookie();
    }

    return aff_rewrite_for_request($location);
}

function aff_rewrite_for_request(string $location): string
{
    $settings = aff_settings();
    $market = strtolower((string) ($_GET['aff_market'] ?? ''));

    return aff_rewrite_url($location, [
        'market' => $market,
        'locale_switch' => $settings['locale_switch'],
        'language' => aff_request_lang(),
    ]);
}

function aff_current_keyword(): string
{
    if (isset($GLOBALS['keyword']) && is_string($GLOBALS['keyword'])) {
        return $GLOBALS['keyword'];
    }
    if (function_exists('yourls_get_request')) {
        $request = yourls_get_request();
        if (is_string($request)) {
            return $request;
        }
    }

    return '';
}

function aff_skip_interstitial(): bool
{
    return (string) ($_GET['aff_go'] ?? '') === '1';
}

function aff_cookie_seen(): bool
{
    return (string) ($_COOKIE['aff_seen'] ?? '') === '1';
}

function aff_set_seen_cookie(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    setcookie('aff_seen', '1', [
        'expires' => time() + 180 * 24 * 60 * 60,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/**
 * @return array<string, mixed>
 */
function aff_disclosure_model(): array
{
    $settings = aff_settings();
    $lang = aff_request_lang();

    return [
        'lang' => $lang,
        'texts' => $settings['texts'][$lang],
        'theme' => aff_public_theme(),
        'lang_url' => aff_public_url('disclosure', $lang === 'sv' ? 'en' : 'sv'),
    ];
}

/**
 * @return array<string, mixed>
 */
function aff_visitor_model(string $keyword, string $host, bool $preview): array
{
    $settings = aff_settings();
    $lang = aff_request_lang();
    $market = strtolower((string) ($_GET['aff_market'] ?? ''));
    $choices = [];
    foreach (aff_markets() as $id => $item) {
        if ((string) ($item['tag'] ?? '') !== '') {
            $choices[$id] = (string) $item['label'];
        }
    }
    if ($market === '' || !isset($choices[$market])) {
        $market = (string) array_key_first($choices);
    }
    $theme = aff_public_theme();
    $logo = aff_sanitize_svg((string) $settings['logo']);
    if ($logo === '' && isset($theme['logo'])) {
        $logo = aff_sanitize_svg((string) $theme['logo']);
    }
    $base = $preview ? aff_public_url('preview', $lang) : aff_short_url($keyword);
    $continue = $base . (str_contains($base, '?') ? '&' : '?') . http_build_query(array_filter([
        'aff_go' => '1',
        'lang' => $lang,
        'aff_market' => $market,
    ]));

    return [
        'lang' => $lang,
        'texts' => $settings['texts'][$lang],
        'theme' => $theme,
        'logo' => $logo,
        'host' => $host,
        'continue_url' => $preview ? aff_public_url('preview', $lang) : $continue,
        'decline_url' => aff_public_url('disclosure', $lang),
        'disclosure_url' => aff_public_url('disclosure', $lang),
        'lang_url' => $preview
            ? aff_public_url('preview', $lang === 'sv' ? 'en' : 'sv')
            : $base . (str_contains($base, '?') ? '&' : '?') . 'lang=' . ($lang === 'sv' ? 'en' : 'sv'),
        'form_action' => $base,
        'markets' => $choices,
        'market' => $market,
        'auto_seconds' => (int) $settings['auto_seconds'],
        'preview' => $preview,
    ];
}

function aff_public_url(string $page, string $lang): string
{
    $site = defined('YOURLS_SITE') ? rtrim((string) YOURLS_SITE, '/') : '';

    return ($site === '' ? '' : $site) . '/yourls-loader.php?aff_page=' . rawurlencode($page) . '&lang=' . rawurlencode($lang);
}

function aff_short_url(string $keyword): string
{
    if (function_exists('yourls_link') && $keyword !== '') {
        $link = yourls_link($keyword);
        if (is_string($link) && $link !== '') {
            return $link;
        }
    }
    $site = defined('YOURLS_SITE') ? rtrim((string) YOURLS_SITE, '/') : '';

    return $site . '/' . rawurlencode($keyword);
}

function aff_send_html(string $html): void
{
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store');
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: default-src \'none\'; style-src \'unsafe-inline\'; img-src data:; script-src \'unsafe-inline\'; base-uri \'none\'; form-action \'self\'; frame-ancestors \'none\'');
    }
    echo $html;
    exit;
}
