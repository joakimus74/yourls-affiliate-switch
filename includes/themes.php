<?php

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH') && !defined('AFF_TESTING')) {
    http_response_code(403);
    exit;
}

/**
 * @return array<string, array<string, string>>
 */
function aff_themes(): array
{
    $themes = [
        'neutral' => [
            'id' => 'neutral',
            'label' => 'Neutral',
            'background' => '#ffffff',
            'text' => '#1a1a1a',
            'accent' => '#0a2f66',
            'accent_text' => '#ffffff',
            'border' => '#1a1a1a',
            'focus' => '#0a2f66',
        ],
    ];
    if (function_exists('yourls_apply_filter')) {
        $filtered = yourls_apply_filter('aff_themes', $themes);
        if (is_array($filtered)) {
            foreach ($filtered as $id => $theme) {
                if (!is_string($id) || !is_array($theme) || !preg_match('/^[a-z0-9][a-z0-9-]{0,40}$/', $id)) {
                    continue;
                }
                $clean = aff_clean_theme($id, $theme);
                if ($clean !== null && aff_theme_contrast_ok($clean)) {
                    $themes[$id] = $clean;
                }
            }
        }
    }

    return $themes;
}

/**
 * Public pages use the site theme from Front Page & Themes when this
 * install is still on the neutral affiliate theme.
 *
 * @return array<string, string>
 */
function aff_public_theme(): array
{
    $settings = aff_settings();
    $themes = aff_themes();
    $chosen = $themes[$settings['theme']] ?? $themes['neutral'];
    if ($settings['theme'] === 'neutral' && function_exists('fpt_affiliate_palette')) {
        $bridge = fpt_affiliate_palette();
        if (is_array($bridge) && aff_theme_contrast_ok($bridge)) {
            return $bridge;
        }
    }

    return $chosen;
}

/**
 * @param array<string, mixed> $theme
 * @return array<string, string>|null
 */
function aff_clean_theme(string $id, array $theme): ?array
{
    $colors = [];
    foreach (['background', 'text', 'accent', 'accent_text', 'border', 'focus'] as $key) {
        $hex = aff_normalize_hex((string) ($theme[$key] ?? ''));
        if ($hex === null) {
            return null;
        }
        $colors[$key] = $hex;
    }
    $label = trim(preg_replace('/[\x00-\x1F\x7F]/', '', (string) ($theme['label'] ?? $id)) ?? $id);
    $clean = array_merge($colors, [
        'id' => $id,
        'label' => $label !== '' ? substr($label, 0, 80) : $id,
    ]);
    if (isset($theme['logo']) && is_string($theme['logo']) && $theme['logo'] !== '') {
        $logo = aff_sanitize_svg($theme['logo']);
        if ($logo !== '') {
            $clean['logo'] = $logo;
        }
    }

    return $clean;
}
