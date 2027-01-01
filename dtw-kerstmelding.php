<?php
/**
 * Plugin Name: DTW Kerstmelding levertijd (mu)
 * Description: Melding dat bestellingen na vrijdag 18-12 pas vanaf de tweede week van januari worden geleverd (leverancier EPH dicht met de feestdagen; opdracht MM 16-12-2026 17:10). Een balk boven de kop op elke pagina (ook op de telefoon, waar de bovenbalk van het thema verborgen is), een regel onder de levertijd op de landings en een regel op de gewone productpagina's. Gaat vanzelf uit op 5-1-2027 00:00 (Amsterdam): de levering loopt weer vanaf 5-1 (Ilias in de chat, 1-1-2027; de datum 11-1 uit de werklijst klopte niet). Tekst van Sanne (doorlichting 30-12 nr. 6). Op landings en productpagina's alleen de regel bij de levertijd, niet ook de balk (doorlichting B9: één plek). Op productie pas met het bestand dtw-kerstmelding.flag in mu-plugins.
 * Author: Daan (web-dev-agent)
 * Version: 0.2.1
 *
 * Uitzetten: dit bestand of de flag verwijderen. Er wordt niets in de database opgeslagen.
 */

defined('ABSPATH') || exit;

const DTW_KM_TOT  = '2027-01-05 00:00:00';
const DTW_KM_TEKST = 'Bestel je nu? Dan leveren we vanaf de tweede week van januari. Onze leverancier is met de feestdagen gesloten.';

function dtw_km_aan() {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    if (strpos($host, 'staging.') !== 0 && !file_exists(WPMU_PLUGIN_DIR . '/dtw-kerstmelding.flag')) {
        return false;
    }
    try {
        $nu  = new DateTimeImmutable('now', wp_timezone());
        $tot = new DateTimeImmutable(DTW_KM_TOT, wp_timezone());
    } catch (Exception $e) {
        return false;
    }
    return $nu < $tot;
}

/** Pagina's met een eigen regel bij de levertijd (landings en productpagina's): daar geen balk. */
function dtw_km_heeft_regel() {
    if (function_exists('is_product') && is_product()) {
        return true;
    }
    if (is_page()) {
        $post = get_queried_object();
        return ($post instanceof WP_Post) && strpos((string) $post->post_content, 'twb-hero-title-mobile') !== false;
    }
    return false;
}

/** Balk boven de kop, op de overige pagina's. */
function dtw_km_balk() {
    static $klaar = false;
    if ($klaar || is_admin() || !dtw_km_aan() || dtw_km_heeft_regel()) {
        return;
    }
    $klaar = true;
    echo '<div class="dtw-kerstmelding" role="note" style="background:#1F3D2B;color:#F4EFE2;font-size:14px;line-height:1.45;text-align:center;padding:9px 16px;">'
        . '<strong style="color:#D9A441;">Bestel je nu?</strong> '
        . 'Dan leveren we vanaf de tweede week van januari. Onze leverancier is met de feestdagen gesloten.'
        . '</div>';
}
add_action('wp_body_open', 'dtw_km_balk', 1);
add_action('flatsome_before_header', 'dtw_km_balk', 1);

/** Regel in de levertijd-box, voor zowel landing als productpagina. */
function dtw_km_regel() {
    return '<span class="dtw-kerst-lever" style="display:block;margin-top:6px;padding:8px 10px;background:#FBF3E2;border-left:3px solid #D9A441;color:#1F3D2B;font-size:13px;line-height:1.45;">'
        . esc_html(DTW_KM_TEKST) . '</span>';
}

/** Landings: direct onder "Op voorraad, verzending in 5-10 werkdagen". */
add_filter('the_content', function ($html) {
    if (!is_string($html) || !is_page() || !dtw_km_aan() || strpos($html, 'twb-hero-title-mobile') === false) {
        return $html;
    }
    $zin = 'Op voorraad, verzending in 5-10 werkdagen</span>';
    $pos = strpos($html, $zin);
    if ($pos === false) {
        return $html;
    }
    $pos += strlen($zin);
    return substr($html, 0, $pos) . dtw_km_regel() . substr($html, $pos);
}, 99);

/** Gewone productpagina's: onder de prijs. */
add_action('woocommerce_single_product_summary', function () {
    if (dtw_km_aan()) {
        echo '<div style="margin:0 0 14px;">' . dtw_km_regel() . '</div>';
    }
}, 15);
