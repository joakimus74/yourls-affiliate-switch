<?php

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH') && !defined('AFF_TESTING')) {
    http_response_code(403);
    exit;
}

/**
 * Default public copy. The owner can replace it. This is a starting point
 * for a clear advertising label, not a legal opinion.
 *
 * @return array<string, array<string, string>>
 */
function aff_default_texts(): array
{
    return [
        'sv' => [
            'heading' => 'Reklam',
            'body' => 'Det här är en annonslänk. Om du handlar via länken kan avsändaren få provision från butiken. Du betalar inte mer för det. Du väljer själv om du vill gå vidare.',
            'button' => 'Fortsätt till butiken',
            'decline' => 'Nej tack',
            'disclosure_title' => 'Reklam och annonslänkar',
            'disclosure_body' => "En del länkar på den här webbplatsen är annonslänkar. De är märkta Reklam. Om du köper något via en sådan länk kan avsändaren få provision från butiken. Priset för dig är detsamma.\n\nAs an Amazon Associate the site owner may earn from qualifying purchases. Motsvarande gäller andra butiker när en sådan länk används.\n\nLänken skickar dig till butikens egen webbplats. Den här webbplatsen säljer inte dina uppgifter och anropar ingen annan tjänst för att visa den här sidan.",
            'pause' => 'Pausa',
            'paused' => 'Automatisk vidaregång är pausad.',
            'countdown' => 'Sidan går vidare om {seconds} sekunder. Du kan pausa.',
            'store' => 'Butik',
            'more' => 'Läs om hur annonslänkar fungerar',
            'language' => 'Språk',
            'preview' => 'Förhandsvisning. Ingen butik öppnas från den här vyn.',
        ],
        'en' => [
            'heading' => 'Advertising',
            'body' => 'This is an affiliate link. If you buy through it, the site owner may earn a commission from the store. You do not pay more. You choose whether to continue.',
            'button' => 'Continue to the store',
            'decline' => 'No thanks',
            'disclosure_title' => 'Advertising disclosure',
            'disclosure_body' => "Some links on this site are advertising links. They are labelled Advertising. If you buy through one, the site owner may earn a commission from the store. The price for you is the same.\n\nAs an Amazon Associate the site owner may earn from qualifying purchases. The same idea applies to other stores when such a link is used.\n\nThe link sends you to the store's own website. This site does not sell your data and does not call any other service to show this page.",
            'pause' => 'Pause',
            'paused' => 'Automatic continuation is paused.',
            'countdown' => 'The page continues in {seconds} seconds. You can pause it.',
            'store' => 'Store',
            'more' => 'Read how advertising links work',
            'language' => 'Language',
            'preview' => 'Preview. This view does not open a store.',
        ],
    ];
}

/**
 * @param array<string, mixed> $stored
 * @return array<string, array<string, string>>
 */
function aff_merge_texts(array $stored): array
{
    $texts = aff_default_texts();
    foreach (['sv', 'en'] as $lang) {
        $incoming = is_array($stored[$lang] ?? null) ? $stored[$lang] : [];
        foreach ($texts[$lang] as $key => $default) {
            $value = trim((string) ($incoming[$key] ?? ''));
            if ($value !== '') {
                $texts[$lang][$key] = aff_plain_text($value, $key === 'disclosure_body' ? 4000 : 600);
            }
        }
    }

    return $texts;
}

/**
 * @param array<string, mixed> $input
 * @return array<string, array<string, string>>
 */
function aff_clean_texts(array $input): array
{
    return aff_merge_texts($input);
}

function aff_plain_text(string $value, int $limit): string
{
    $value = strip_tags($value);
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? '';
    if (strlen($value) > $limit) {
        $value = substr($value, 0, $limit);
    }

    return trim($value);
}

function aff_request_lang(): string
{
    $query = strtolower((string) ($_GET['lang'] ?? ''));
    if (in_array($query, ['sv', 'en'], true)) {
        return $query;
    }
    $header = (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
    $primary = aff_primary_language($header);

    return $primary === 'sv' ? 'sv' : 'en';
}
