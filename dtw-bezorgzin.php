<?php
/**
 * Plugin Name: DTW Bezorgzin bovenbalk (mu)
 * Description: Vervangt "Eigen bezorgingsdienst" in de bovenbalk van het thema (Flatsome, topbar links) door "Gratis bezorgd vanaf € 100, ook in België" (gratis geldt vanaf € 100, NL en BE gelijk; MM 6-12). Bezorging door ons geldt alleen als de kas op voorraad is (eigenaar 2-12-2026), dus de oude zin klopt niet altijd. Op productie pas met het bestand dtw-bezorgzin.flag in mu-plugins.
 * Author: Daan (web-dev-agent)
 * Version: 0.1.1
 *
 * Uitzetten: dit bestand of de flag verwijderen; de instelling van het thema is niet aangeraakt.
 */

defined('ABSPATH') || exit;

function dtw_bezorgzin_aan() {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    return strpos($host, 'staging.') === 0 || file_exists(WPMU_PLUGIN_DIR . '/dtw-bezorgzin.flag');
}

foreach (array('topbar_left', 'topbar_right', 'top_right_text') as $dtw_bz_mod) {
    add_filter('theme_mod_' . $dtw_bz_mod, function ($waarde) {
        if (!is_string($waarde) || !dtw_bezorgzin_aan()) {
            return $waarde;
        }
        return str_ireplace('Eigen bezorgingsdienst', 'Gratis bezorgd vanaf &euro; 100, ook in Belgi&euml;', $waarde);
    }, 20);
}
unset($dtw_bz_mod);
