<?php
/**
 * Plugin Name: DTW testsite stil
 * Description: Alleen op de testsite: Pixel Manager (Google Ads + GA4) en TrackBee staan uit, zodat testbezoek en testbestellingen niet in de echte cijfers komen (aanleiding: 2 GA4-aankopen van testbestellingen op 24-12). Voor een bewuste meettest: schakelbestand dtw-testsite-meten.flag in mu-plugins zetten en daarna weer weghalen. Op productie doet dit bestand niets. Besluit Ilias 27-12.
 * Version: 0.1.0
 */
if (!defined('ABSPATH')) { exit; }

function dtw_ts_is_testsite() {
    $host = isset($_SERVER['HTTP_HOST']) ? strtolower($_SERVER['HTTP_HOST']) : (string) wp_parse_url(get_option('siteurl'), PHP_URL_HOST);
    return strpos($host, 'staging.') === 0;
}

function dtw_ts_stil() {
    return dtw_ts_is_testsite() && !file_exists(WPMU_PLUGIN_DIR . '/dtw-testsite-meten.flag');
}

add_filter('option_active_plugins', function ($plugins) {
    if (!is_array($plugins) || !dtw_ts_stil()) { return $plugins; }
    /* In het beheer (behalve ajax) de echte lijst laten, anders kan opslaan in het pluginscherm ze blijvend uitzetten. */
    if (is_admin() && !wp_doing_ajax()) { return $plugins; }
    $uit = array(
        'woocommerce-google-adwords-conversion-tracking-tag/wgact.php',
        'trackbee-connect/trackbee-connect.php',
    );
    return array_values(array_diff($plugins, $uit));
}, 1);

add_action('admin_notices', function () {
    if (dtw_ts_stil() && current_user_can('activate_plugins')) {
        echo '<div class="notice notice-info"><p><strong>Testsite stil:</strong> Pixel Manager en TrackBee doen op de voorkant van de testsite niets (mu-plugin dtw-testsite-stil). Voor een meettest: dtw-testsite-meten.flag in mu-plugins.</p></div>';
    }
});
