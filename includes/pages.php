<?php

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH') && !defined('AFF_TESTING')) {
    http_response_code(403);
    exit;
}

/**
 * @param array<string, mixed> $model
 */
function aff_render_interstitial(array $model): string
{
    $lang = (string) ($model['lang'] ?? 'sv');
    $texts = is_array($model['texts'] ?? null) ? $model['texts'] : aff_default_texts()[$lang];
    $theme = is_array($model['theme'] ?? null) ? $model['theme'] : aff_themes()['neutral'];
    $h = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $auto = (int) ($model['auto_seconds'] ?? 0);
    $title = (string) ($texts['heading'] ?? 'Reklam');
    $continue = (string) ($model['continue_url'] ?? '#');
    $decline = (string) ($model['decline_url'] ?? '#');
    $otherLang = $lang === 'sv' ? 'en' : 'sv';
    $switch = (string) ($model['lang_url'] ?? '#');
    $logo = aff_sanitize_svg((string) ($model['logo'] ?? ''));
    $logoHtml = $logo !== '' ? '<div class="aff-logo" aria-hidden="true">' . $logo . '</div>' : '';
    $markets = is_array($model['markets'] ?? null) ? $model['markets'] : [];
    $marketHtml = '';
    if (count($markets) > 1) {
        $options = '';
        $current = (string) ($model['market'] ?? '');
        foreach ($markets as $id => $label) {
            $options .= '<option value="' . $h((string) $id) . '"' . ((string) $id === $current ? ' selected' : '') . '>' . $h((string) $label) . '</option>';
        }
        $marketHtml = '<form class="aff-market" method="get" action="' . $h((string) ($model['form_action'] ?? '')) . '">'
            . '<input type="hidden" name="lang" value="' . $h($lang) . '">'
            . '<label for="aff-market">' . $h((string) ($texts['store'] ?? 'Store')) . '</label>'
            . '<select id="aff-market" name="aff_market">' . $options . '</select>'
            . '<button type="submit">' . $h($lang === 'sv' ? 'Visa den här butiken' : 'Use this store') . '</button></form>';
    }
    $timer = '';
    if ($auto >= 5) {
        $timer = '<p id="aff-countdown" role="status" aria-live="polite">' . $h(str_replace('{seconds}', (string) $auto, (string) $texts['countdown'])) . '</p>'
            . '<button type="button" id="aff-pause" data-paused="' . $h((string) ($texts['paused'] ?? '')) . '">' . $h((string) $texts['pause']) . '</button>';
    }
    $preview = !empty($model['preview']) ? '<p class="aff-note">' . $h((string) ($texts['preview'] ?? '')) . '</p>' : '';

    return '<!DOCTYPE html><html lang="' . $h($lang) . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . $h($title) . '</title><style>' . aff_public_css($theme) . '</style></head><body>'
        . '<a class="aff-skip" href="#aff-continue">' . $h($lang === 'sv' ? 'Hoppa till knappen' : 'Skip to the button') . '</a>'
        . '<main><p class="aff-kicker">' . $h($title) . '</p><h1>' . $h($title) . '</h1>'
        . $logoHtml
        . '<p id="aff-body">' . nl2br($h((string) ($texts['body'] ?? ''))) . '</p>'
        . '<p>' . $h((string) ($texts['store'] ?? 'Store')) . ': <strong>' . $h((string) ($model['host'] ?? '')) . '</strong></p>'
        . $preview
        . $marketHtml
        . '<p class="aff-actions"><a class="aff-button" id="aff-continue" href="' . $h($continue) . '">' . $h((string) $texts['button']) . '</a></p>'
        . '<p><a href="' . $h($decline) . '">' . $h((string) $texts['decline']) . '</a></p>'
        . '<p><a href="' . $h((string) ($model['disclosure_url'] ?? $decline)) . '">' . $h((string) $texts['more']) . '</a></p>'
        . '<nav aria-label="' . $h((string) $texts['language']) . '"><a href="' . $h($switch) . '" hreflang="' . $h($otherLang) . '" lang="' . $h($otherLang) . '">'
        . $h($otherLang === 'sv' ? 'Svenska' : 'English') . '</a></nav>'
        . $timer
        . '</main>' . aff_timer_script($auto) . '</body></html>';
}

/**
 * @param array<string, mixed> $model
 */
function aff_render_disclosure(array $model): string
{
    $lang = (string) ($model['lang'] ?? 'sv');
    $texts = is_array($model['texts'] ?? null) ? $model['texts'] : aff_default_texts()[$lang];
    $theme = is_array($model['theme'] ?? null) ? $model['theme'] : aff_themes()['neutral'];
    $h = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $otherLang = $lang === 'sv' ? 'en' : 'sv';
    $switch = (string) ($model['lang_url'] ?? 'yourls-loader.php?aff_page=disclosure&lang=' . $otherLang);
    $body = '';
    foreach (preg_split("/\n{2,}/", (string) ($texts['disclosure_body'] ?? '')) ?: [] as $paragraph) {
        if (trim($paragraph) !== '') {
            $body .= '<p>' . nl2br($h(trim($paragraph))) . '</p>';
        }
    }

    return '<!DOCTYPE html><html lang="' . $h($lang) . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . $h((string) $texts['disclosure_title']) . '</title><style>' . aff_public_css($theme) . '</style></head><body>'
        . '<main><p class="aff-kicker">' . $h((string) $texts['heading']) . '</p>'
        . '<h1>' . $h((string) $texts['disclosure_title']) . '</h1>' . $body
        . '<nav aria-label="' . $h((string) $texts['language']) . '"><a href="' . $h($switch) . '" hreflang="' . $h($otherLang) . '" lang="' . $h($otherLang) . '">'
        . $h($otherLang === 'sv' ? 'Svenska' : 'English') . '</a></nav></main></body></html>';
}

/**
 * @param array<string, string> $theme
 */
function aff_public_css(array $theme): string
{
    $bg = (string) ($theme['background'] ?? '#ffffff');
    $text = (string) ($theme['text'] ?? '#1a1a1a');
    $accent = (string) ($theme['accent'] ?? '#0a2f66');
    $accentText = (string) ($theme['accent_text'] ?? '#ffffff');
    $border = (string) ($theme['border'] ?? '#1a1a1a');
    $focus = (string) ($theme['focus'] ?? '#0a2f66');

    return 'body{margin:0;background:' . $bg . ';color:' . $text . ';font:1.125rem/1.5 Georgia,serif}'
        . 'main{max-width:40rem;margin:0 auto;padding:2rem 1.25rem}'
        . 'h1{font-size:2rem;line-height:1.3;margin:0 0 1rem}'
        . '.aff-kicker{font-weight:700;letter-spacing:.04em;text-transform:uppercase;margin:0 0 .5rem}'
        . 'a:any-link{color:' . $accent . '}'
        . 'a.aff-button:any-link{display:inline-flex;align-items:center;justify-content:center;min-height:44px;min-width:44px;margin:.5rem 0;padding:.6rem 1.2rem;background:' . $accent . ';color:' . $accentText . ';text-decoration:none;border:3px solid ' . $border . ';border-radius:4px;font:inherit}'
        . 'button,select{font:inherit;color:' . $text . ';background:' . $bg . ';min-height:44px;border:2px solid ' . $border . ';border-radius:4px;padding:.4rem .6rem}'
        . 'button{margin:.4rem .4rem .4rem 0;padding:.5rem 1rem;cursor:pointer}'
        . '.aff-skip{position:absolute;left:-999px;top:0}'
        . '.aff-skip:focus{left:1rem;top:1rem;background:' . $bg . ';color:' . $text . ';padding:.5rem 1rem;z-index:1}'
        . ':focus{outline:none}:focus-visible{outline:3px solid ' . $focus . ';outline-offset:3px}'
        . '.aff-logo svg{width:8rem;height:auto}'
        . '@media (prefers-reduced-motion: reduce){*{animation:none !important;transition:none !important}}'
        . '@media (forced-colors: active){:focus-visible{outline:3px solid CanvasText}}';
}

function aff_timer_script(int $seconds): string
{
    if ($seconds < 5) {
        return '';
    }
    $seconds = min(30, $seconds);

    return '<script>document.addEventListener("DOMContentLoaded",function(){'
        . 'if(window.matchMedia&&window.matchMedia("(prefers-reduced-motion: reduce)").matches){return;}'
        . 'var left=' . $seconds . ',paused=false,status=document.getElementById("aff-countdown"),button=document.getElementById("aff-pause"),link=document.getElementById("aff-continue"),timer;'
        . 'if(!status||!button||!link){return;}'
        . 'var template=status.textContent||"";'
        . 'button.addEventListener("click",function(){paused=true;window.clearInterval(timer);status.textContent=button.getAttribute("data-paused")||"";'
        . 'button.setAttribute("aria-pressed","true");});'
        . 'timer=window.setInterval(function(){if(paused){window.clearInterval(timer);return;}left-=1;if(left<=0){window.clearInterval(timer);window.location.assign(link.href);return;}'
        . 'status.textContent=template.replace(/\\d+/,String(left));},1000);});</script>';
}
