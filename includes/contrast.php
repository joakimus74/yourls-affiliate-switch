<?php

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH') && !defined('AFF_TESTING')) {
    http_response_code(403);
    exit;
}

function aff_contrast_ratio(string $foreground, string $background): float
{
    $lighter = max(aff_relative_luminance($foreground), aff_relative_luminance($background));
    $darker = min(aff_relative_luminance($foreground), aff_relative_luminance($background));

    return ($lighter + 0.05) / ($darker + 0.05);
}

function aff_relative_luminance(string $hex): float
{
    $channels = [];
    foreach (aff_hex_to_rgb($hex) as $channel) {
        $s = $channel / 255;
        $channels[] = $s <= 0.04045 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
    }

    return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
}

/**
 * @return array{0: int, 1: int, 2: int}
 */
function aff_hex_to_rgb(string $hex): array
{
    $hex = ltrim(trim($hex), '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
        return [0, 0, 0];
    }

    return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
}

function aff_normalize_hex(string $value): ?string
{
    $value = strtolower(trim($value));
    if (preg_match('/^#([0-9a-f]{3})$/', $value, $short)) {
        $chars = $short[1];

        return '#' . $chars[0] . $chars[0] . $chars[1] . $chars[1] . $chars[2] . $chars[2];
    }
    if (preg_match('/^#([0-9a-f]{6})$/', $value, $full)) {
        return '#' . $full[1];
    }

    return null;
}

/**
 * @param array<string, string> $theme
 */
function aff_theme_contrast_ok(array $theme): bool
{
    $pairs = [
        [$theme['text'] ?? '', $theme['background'] ?? ''],
        [$theme['accent_text'] ?? '', $theme['accent'] ?? ''],
        [$theme['accent'] ?? '', $theme['background'] ?? ''],
    ];
    foreach ($pairs as [$fore, $back]) {
        if (aff_normalize_hex((string) $fore) === null || aff_normalize_hex((string) $back) === null) {
            return false;
        }
        if (aff_contrast_ratio((string) $fore, (string) $back) + 0.001 < 7) {
            return false;
        }
    }

    return true;
}
