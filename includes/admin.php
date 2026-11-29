<?php

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH') && !defined('AFF_TESTING')) {
    http_response_code(403);
    exit;
}

function aff_register_admin_page(): void
{
    yourls_register_plugin_page('affiliate_switch', 'Affiliate links', 'aff_admin_page');
}

function aff_admin_page(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (function_exists('yourls_verify_nonce')) {
            yourls_verify_nonce('affiliate_switch', $_POST['nonce'] ?? false);
        }
        $result = aff_admin_handle($_POST);
    } else {
        $result = ['errors' => [], 'status' => ''];
    }
    echo aff_render_admin([
        'lang' => aff_admin_lang(),
        'errors' => $result['errors'],
        'status' => $result['status'],
        'settings' => aff_settings(),
        'markets' => aff_markets(),
        'links' => array_keys(aff_enabled_links()),
        'themes' => aff_themes(),
        'nonce' => function_exists('yourls_create_nonce') ? yourls_create_nonce('affiliate_switch') : '',
        'action' => function_exists('yourls_nonce_url') ? 'plugins.php?page=affiliate_switch' : 'plugins.php?page=affiliate_switch',
        'disclosure_url' => aff_public_url('disclosure', aff_admin_lang()),
        'preview_url' => aff_public_url('preview', aff_admin_lang()),
    ]);
}

function aff_admin_lang(): string
{
    $stored = (string) aff_option('aff_admin_lang', '');

    return $stored === 'sv' ? 'sv' : 'en';
}

/**
 * @param array<string, mixed> $post
 * @return array{errors: list<array{field: string, message: string}>, status: string}
 */
function aff_admin_handle(array $post): array
{
    $form = (string) ($post['aff_form'] ?? '');
    if ($form === 'lang') {
        aff_set_option('aff_admin_lang', (string) ($post['aff_lang'] ?? 'en') === 'sv' ? 'sv' : 'en');

        return ['errors' => [], 'status' => ''];
    }
    if ($form === 'settings') {
        $texts = aff_settings()['texts'];
        foreach (['sv', 'en'] as $lang) {
            foreach (['heading', 'body', 'button', 'decline', 'disclosure_title', 'disclosure_body'] as $key) {
                $field = $lang . '_' . $key;
                if (isset($post[$field]) && is_string($post[$field])) {
                    $texts[$lang][$key] = $post[$field];
                }
            }
        }
        $saved = aff_save_settings([
            'mode' => (string) ($post['mode'] ?? 'never'),
            'auto_seconds' => (string) ($post['auto_seconds'] ?? '0'),
            'locale_switch' => isset($post['locale_switch']),
            'theme' => (string) ($post['theme'] ?? 'neutral'),
            'logo' => trim((string) ($post['logo_svg'] ?? '')) !== '' ? (string) $post['logo_svg'] : (string) aff_settings()['logo'],
            'texts' => $texts,
        ]);
        if (!$saved['ok']) {
            return ['errors' => [['field' => 'aff-mode', 'message' => $saved['error']]], 'status' => ''];
        }

        return ['errors' => [], 'status' => aff_t('saved')];
    }
    if ($form === 'tag') {
        $id = strtolower((string) ($post['id'] ?? ''));
        if (!aff_set_market_tag($id, (string) ($post['tag'] ?? ''))) {
            return ['errors' => [['field' => 'aff-tag-' . $id, 'message' => aff_t('bad_tag')]], 'status' => ''];
        }

        return ['errors' => [], 'status' => aff_t('saved')];
    }
    if ($form === 'market') {
        $saved = aff_save_custom_market($post);
        if (!$saved['ok']) {
            return ['errors' => [['field' => 'aff-market-id', 'message' => $saved['error']]], 'status' => ''];
        }

        return ['errors' => [], 'status' => aff_t('saved')];
    }
    if ($form === 'link') {
        $enabled = (string) ($post['enabled'] ?? '1') !== '0';
        if (!aff_set_link_enabled((string) ($post['keyword'] ?? ''), $enabled)) {
            return ['errors' => [['field' => 'aff-keyword', 'message' => aff_t('missing_keyword')]], 'status' => ''];
        }

        return ['errors' => [], 'status' => aff_t('saved')];
    }

    return ['errors' => [], 'status' => ''];
}

/**
 * @param array<string, mixed> $model
 */
function aff_render_admin(array $model): string
{
    $lang = (string) ($model['lang'] ?? 'en');
    $h = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $settings = is_array($model['settings'] ?? null) ? $model['settings'] : aff_settings();
    $texts = is_array($settings['texts'] ?? null) ? $settings['texts'] : aff_default_texts();
    $errors = is_array($model['errors'] ?? null) ? $model['errors'] : [];
    $errorHtml = '';
    if ($errors !== []) {
        $items = '';
        foreach ($errors as $error) {
            if (is_array($error)) {
                $items .= '<li><a href="#' . $h((string) ($error['field'] ?? '')) . '">' . $h((string) ($error['message'] ?? '')) . '</a></li>';
            }
        }
        $errorHtml = '<div class="aff-alert" id="aff-errors" role="alert" tabindex="-1"><h3>' . $h(aff_t('problem', $lang)) . '</h3><ul>' . $items . '</ul></div>';
    }
    $status = (string) ($model['status'] ?? '');
    $statusHtml = $status !== '' ? '<div class="aff-status" role="status">' . $h($status) . '</div>' : '';
    $nonce = (string) ($model['nonce'] ?? '');
    $action = (string) ($model['action'] ?? '');
    $mode = (string) ($settings['mode'] ?? 'never');
    $themeOptions = '';
    foreach ((array) ($model['themes'] ?? []) as $id => $theme) {
        if (!is_array($theme)) {
            continue;
        }
        $themeOptions .= '<option value="' . $h((string) $id) . '"' . ((string) $id === (string) $settings['theme'] ? ' selected' : '') . '>' . $h((string) $theme['label']) . '</option>';
    }
    $marketRows = '';
    foreach ((array) ($model['markets'] ?? []) as $id => $market) {
        if (!is_array($market)) {
            continue;
        }
        $field = 'aff-tag-' . (string) $id;
        $marketRows .= '<tr><th scope="row">' . $h((string) $market['label']) . '</th><td><code>' . $h((string) $id) . '</code></td><td>'
            . aff_form_open($action, $nonce, 'tag')
            . '<input type="hidden" name="id" value="' . $h((string) $id) . '">'
            . '<label for="' . $h($field) . '">' . $h(aff_t('tag', $lang)) . ' ' . $h((string) $market['label']) . '</label>'
            . '<input id="' . $h($field) . '" name="tag" type="text" value="' . $h((string) ($market['tag'] ?? '')) . '" autocomplete="off">'
            . '<button type="submit">' . $h(aff_t('save', $lang)) . '</button></form></td></tr>';
    }
    $linkItems = '';
    foreach ((array) ($model['links'] ?? []) as $keyword) {
        $linkItems .= '<li><code>' . $h((string) $keyword) . '</code> '
            . aff_form_open($action, $nonce, 'link')
            . '<input type="hidden" name="keyword" value="' . $h((string) $keyword) . '">'
            . '<input type="hidden" name="enabled" value="0">'
            . '<button type="submit">' . $h(aff_t('turn_off', $lang)) . ' ' . $h((string) $keyword) . '</button></form></li>';
    }
    if ($linkItems === '') {
        $linkItems = '<li>' . $h(aff_t('none', $lang)) . '</li>';
    }
    $textFields = '';
    foreach (['sv' => 'Svenska', 'en' => 'English'] as $code => $label) {
        $textFields .= '<fieldset><legend>' . $h($label) . '</legend>';
        foreach (['heading', 'button', 'decline', 'disclosure_title'] as $key) {
            $id = 'aff-' . $code . '-' . $key;
            $textFields .= '<p><label for="' . $h($id) . '">' . $h($key) . '</label></p>'
                . '<input id="' . $h($id) . '" name="' . $h($code . '_' . $key) . '" type="text" value="' . $h((string) ($texts[$code][$key] ?? '')) . '">';
        }
        foreach (['body', 'disclosure_body'] as $key) {
            $id = 'aff-' . $code . '-' . $key;
            $textFields .= '<p><label for="' . $h($id) . '">' . $h($key) . '</label></p>'
                . '<textarea id="' . $h($id) . '" name="' . $h($code . '_' . $key) . '" rows="4">' . $h((string) ($texts[$code][$key] ?? '')) . '</textarea>';
        }
        $textFields .= '</fieldset>';
    }

    return '<section class="aff" lang="' . $h($lang) . '" aria-labelledby="aff-title"><style>' . aff_admin_css() . '</style>'
        . '<h2 id="aff-title">' . $h(aff_t('title', $lang)) . '</h2><p>' . $h(aff_t('intro', $lang)) . '</p>'
        . $errorHtml . $statusHtml
        . aff_form_open($action, $nonce, 'lang')
        . '<fieldset><legend>' . $h(aff_t('language', $lang)) . '</legend>'
        . '<label class="aff-choice" for="aff-lang-en"><input id="aff-lang-en" type="radio" name="aff_lang" value="en"' . ($lang === 'en' ? ' checked' : '') . '><span>English</span></label>'
        . '<label class="aff-choice" for="aff-lang-sv"><input id="aff-lang-sv" type="radio" name="aff_lang" value="sv"' . ($lang === 'sv' ? ' checked' : '') . '><span>Svenska</span></label>'
        . '<button type="submit">' . $h(aff_t('save', $lang)) . '</button></fieldset></form>'
        . '<p><a href="' . $h((string) ($model['disclosure_url'] ?? '#')) . '">' . $h(aff_t('open_disclosure', $lang)) . '</a> '
        . '<a href="' . $h((string) ($model['preview_url'] ?? '#')) . '">' . $h(aff_t('open_preview', $lang)) . '</a></p>'
        . '<section aria-labelledby="aff-disclosure"><h3 id="aff-disclosure">' . $h(aff_t('disclosure', $lang)) . '</h3>'
        . aff_form_open($action, $nonce, 'settings')
        . '<fieldset><legend>' . $h(aff_t('when', $lang)) . '</legend>'
        . aff_radio('aff-mode-never', 'mode', 'never', aff_t('mode_never', $lang), $mode === 'never')
        . aff_radio('aff-mode-always', 'mode', 'always', aff_t('mode_always', $lang), $mode === 'always')
        . aff_radio('aff-mode-first', 'mode', 'first', aff_t('mode_first', $lang), $mode === 'first')
        . '</fieldset>'
        . '<p><label for="aff-auto">' . $h(aff_t('auto', $lang)) . '</label></p><p id="aff-auto-hint">' . $h(aff_t('auto_hint', $lang)) . '</p>'
        . '<input id="aff-auto" name="auto_seconds" type="text" inputmode="numeric" value="' . $h((string) ($settings['auto_seconds'] ?? 0)) . '" aria-describedby="aff-auto-hint">'
        . '<label class="aff-choice" for="aff-locale"><input id="aff-locale" type="checkbox" name="locale_switch" value="1"' . (!empty($settings['locale_switch']) ? ' checked' : '') . '><span>' . $h(aff_t('locale', $lang)) . '</span></label>'
        . '<p><label for="aff-theme">' . $h(aff_t('theme', $lang)) . '</label></p><select id="aff-theme" name="theme">' . $themeOptions . '</select>'
        . '<p><label for="aff-logo">' . $h(aff_t('logo', $lang)) . '</label></p><textarea id="aff-logo" name="logo_svg" rows="4"></textarea>'
        . $textFields
        . '<button type="submit">' . $h(aff_t('save', $lang)) . '</button></form></section>'
        . '<section aria-labelledby="aff-markets"><h3 id="aff-markets">' . $h(aff_t('markets', $lang)) . '</h3>'
        . '<div class="aff-scroll" tabindex="0" role="region" aria-label="' . $h(aff_t('markets', $lang)) . '"><table><caption>' . $h(aff_t('markets', $lang)) . '</caption><thead><tr>'
        . '<th scope="col">' . $h(aff_t('label', $lang)) . '</th><th scope="col">' . $h(aff_t('name', $lang)) . '</th><th scope="col">' . $h(aff_t('tag', $lang)) . '</th>'
        . '</tr></thead><tbody>' . $marketRows . '</tbody></table></div>'
        . '<h4>' . $h(aff_t('add_market', $lang)) . '</h4>'
        . aff_form_open($action, $nonce, 'market')
        . '<p><label for="aff-market-id">' . $h(aff_t('name', $lang)) . '</label></p><input id="aff-market-id" name="id" type="text" required>'
        . '<p><label for="aff-market-label">' . $h(aff_t('label', $lang)) . '</label></p><input id="aff-market-label" name="label" type="text">'
        . '<p><label for="aff-market-hosts">' . $h(aff_t('hosts', $lang)) . '</label></p><input id="aff-market-hosts" name="hosts" type="text" required>'
        . '<fieldset><legend>' . $h(aff_t('mode', $lang)) . '</legend>'
        . aff_radio('aff-market-param', 'mode', 'param', aff_t('mode_param', $lang), true)
        . aff_radio('aff-market-template', 'mode', 'template', aff_t('mode_template', $lang), false)
        . '</fieldset>'
        . '<p><label for="aff-market-param-name">' . $h(aff_t('param', $lang)) . '</label></p><input id="aff-market-param-name" name="tag_param" type="text" value="tag">'
        . '<p><label for="aff-market-template">' . $h(aff_t('template', $lang)) . '</label></p><input id="aff-market-template" name="template" type="text">'
        . '<p><label for="aff-market-tag">' . $h(aff_t('tag', $lang)) . '</label></p><input id="aff-market-tag" name="tag" type="text">'
        . '<p><label for="aff-market-locale">' . $h(aff_t('locale_code', $lang)) . '</label></p><input id="aff-market-locale" name="locale" type="text">'
        . '<button type="submit">' . $h(aff_t('save', $lang)) . '</button></form></section>'
        . '<section aria-labelledby="aff-links"><h3 id="aff-links">' . $h(aff_t('links', $lang)) . '</h3><p>' . $h(aff_t('links_hint', $lang)) . '</p><ul>' . $linkItems . '</ul>'
        . aff_form_open($action, $nonce, 'link')
        . '<p><label for="aff-keyword">' . $h(aff_t('keyword', $lang)) . '</label></p>'
        . '<input id="aff-keyword" name="keyword" type="text" required>'
        . '<input type="hidden" name="enabled" value="1">'
        . '<button type="submit">' . $h(aff_t('turn_on', $lang)) . '</button></form></section>'
        . '<p>' . $h(aff_t('legal', $lang)) . '</p></section>';
}

function aff_form_open(string $action, string $nonce, string $form): string
{
    $h = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    return '<form method="post" action="' . $h($action) . '"><input type="hidden" name="nonce" value="' . $h($nonce) . '">'
        . '<input type="hidden" name="aff_form" value="' . $h($form) . '">';
}

function aff_radio(string $id, string $name, string $value, string $label, bool $checked): string
{
    $h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    return '<label class="aff-choice" for="' . $h($id) . '"><input id="' . $h($id) . '" name="' . $h($name) . '" type="radio" value="' . $h($value) . '"'
        . ($checked ? ' checked' : '') . '><span>' . $h($label) . '</span></label>';
}

function aff_t(string $key, ?string $lang = null): string
{
    $lang ??= aff_admin_lang();
    $strings = [
        'en' => [
            'title' => 'Affiliate links',
            'intro' => 'A short link stays a normal redirect until you turn affiliate tagging on for that keyword. The tag is added only for marketplaces you configure.',
            'language' => 'Language',
            'save' => 'Save',
            'saved' => 'Saved.',
            'problem' => 'There is a problem with the form',
            'disclosure' => 'Disclosure',
            'when' => 'When to show the disclosure',
            'mode_never' => 'Never. Redirect immediately. The disclosure page stays available.',
            'mode_always' => 'Every visit. The visitor chooses whether to continue.',
            'mode_first' => 'First visit. Remembers the choice with a first-party cookie for 180 days.',
            'auto' => 'Automatic continuation, seconds',
            'auto_hint' => 'Leave 0 so nothing continues on its own. 5 to 30 adds a pausable timer. It does not run when the visitor prefers reduced motion.',
            'locale' => 'Send an Amazon product to the visitor’s language when that store has a tag',
            'theme' => 'Theme',
            'logo' => 'Logo SVG',
            'markets' => 'Marketplaces',
            'label' => 'Label',
            'name' => 'Name',
            'tag' => 'Tag',
            'bad_tag' => 'Use letters, numbers, hyphens, or underscores, or leave the tag empty.',
            'add_market' => 'Add a marketplace',
            'hosts' => 'Hosts, separated by commas',
            'mode' => 'How the tag is added',
            'mode_param' => 'Query parameter',
            'mode_template' => 'https address template',
            'param' => 'Parameter name',
            'template' => 'Template with {url} and {tag}',
            'locale_code' => 'Language code',
            'links' => 'Affiliate links',
            'links_hint' => 'New links are off. Turn one on only when you mean it to earn commission.',
            'none' => 'No affiliate links yet.',
            'keyword' => 'Keyword',
            'turn_on' => 'Turn affiliate on',
            'turn_off' => 'Turn affiliate off',
            'missing_keyword' => 'That short keyword was not found.',
            'open_disclosure' => 'Open the disclosure page',
            'open_preview' => 'Preview the disclosure screen',
            'legal' => 'You are responsible for the affiliate programme’s terms and for marking commercial content. This page does not give legal advice. No request is made to a store or network when a link is built.',
        ],
        'sv' => [
            'title' => 'Annonslänkar',
            'intro' => 'En kort länk förblir en vanlig omdirigering tills du slår på annonstagg för just det nyckelordet. Taggen läggs bara till för de butiker du har ställt in.',
            'language' => 'Språk',
            'save' => 'Spara',
            'saved' => 'Sparat.',
            'problem' => 'Det är ett problem med formuläret',
            'disclosure' => 'Reklammärkning',
            'when' => 'När reklamsidan ska visas',
            'mode_never' => 'Aldrig. Gå direkt vidare. Informationssidan finns kvar.',
            'mode_always' => 'Varje besök. Besökaren väljer själv om den vill gå vidare.',
            'mode_first' => 'Första besöket. Valet sparas i en förstapartskaka i 180 dagar.',
            'auto' => 'Automatisk vidaregång, sekunder',
            'auto_hint' => 'Låt 0 stå kvar så att inget går vidare av sig självt. 5 till 30 ger en timer som går att pausa. Den startar inte om besökaren vill ha mindre rörelse.',
            'locale' => 'Skicka en Amazon-produkt till besökarens språk när den butiken har en tagg',
            'theme' => 'Tema',
            'logo' => 'Logotyp, SVG',
            'markets' => 'Butiker',
            'label' => 'Etikett',
            'name' => 'Namn',
            'tag' => 'Tagg',
            'bad_tag' => 'Använd bokstäver, siffror, bindestreck eller understreck, eller lämna taggen tom.',
            'add_market' => 'Lägg till en butik',
            'hosts' => 'Värdnamn, åtskilda med kommatecken',
            'mode' => 'Hur taggen läggs till',
            'mode_param' => 'Parameter i adressen',
            'mode_template' => 'https-mall',
            'param' => 'Parameterns namn',
            'template' => 'Mall med {url} och {tag}',
            'locale_code' => 'Språkkod',
            'links' => 'Annonslänkar',
            'links_hint' => 'Nya länkar är av. Slå bara på en länk när du vill att den ska kunna ge provision.',
            'none' => 'Inga annonslänkar ännu.',
            'keyword' => 'Nyckelord',
            'turn_on' => 'Slå på annons',
            'turn_off' => 'Slå av annons',
            'missing_keyword' => 'Det korta nyckelordet fanns inte.',
            'open_disclosure' => 'Öppna informationssidan',
            'open_preview' => 'Förhandsvisa reklamsidan',
            'legal' => 'Du ansvarar för affiliateprogrammets villkor och för att märka kommersiellt innehåll. Den här sidan är inte juridisk rådgivning. Ingen förfrågan görs till en butik eller ett nätverk när länken byggs.',
        ],
    ];

    return $strings[$lang][$key] ?? $strings['en'][$key] ?? $key;
}

function aff_admin_css(): string
{
    return <<<'CSS'
.aff{color:#1a1a1a;background:#ffffff;font-size:1.125rem;line-height:1.5;max-width:72rem}
.aff h2,.aff h3,.aff h4{color:#1a1a1a;line-height:1.3}
.aff h2{font-size:2rem}
.aff a:any-link{color:#0a2f66}
.aff :focus{outline:none}
.aff :focus-visible{outline:3px solid #0a2f66;outline-offset:3px}
.aff input,.aff button,.aff select,.aff textarea{font:inherit;color:#1a1a1a;background:#ffffff}
.aff input[type="text"],.aff select,.aff textarea{display:block;width:min(100%,40rem);min-height:44px;border:2px solid #1a1a1a;border-radius:4px;padding:.4rem .6rem;margin:.25rem 0 .75rem}
.aff button{min-height:44px;min-width:44px;margin:.4rem .4rem .4rem 0;padding:.5rem 1rem;border:3px solid #0a2f66;border-radius:4px;background:#0a2f66;color:#ffffff;cursor:pointer}
.aff .aff-choice{display:flex;gap:.75rem;align-items:flex-start;min-height:44px;padding:.4rem 0}
.aff input[type="radio"],.aff input[type="checkbox"]{width:1.5rem;height:1.5rem;accent-color:#0a2f66}
.aff section{background:#f3f1ea;border:2px solid #1a1a1a;padding:.25rem 1rem 1rem;margin:1rem 0}
.aff table{border-collapse:collapse;width:100%;background:#ffffff}
.aff caption{text-align:left;font-weight:700}
.aff th,.aff td{border:2px solid #1a1a1a;padding:.5rem;text-align:left;vertical-align:top}
.aff .aff-alert{background:#fdecee;color:#6f1222;border:3px solid #6f1222;padding:.75rem 1rem}
.aff .aff-alert h3,.aff .aff-alert a{color:#6f1222}
.aff .aff-status{background:#e7f4ea;color:#0e2a16;border:3px solid #0e2a16;padding:.75rem 1rem}
.aff .aff-scroll{overflow-x:auto}
@media (forced-colors: active){.aff :focus-visible{outline:3px solid CanvasText}}
CSS;
}
