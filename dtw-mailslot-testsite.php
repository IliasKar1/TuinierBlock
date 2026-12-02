<?php
/**
 * Plugin Name: DTW Mailslot testsite (mu)
 * Description: Alleen op de testsite: mail gaat alleen naar adressen van de winkel zelf (@detuinierwinkel.nl). Alle andere mail (klanten uit de gekopieerde database) wordt tegengehouden en in een logboek gezet. Op productie doet dit bestand niets.
 * Author: Daan (web-dev-agent)
 * Version: 0.1.0
 *
 * Aanleiding 2-12-2026: reviewverzoeken (SEO-plan B2) worden op de testsite gebouwd; de testsite bevat echte klantgegevens.
 * Logboek: GET /wp-json/dtw/v1/mailslot (alleen beheerders), de laatste 50 tegengehouden mails (aan, onderwerp, tijd).
 */

defined('ABSPATH') || exit;

function dtw_ms_testsite() {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    return strpos($host, 'staging.') === 0;
}

add_filter('pre_wp_mail', function ($null, $atts) {
    if (!dtw_ms_testsite()) {
        return $null;
    }
    $aan = $atts['to'] ?? array();
    $aan = is_array($aan) ? $aan : explode(',', (string) $aan);
    $toegestaan = true;
    foreach ($aan as $a) {
        if (!preg_match('/@detuinierwinkel\.nl\s*>?\s*$/i', trim((string) $a))) {
            $toegestaan = false;
        }
    }
    $koppen = isset($atts['headers']) ? (is_array($atts['headers']) ? implode("\n", $atts['headers']) : (string) $atts['headers']) : '';
    if (preg_match('/^(cc|bcc):/im', $koppen)) {
        $toegestaan = false;
    }
    if ($toegestaan) {
        return $null;
    }
    $log = get_option('dtw_mailslot_log', array());
    array_unshift($log, array('tijd' => current_time('mysql'), 'aan' => count($aan) . ' adres(sen)', 'onderwerp' => (string) ($atts['subject'] ?? '')));
    update_option('dtw_mailslot_log', array_slice($log, 0, 50), false);
    return true; // doen alsof verstuurd, niets verzonden
}, 1, 2);

add_action('rest_api_init', function () {
    if (!dtw_ms_testsite()) {
        return;
    }
    register_rest_route('dtw/v1', '/mailslot', array(
        'methods' => 'GET',
        'permission_callback' => function () { return current_user_can('manage_options'); },
        'callback' => function () { return get_option('dtw_mailslot_log', array()); },
    ));
});