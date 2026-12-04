<?php
/**
 * Plugin Name: DTW FAQ-opmaak landings (mu)
 * Description: Zet de vragen en antwoorden die zichtbaar op een landing staan (blok "Vaak gevraagd", <details><summary>) ook als FAQPage-opmaak (JSON-LD) in de pagina. De opmaak wordt bij elke weergave uit de pagina-inhoud gelezen, dus hij is altijd gelijk aan wat de bezoeker ziet. Vragen over betalen na ontvangst gaan niet mee (besluit marketing-manager 3-12-2026). Pagina's die al eigen FAQ-opmaak hebben (gidsen, categorieteksten) worden overgeslagen. Op productie pas met het bestand dtw-faq-opmaak.flag in mu-plugins.
 * Author: Daan (web-dev-agent)
 * Version: 0.1.0
 *
 * Akkoord marketing-manager 3-12-2026 00:05 (SEO-plan D2). Uitzetten: de flag of dit bestand verwijderen.
 */

defined('ABSPATH') || exit;

function dtw_faq_aan() {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    return strpos($host, 'staging.') === 0 || file_exists(WPMU_PLUGIN_DIR . '/dtw-faq-opmaak.flag');
}

function dtw_faq_tekst($html) {
    $t = wp_strip_all_tags(str_replace(array('<br>', '<br/>', '<br />'), ' ', (string) $html));
    $t = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', $t));
}

/** De vragen van een landing, als lijst van [vraag, antwoord]. Leeg als het geen landing is of als er al FAQ-opmaak staat. */
function dtw_faq_vragen($post) {
    if (!($post instanceof WP_Post) || $post->post_type !== 'page') {
        return array();
    }
    $c = (string) $post->post_content;
    if (strpos($c, 'twb-') === false || strpos($c, 'Vaak gevraagd') === false || stripos($c, 'FAQPage') !== false) {
        return array();
    }
    $start = strpos($c, 'Vaak gevraagd');
    if (!preg_match_all('#<details[^>]*>\s*<summary[^>]*>(.*?)</summary>(.*?)</details>#s', substr($c, $start), $m, PREG_SET_ORDER)) {
        return array();
    }
    $uit = array();
    foreach ($m as $x) {
        $v = dtw_faq_tekst($x[1]);
        $a = dtw_faq_tekst($x[2]);
        if ($v === '' || $a === '' || stripos($v . ' ' . $a, 'betalen na ontvangst') !== false) {
            continue;
        }
        $uit[] = array($v, $a);
    }
    return $uit;
}

add_action('wp_head', function () {
    if (!dtw_faq_aan() || !is_page()) {
        return;
    }
    $vragen = dtw_faq_vragen(get_queried_object());
    if (count($vragen) < 2) {
        return;
    }
    $data = array('@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array());
    foreach ($vragen as $q) {
        $data['mainEntity'][] = array('@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $q[1]));
    }
    echo "\n" . '<script type="application/ld+json" class="dtw-faq-opmaak">' . wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
}, 30);
