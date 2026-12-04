<?php
/**
 * Plugin Name: DTW llms.txt (mu)
 * Description: Serveert /llms.txt: een korte samenvatting van deTuinierwinkel voor AI-zoekmachines (SEO-plan H2), met links naar de belangrijkste pagina's en gidsen. Alleen feiten die al goedgekeurd op de site staan. Op productie pas met het bestand dtw-llms.flag in mu-plugins.
 * Author: Daan (web-dev-agent)
 * Version: 0.1.0
 *
 * Wachtrij marketing-manager 4-12-2026, punt 4. Uitzetten: de flag of dit bestand verwijderen.
 */

defined('ABSPATH') || exit;

function dtw_llms_aan() {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    return strpos($host, 'staging.') === 0 || file_exists(WPMU_PLUGIN_DIR . '/dtw-llms.flag');
}

function dtw_llms_tekst() {
    $u = function ($pad) { return home_url($pad); };
    $r = array();
    $r[] = '# deTuinierwinkel';
    $r[] = '';
    $r[] = '> Webwinkel in tuinkassen van Vitavia: een familiebedrijf uit Gouda, sinds 2022. Tuinkassen, muurkassen en orangerieën van 0,9 tot 13 m², plus kweekbakken en funderingsframes. Betalen met iDEAL, Bancontact of na ontvangst. Kassen worden gratis bezorgd in Nederland en België; eigen monteurs door heel Nederland. Advies via WhatsApp, elke dag van 9 tot 22 uur.';
    $r[] = '';
    $r[] = 'Alle kassen zijn van één merk, Vitavia. Maten, m², beglazing en of het funderingsframe in de doos zit, komen uit de artikelgegevens van de fabrikant. Prijzen staan op de pagina van elk model.';
    $r[] = '';
    $r[] = '## Over ons';
    $feiten = get_page_by_path('de-tuinierwinkel-in-het-kort');
    if ($feiten && $feiten->post_status === 'publish') {
        $r[] = '- [deTuinierwinkel in het kort](' . $u('/de-tuinierwinkel-in-het-kort/') . '): de feiten op één pagina (betalen, bezorgen, levertijd, montage, garantie, retour, contact)';
    }
    $r[] = '- [Over ons](' . $u('/over-ons/') . '): wie we zijn en hoe we werken';
    $r[] = '- [Bezorgen en retourneren](' . $u('/bezorgen-en-retourneringen/') . ')';
    $r[] = '- [Veelgestelde vragen](' . $u('/faq/') . ')';
    $r[] = '- [Contact](' . $u('/contact/') . '): WhatsApp en telefoon 06-40501317, info@detuinierwinkel.nl';
    $r[] = '';
    $r[] = '## Kassen';
    $r[] = '- [Tuinkassen](' . $u('/product-categorie/tuinkas-kopen/') . '): alle tuinkassen van Vitavia, met filters op type, oppervlak en beglazing';
    $r[] = '- [Kleine tuinkassen](' . $u('/kleine-tuinkassen/') . '): tot en met 4 m²';
    $r[] = '- [Grote tuinkassen](' . $u('/grote-tuinkassen/') . '): vanaf 8 m²';
    $r[] = '- [Muurkassen](' . $u('/product-categorie/muurkas/') . '): de Ida in zes maten, voor tegen een muur';
    $r[] = '- [Orangerieën](' . $u('/product-categorie/orangerie/') . '): Sirius, Fortuna en Playa';
    $r[] = '- [Kweekbakken en kweekkassen](' . $u('/product-categorie/kweekbakken/') . ')';
    $r[] = '- [Fundering](' . $u('/product-categorie/fundering/') . '): het stalen funderingsframe';
    $r[] = '';
    $r[] = '## Gidsen';
    $r[] = '- [Hulp bij kiezen](' . $u('/hulp-bij-kiezen/') . '): overzicht van de gidsen';
    $r[] = '- [Welke maat tuinkas past bij jou?](' . $u('/welke-maat-tuinkas/') . ')';
    $r[] = '- [Tuinkas: glas of polycarbonaat?](' . $u('/tuinkas-glas-of-polycarbonaat/') . ')';
    $r[] = '- [Tuinkas zonder vergunning: wanneer mag het?](' . $u('/tuinkas-vergunning/') . ')';
    $r[] = '- [Fundering en de beste plek voor je tuinkas](' . $u('/tuinkas-fundering-en-plek/') . ')';
    $r[] = '- [Een kas op je balkon of terras](' . $u('/creeer-groen-paradijs-op-balkon-met-hobbykweekkas/') . ')';
    $r[] = '';
    return implode("\n", $r) . "\n";
}

add_action('init', function () {
    if (!dtw_llms_aan()) {
        return;
    }
    $pad = (string) wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if ($pad !== '/llms.txt') {
        return;
    }
    status_header(200);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex');
    echo dtw_llms_tekst();
    exit;
}, 1);
