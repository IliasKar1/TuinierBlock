<?php
/**
 * Plugin Name: DTW contactformulier zonder kapotte reCAPTCHA (mu)
 * Description: Het contactformulier (Gravity Forms, formulier 1) had een reCAPTCHA-veld zonder sleutels. Daardoor werd elk bericht geweigerd ("De reCAPTCHA was ongeldig"), vastgesteld met een testbericht op 31-12 (ja Ilias). Dit bestand haalt elk CAPTCHA-veld uit het formulier en zet in plaats daarvan de onzichtbare spamval (honeypot) van Gravity Forms aan. Ook de voorbeeldtekst in het berichtveld in de je-vorm (doorlichting nr. 17). Testsite: altijd aan. Productie: pas met het bestand dtw-contactformulier.flag in mu-plugins.
 * Author: Daan (web-dev-agent)
 * Version: 0.1.0
 */
defined('ABSPATH') || exit;

function dtw_cf_aan() {
    $host = isset($_SERVER['HTTP_HOST']) ? strtolower($_SERVER['HTTP_HOST']) : (string) wp_parse_url(get_option('siteurl'), PHP_URL_HOST);
    return strpos($host, 'staging.') === 0 || file_exists(WPMU_PLUGIN_DIR . '/dtw-contactformulier.flag');
}

function dtw_cf_formulier($form) {
    if (!dtw_cf_aan() || !is_array($form) || empty($form['fields'])) {
        return $form;
    }
    $velden = array();
    foreach ($form['fields'] as $veld) {
        $type = is_object($veld) ? $veld->type : (isset($veld['type']) ? $veld['type'] : '');
        if ($type === 'captcha') {
            continue;
        }
        if (is_object($veld) && $veld->type === 'textarea' && strpos((string) $veld->placeholder, 'Heeft u vragen') !== false) {
            $veld->placeholder = 'Typ hier je vraag.';
        }
        $velden[] = $veld;
    }
    $form['fields'] = $velden;
    $form['enableHoneypot'] = true;
    return $form;
}
foreach (array('gform_pre_render', 'gform_pre_validation', 'gform_pre_submission_filter') as $dtw_cf_haak) {
    add_filter($dtw_cf_haak, 'dtw_cf_formulier', 20);
}
unset($dtw_cf_haak);
