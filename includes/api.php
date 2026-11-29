<?php

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH') && !defined('AFF_TESTING')) {
    http_response_code(403);
    exit;
}

function aff_api_settings($return)
{
    if (is_array($return)) {
        return $return;
    }
    $settings = aff_settings();

    return aff_ok('Affiliate settings.', [
        'settings' => [
            'mode' => $settings['mode'],
            'auto_seconds' => $settings['auto_seconds'],
            'locale_switch' => $settings['locale_switch'],
            'theme' => $settings['theme'],
            'has_logo' => $settings['logo'] !== '',
            'texts' => $settings['texts'],
        ],
        'disclosure_url' => aff_public_url('disclosure', 'sv'),
        'themes' => array_map(static fn (array $theme): string => (string) $theme['label'], aff_themes()),
    ]);
}

function aff_api_save_settings($return)
{
    if (is_array($return)) {
        return $return;
    }
    $texts = aff_settings()['texts'];
    $json = aff_request_text('texts_json', 20000);
    if ($json !== '') {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return aff_error(400, 'texts_json must be a JSON object with sv and en copy.');
        }
        $texts = $decoded;
    }
    $saved = aff_save_settings([
        'mode' => aff_request_text('mode', 20) !== '' ? aff_request_text('mode', 20) : aff_settings()['mode'],
        'auto_seconds' => aff_request_text('auto_seconds', 3) !== '' ? aff_request_text('auto_seconds', 3) : aff_settings()['auto_seconds'],
        'locale_switch' => aff_request_text('locale_switch', 1) !== '' ? aff_request_text('locale_switch', 1) === '1' : aff_settings()['locale_switch'],
        'theme' => aff_request_text('theme', 40) !== '' ? aff_request_text('theme', 40) : aff_settings()['theme'],
        'logo' => array_key_exists('logo_svg', $_REQUEST) ? aff_request_text('logo_svg', 100000) : aff_settings()['logo'],
        'texts' => $texts,
    ]);
    if (!$saved['ok']) {
        return aff_error(400, $saved['error']);
    }

    return aff_api_settings(null);
}

function aff_api_markets($return)
{
    if (is_array($return)) {
        return $return;
    }
    $rows = [];
    foreach (aff_markets() as $id => $market) {
        $rows[] = [
            'id' => $id,
            'label' => (string) $market['label'],
            'hosts' => array_values((array) $market['hosts']),
            'mode' => (string) $market['mode'],
            'tag_param' => (string) $market['tag_param'],
            'locale' => (string) $market['locale'],
            'tag' => (string) $market['tag'],
            'builtin' => !empty($market['builtin']),
        ];
    }

    return aff_ok('Affiliate marketplaces.', ['markets' => $rows]);
}

function aff_api_set_market($return)
{
    if (is_array($return)) {
        return $return;
    }
    $id = strtolower(aff_request_text('id', 40));
    $hosts = aff_request_text('hosts', 300);
    if ($hosts !== '') {
        $saved = aff_save_custom_market([
            'id' => $id,
            'label' => aff_request_text('label', 80),
            'hosts' => $hosts,
            'mode' => aff_request_text('mode', 20) !== '' ? aff_request_text('mode', 20) : 'param',
            'tag_param' => aff_request_text('tag_param', 30),
            'template' => aff_request_text('template', 500),
            'tag' => aff_request_text('tag', 64),
            'locale' => aff_request_text('locale', 2),
        ]);
        if (!$saved['ok']) {
            return aff_error(400, $saved['error']);
        }

        return aff_ok('Marketplace saved.', ['id' => $saved['id']]);
    }
    if (!aff_set_market_tag($id, aff_request_text('tag', 64))) {
        return aff_error(400, 'Use a known marketplace id and a tag of letters, numbers, hyphens, or underscores.');
    }

    return aff_ok('Marketplace tag saved.', ['id' => $id, 'tag' => aff_markets()[$id]['tag'] ?? '']);
}

function aff_api_links($return)
{
    if (is_array($return)) {
        return $return;
    }

    return aff_ok('Affiliate links.', ['links' => array_keys(aff_enabled_links())]);
}

function aff_api_set_link($return)
{
    if (is_array($return)) {
        return $return;
    }
    $keyword = aff_request_text('keyword', 200);
    $enabled = aff_request_text('enabled', 1) !== '0';
    if (!aff_set_link_enabled($keyword, $enabled)) {
        return aff_error(404, 'That short keyword was not found, or the keyword is not valid.');
    }

    return aff_ok($enabled ? 'Affiliate tagging is on for this link.' : 'Affiliate tagging is off for this link.', [
        'keyword' => $keyword,
        'enabled' => $enabled,
    ]);
}

/**
 * @param array<string, mixed> $actions
 * @return array<string, mixed>
 */
function aff_filter_actions($actions)
{
    if (!is_array($actions)) {
        $actions = [];
    }
    $catalog = [
        'get-affiliate-settings' => ['Get affiliate settings', 'Read disclosure mode, texts, theme, and the public disclosure URL.', false, false, true],
        'set-affiliate-settings' => ['Set affiliate settings', 'Change disclosure mode, automatic continuation, locale switching, theme, or texts. Automatic continuation stays off unless auto_seconds is 5 to 30.', true, false, true],
        'list-affiliate-markets' => ['List affiliate marketplaces', 'List marketplaces and the configured affiliate tag for each.', false, false, true],
        'set-affiliate-market' => ['Set affiliate marketplace', 'Set the affiliate tag for a marketplace. Send hosts to add a custom marketplace with a query parameter or an https template containing {url} and {tag}.', true, false, true],
        'list-affiliate-links' => ['List affiliate links', 'List keywords that add an affiliate tag. Links are off until enabled.', false, false, true],
        'set-link-affiliate' => ['Set link affiliate', 'Turn affiliate tagging on or off for one keyword. The global default is off.', true, false, true],
    ];
    foreach ($catalog as $name => [$title, $description, $mutating, $destructive, $idempotent]) {
        $actions[$name] = [
            'title' => $title,
            'description' => $description,
            'mutating' => $mutating,
            'destructive' => $destructive,
            'idempotent' => $idempotent,
            'confirmation' => false,
            'source' => 'affiliate-switch',
            'params' => aff_action_params($name),
        ];
    }

    return $actions;
}

/**
 * @return list<array<string, mixed>>
 */
function aff_action_params(string $name): array
{
    return match ($name) {
        'set-affiliate-settings' => [
            ['name' => 'mode', 'type' => 'string', 'required' => false, 'description' => 'never, always, or first.'],
            ['name' => 'auto_seconds', 'type' => 'number', 'required' => false, 'description' => '0 off, or 5 to 30. Default 0.'],
            ['name' => 'locale_switch', 'type' => 'string', 'required' => false, 'description' => '1 to switch Amazon products from Accept-Language.'],
            ['name' => 'theme', 'type' => 'string', 'required' => false, 'description' => 'Theme id. Neutral is the default.'],
            ['name' => 'logo_svg', 'type' => 'string', 'required' => false, 'description' => 'Optional logo SVG. Scripts are removed.'],
            ['name' => 'texts_json', 'type' => 'string', 'required' => false, 'description' => 'JSON object with sv and en text fields.'],
        ],
        'set-affiliate-market' => [
            ['name' => 'id', 'type' => 'string', 'required' => true, 'description' => 'Marketplace id, such as amazon-se.'],
            ['name' => 'tag', 'type' => 'string', 'required' => false, 'description' => 'Affiliate tag. Empty clears it.'],
            ['name' => 'hosts', 'type' => 'string', 'required' => false, 'description' => 'Comma-separated hosts when adding a custom marketplace.'],
            ['name' => 'label', 'type' => 'string', 'required' => false, 'description' => 'Label for a custom marketplace.'],
            ['name' => 'mode', 'type' => 'string', 'required' => false, 'description' => 'param or template.'],
            ['name' => 'tag_param', 'type' => 'string', 'required' => false, 'description' => 'Query parameter. Default tag.'],
            ['name' => 'template', 'type' => 'string', 'required' => false, 'description' => 'https template with {url} and {tag}.'],
            ['name' => 'locale', 'type' => 'string', 'required' => false, 'description' => 'Two-letter language code.'],
        ],
        'set-link-affiliate' => [
            ['name' => 'keyword', 'type' => 'string', 'required' => true, 'description' => 'Existing keyword.'],
            ['name' => 'enabled', 'type' => 'string', 'required' => false, 'description' => '1 on, 0 off. Default 1.'],
        ],
        default => [],
    };
}

function aff_request_text(string $key, int $limit): string
{
    $value = $_REQUEST[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }
    $value = trim($value);

    return strlen($value) > $limit ? substr($value, 0, $limit) : $value;
}

/**
 * @param array<string, mixed> $extra
 * @return array<string, mixed>
 */
function aff_ok(string $message, array $extra = []): array
{
    return array_merge([
        'statusCode' => 200,
        'message' => 'success',
        'simple' => $message,
    ], $extra);
}

/**
 * @return array<string, mixed>
 */
function aff_error(int $code, string $message): array
{
    return [
        'statusCode' => $code,
        'errorCode' => (string) $code,
        'message' => $message,
        'simple' => $message,
    ];
}
