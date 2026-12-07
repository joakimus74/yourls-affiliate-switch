<?php

declare(strict_types=1);

define('AFF_TESTING', true);

$affRoot = dirname(__DIR__);
foreach (['contrast.php', 'sanitize.php', 'texts.php', 'markets.php', 'rewrite.php', 'store.php', 'themes.php', 'pages.php', 'redirect.php', 'api.php', 'admin.php', 'plugin.php'] as $file) {
    $path = $file === 'plugin.php' ? $affRoot . '/plugin.php' : $affRoot . '/includes/' . $file;
    if ($file === 'plugin.php') {
        $lint = shell_exec('php -l ' . escapeshellarg($path) . ' 2>&1');
        check(is_string($lint) && str_contains($lint, 'No syntax errors'), 'affiliate syntax plugin.php');
        continue;
    }
    require $path;
    $lint = shell_exec('php -l ' . escapeshellarg($path) . ' 2>&1');
    check(is_string($lint) && str_contains($lint, 'No syntax errors'), 'affiliate syntax ' . $file);
}

$GLOBALS['aff_options'] = [];
if (!function_exists('yourls_get_option')) {
    function yourls_get_option(string $name): mixed
    {
        return $GLOBALS['aff_options'][$name] ?? false;
    }
    function yourls_add_option(string $name, mixed $value): bool
    {
        $GLOBALS['aff_options'][$name] = $value;

        return true;
    }
    function yourls_update_option(string $name, mixed $value): bool
    {
        $GLOBALS['aff_options'][$name] = $value;

        return true;
    }
}

$markets = aff_builtin_markets();
foreach ($markets as $id => $market) {
    $market['tag'] = 'site-21';
    $markets[$id] = $market;
}
$dirty = 'https://www.amazon.se/Some-Title/dp/B08N5WRWNW/ref=sr_1_1?keywords=h%C3%B6rlurar&qid=123&sr=8-1&linkCode=ll1&tag=other-21&pd_rd_w=abc&k=keep';
$clean = aff_rewrite_url($dirty, ['markets' => $markets]);
check(str_contains($clean, 'tag=site-21'), 'the configured tag is added');
check(!str_contains($clean, 'other-21') && !str_contains($clean, 'linkCode') && !str_contains($clean, 'pd_rd_w') && !str_contains($clean, 'qid='), 'other affiliate tags and tracking parameters are removed');
check(str_contains($clean, '/Some-Title/dp/B08N5WRWNW'), 'the product path is kept');
check(str_starts_with($clean, 'https://www.amazon.se/'), 'the result is https on the canonical host');

$com = aff_rewrite_url('http://amazon.com/gp/product/B00TESTAS1?tag=old-20', ['markets' => $markets]);
check(str_contains($com, 'https://www.amazon.com/') && str_contains($com, 'tag=site-21'), 'amazon.com is upgraded to https and retagged');
$de = aff_rewrite_url('https://www.amazon.de/dp/B00TESTAS1?tag=old-21', ['markets' => $markets]);
check(str_contains($de, 'www.amazon.de') && str_contains($de, 'tag=site-21'), 'amazon.de keeps its store and replaces the tag');

$switched = aff_rewrite_url('https://www.amazon.com/dp/B00TESTAS1', [
    'markets' => $markets,
    'locale_switch' => true,
    'language' => 'sv',
    'locale_map' => aff_locale_map(),
]);
check(str_starts_with($switched, 'https://www.amazon.se/dp/B00TESTAS1?tag=site-21'), 'Accept-Language can move a product to the Swedish store');
$search = aff_rewrite_url('https://www.amazon.com/s?k=lamp', [
    'markets' => $markets,
    'locale_switch' => true,
    'language' => 'sv',
    'locale_map' => aff_locale_map(),
]);
check(str_contains($search, 'www.amazon.com/s?') && str_contains($search, 'k=lamp'), 'a search without a product id stays on the original store');
$manual = aff_rewrite_url('https://www.amazon.se/dp/B00TESTAS1', [
    'markets' => $markets,
    'market' => 'amazon-de',
    'locale_switch' => false,
]);
check(str_starts_with($manual, 'https://www.amazon.de/dp/B00TESTAS1'), 'a chosen store overrides the original Amazon host');
$untagged = $markets;
foreach ($untagged as $id => $market) {
    $market['tag'] = '';
    $untagged[$id] = $market;
}
$stripped = aff_rewrite_url('https://www.amazon.se/dp/B00TESTAS1?tag=other-21', ['markets' => $untagged]);
check(!str_contains($stripped, 'tag='), 'another affiliate tag is removed even when this site has no tag yet');
check(aff_rewrite_url('https://example.com/product?tag=other-21', ['markets' => $markets]) === 'https://example.com/product?tag=other-21', 'unrelated hosts are left unchanged');

$templateMarkets = $markets;
$templateMarkets['sample-shop'] = [
    'id' => 'sample-shop',
    'label' => 'Sample shop',
    'hosts' => ['shop.example'],
    'host' => 'shop.example',
    'mode' => 'template',
    'tag_param' => 'tag',
    'family' => 'custom',
    'locale' => '',
    'tag' => 'partner',
    'builtin' => false,
    'template' => 'https://track.example/click?url={url}&id={tag}',
    'strip' => [],
];
$wrapped = aff_rewrite_url('https://shop.example/item/1?tag=someone', ['markets' => $templateMarkets]);
check(str_starts_with($wrapped, 'https://track.example/click?') && str_contains($wrapped, 'id=partner') && !str_contains($wrapped, 'someone'), 'a template marketplace wraps the cleaned URL');
check(aff_template_is_safe('http://track.example/{url}/{tag}') === false, 'a template must use https');
check(aff_clean_tag('bad tag') === '' && aff_clean_tag('site-21') === 'site-21', 'tags are limited to a short safe set');
check(aff_primary_language('en-US;q=0.8,sv;q=0.9') === 'sv', 'the highest-quality language tag wins');

$neutral = aff_themes()['neutral'];
check(aff_theme_contrast_ok($neutral), 'the neutral theme is at least 7:1');
check(aff_theme_contrast_ok(['text' => '#0072ce', 'background' => '#ffffff', 'accent' => '#0072ce', 'accent_text' => '#ffffff', 'border' => '#0072ce', 'focus' => '#0072ce']) === false, 'a pale theme is rejected');

$saved = aff_save_settings([
    'mode' => 'always',
    'auto_seconds' => 0,
    'locale_switch' => false,
    'theme' => 'neutral',
    'logo' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><script>alert(1)</script><rect width="10" height="10" fill="#0a2f66"/></svg>',
    'texts' => [],
]);
check($saved['ok'] === true && !str_contains(aff_settings()['logo'], 'script'), 'a logo loses scripts before it is stored');
check(aff_save_settings(['mode' => 'always', 'auto_seconds' => 3, 'theme' => 'neutral', 'texts' => []])['ok'] === false, 'a short automatic timer is refused');
check(aff_link_enabled('demo') === false, 'affiliate tagging is off until a link is opted in');
check(aff_set_link_enabled('demo', true) && aff_link_enabled('demo'), 'a keyword can be opted in');
check(aff_set_market_tag('amazon-se', 'site-21') && aff_markets()['amazon-se']['tag'] === 'site-21', 'a marketplace tag can be saved');
check(aff_set_market_tag('amazon-se', 'bad tag') === false, 'a bad marketplace tag is refused');

$_GET = ['lang' => 'sv'];
$html = aff_render_interstitial([
    'lang' => 'sv',
    'texts' => aff_default_texts()['sv'],
    'theme' => $neutral,
    'host' => 'www.amazon.se',
    'continue_url' => '/demo?aff_go=1&lang=sv',
    'decline_url' => '/?aff_page=disclosure&lang=sv',
    'disclosure_url' => '/?aff_page=disclosure&lang=sv',
    'lang_url' => '/demo?lang=en',
    'form_action' => '/demo',
    'markets' => ['amazon-se' => 'Amazon Sweden', 'amazon-de' => 'Amazon Germany'],
    'market' => 'amazon-se',
    'auto_seconds' => 0,
    'logo' => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><rect width="1" height="1" fill="#0a2f66"/></svg>',
]);
check(str_contains($html, 'lang="sv"') && str_contains($html, 'Fortsätt till butiken') && str_contains($html, 'Nej tack'), 'the Swedish interstitial names the commercial step and the choice to stop');
check(str_contains($html, 'id="aff-continue"') && !str_contains($html, 'http-equiv') && !str_contains($html, '<script'), 'continuation is a link and does not run by itself');
check(str_contains($html, 'a.aff-button:any-link{') && str_contains($html, 'color:#ffffff'), 'the continue link keeps light text on the dark button');
check(str_contains($html, 'prefers-reduced-motion') && !str_contains(strtolower($html), 'alert(1)'), 'motion can be reduced and a logo script is removed');
check(str_contains($html, '<label for="aff-market">'), 'the store choice has a label');
$timed = aff_render_interstitial([
    'lang' => 'en',
    'texts' => aff_default_texts()['en'],
    'theme' => $neutral,
    'host' => 'www.amazon.com',
    'continue_url' => '/demo?aff_go=1',
    'decline_url' => '/?aff_page=disclosure&lang=en',
    'disclosure_url' => '/?aff_page=disclosure&lang=en',
    'lang_url' => '/demo?lang=sv',
    'auto_seconds' => 8,
    'markets' => [],
]);
check(str_contains($timed, 'id="aff-pause"') && str_contains($timed, 'aria-live="polite"') && !str_contains($timed, 'http-equiv'), 'a timer can be paused and is not a meta refresh');
$disclosure = aff_render_disclosure(['lang' => 'sv', 'texts' => aff_default_texts()['sv'], 'theme' => $neutral, 'lang_url' => '/?aff_page=disclosure&lang=en']);
check(str_contains($disclosure, 'lang="sv"') && str_contains($disclosure, 'Reklam och annonslänkar') && str_contains($disclosure, '<h1>'), 'the Swedish disclosure page has a heading');

$admin = aff_render_admin([
    'lang' => 'en',
    'errors' => [['field' => 'aff-keyword', 'message' => 'That short keyword was not found.']],
    'status' => '',
    'settings' => aff_settings(),
    'markets' => aff_markets(),
    'links' => ['demo'],
    'themes' => aff_themes(),
    'nonce' => 'nonce',
    'action' => 'plugins.php?page=affiliate_switch',
    'disclosure_url' => '/?aff_page=disclosure&lang=en',
    'preview_url' => '/?aff_page=preview&lang=en',
]);
check(str_contains($admin, 'role="alert"') && str_contains($admin, '<fieldset>') && !str_contains($admin, 'tabindex="1"'), 'the admin page announces errors and groups choices');
preg_match_all('/<input\b(?![^>]*type="hidden")[^>]*>/', $admin, $inputs);
foreach ($inputs[0] as $tag) {
    if (!preg_match('/\bid="([^"]+)"/', $tag, $id)) {
        check(false, 'input has an id: ' . $tag);
        continue;
    }
    check(str_contains($admin, 'for="' . $id[1] . '"'), 'label for ' . $id[1]);
}
check(aff_t('title', 'sv') === 'Annonslänkar', 'Swedish admin strings exist');
$site = defined('YOURLS_SITE') ? rtrim((string) YOURLS_SITE, '/') : '';
check(aff_public_url('disclosure', 'sv') === $site . '/yourls-loader.php?aff_page=disclosure&lang=sv', 'the disclosure page is served through yourls-loader.php');
check(aff_public_url('preview', 'en') === $site . '/yourls-loader.php?aff_page=preview&lang=en', 'the disclosure preview is served through yourls-loader.php');
