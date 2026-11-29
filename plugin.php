<?php
/*
Plugin Name: Affiliate Switch
Plugin URI: https://yourls.org/
Description: Opt-in affiliate tags for short links, with an accessible advertising disclosure. No store is contacted when a link is built.
Version: 1.0.0
Author: YOURLS AI Connector contributors
Author URI: https://yourls.org/
License: MIT
*/

if (!defined('YOURLS_ABSPATH')) {
    http_response_code(403);
    exit;
}

define('AFF_VERSION', '1.0.0');

require_once __DIR__ . '/includes/contrast.php';
require_once __DIR__ . '/includes/sanitize.php';
require_once __DIR__ . '/includes/texts.php';
require_once __DIR__ . '/includes/markets.php';
require_once __DIR__ . '/includes/rewrite.php';
require_once __DIR__ . '/includes/store.php';
require_once __DIR__ . '/includes/themes.php';
require_once __DIR__ . '/includes/pages.php';
require_once __DIR__ . '/includes/redirect.php';
require_once __DIR__ . '/includes/api.php';
require_once __DIR__ . '/includes/admin.php';

foreach ([
    'get-affiliate-settings' => 'aff_api_settings',
    'set-affiliate-settings' => 'aff_api_save_settings',
    'list-affiliate-markets' => 'aff_api_markets',
    'set-affiliate-market' => 'aff_api_set_market',
    'list-affiliate-links' => 'aff_api_links',
    'set-link-affiliate' => 'aff_api_set_link',
] as $affAction => $affCallback) {
    yourls_add_filter('api_action_' . $affAction, $affCallback);
}

yourls_add_filter('ai_connector_actions', 'aff_filter_actions');
yourls_add_action('plugins_loaded', 'aff_maybe_public_page');
yourls_add_action('plugins_loaded', 'aff_register_admin_page');
yourls_add_action('pre_redirect', 'aff_pre_redirect', 10, 2);
yourls_add_filter('redirect_location', 'aff_filter_location', 10, 2);
