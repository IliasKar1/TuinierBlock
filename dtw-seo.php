<?php
/**
 * Plugin Name: DTW Titel en omschrijving (mu)
 * Description: Geeft pagina's een eigen titel en omschrijving voor zoekmachines via de velden dtw_seo_title en dtw_seo_desc (gevuld door WebDev/landings/publish.py en WebDev/home/build_categorie.py). Op een productcategorie en de winkelpagina gelden de velden van de pagina "cat-inhoud-<slug>". Is een veld leeg, dan blijft de instelling van Yoast gelden. Haalt daarnaast de oude productpagina's die naar een landing doorverwijzen uit de sitemap.
 * Author: Daan (web-dev-agent)
 * Version: 0.1.7
 *
 * Uitzetten: dit bestand verwijderen of hernoemen. De velden blijven staan maar doen dan niets.
 */

defined('ABSPATH') || exit;

/** De twee velden, te vullen via de REST API door wie pagina's mag bewerken. */
add_action('init', function () {
    $velden = array(
        'page' => array('dtw_seo_title', 'dtw_seo_desc', 'dtw_seo_h1'),
        'post' => array('dtw_seo_title', 'dtw_seo_desc'),
    );
    foreach ($velden as $soort => $keys) {
        foreach ($keys as $key) {
            register_post_meta($soort, $key, array(
                'type'              => 'string',
                'single'            => true,
                'show_in_rest'      => true,
                'sanitize_callback' => 'sanitize_text_field',
                'auth_callback'     => function () {
                    return current_user_can('edit_pages');
                },
            ));
        }
    }
});

/** De pagina of het bericht waarvan de velden gelden voor wat de bezoeker nu bekijkt, of null. */
function dtw_seo_bron() {
    if (is_page()) {
        $page = get_queried_object();
        return ($page instanceof WP_Post) ? $page : null;
    }
    // De berichtenpagina (/blogs/): het thema bouwt hem op; de velden staan op de pagina die als berichtenpagina is ingesteld.
    if (is_home() && !is_front_page()) {
        $id   = (int) get_option('page_for_posts');
        $page = $id ? get_post($id) : null;
        return ($page instanceof WP_Post) ? $page : null;
    }
    // Een los blogbericht.
    if (is_singular('post')) {
        $post = get_queried_object();
        return ($post instanceof WP_Post) ? $post : null;
    }
    if (isset($_GET['oud'])) {
        return null;
    }
    if (function_exists('dtw_cat_is_staging') && function_exists('dtw_cat_content_page') && dtw_cat_is_staging()) {
        $page = dtw_cat_content_page();
        return ($page instanceof WP_Post) ? $page : null;
    }
    return null;
}

function dtw_seo_veld($key, $standaard) {
    $page = dtw_seo_bron();
    if (!$page) {
        return $standaard;
    }
    $waarde = trim((string) get_post_meta($page->ID, $key, true));
    return $waarde !== '' ? $waarde : $standaard;
}

foreach (array('wpseo_title', 'wpseo_opengraph_title', 'wpseo_twitter_title') as $dtw_seo_filter) {
    add_filter($dtw_seo_filter, function ($titel) {
        return dtw_seo_veld('dtw_seo_title', $titel);
    }, 99);
}
foreach (array('wpseo_metadesc', 'wpseo_opengraph_desc', 'wpseo_twitter_description') as $dtw_seo_filter) {
    add_filter($dtw_seo_filter, function ($tekst) {
        return dtw_seo_veld('dtw_seo_desc', $tekst);
    }, 99);
}
unset($dtw_seo_filter);

/** Ook in de gestructureerde gegevens van Yoast (naam en omschrijving van de pagina). */
add_filter('wpseo_schema_webpage', function ($data) {
    if (!is_array($data)) {
        return $data;
    }
    $titel = dtw_seo_veld('dtw_seo_title', '');
    $tekst = dtw_seo_veld('dtw_seo_desc', '');
    if ($titel !== '') {
        $data['name'] = $titel;
    }
    if ($tekst !== '') {
        $data['description'] = $tekst;
    }
    return $data;
}, 99);

/**
 * De vaste zin "Bestel de ... tegen de beste prijzen online met gratis verzending" (standaardomschrijving voor producten
 * in de instellingen van Yoast) gaat van alle productpagina's: bezorging is alleen gratis vanaf 100 euro en
 * "de beste prijzen" is niet te onderbouwen (besluit marketing-manager 24-11-2026).
 * De omschrijving voor delen (og:description) wordt gelijk aan de eigen omschrijving van het product; is die er niet, dan blijft het veld leeg.
 */
function dtw_seo_is_sjabloonzin($tekst) {
    return is_string($tekst) && stripos($tekst, 'tegen de beste prijzen online met gratis verzending') !== false;
}

function dtw_seo_eigen_productomschrijving() {
    if (!is_singular('product')) {
        return '';
    }
    $tekst = trim((string) get_post_meta(get_queried_object_id(), '_yoast_wpseo_metadesc', true));
    return dtw_seo_is_sjabloonzin($tekst) ? '' : $tekst;
}

add_filter('wpseo_metadesc', function ($tekst) {
    return dtw_seo_is_sjabloonzin($tekst) ? dtw_seo_eigen_productomschrijving() : $tekst;
}, 100);

foreach (array('wpseo_opengraph_desc', 'wpseo_twitter_description') as $dtw_seo_filter) {
    add_filter($dtw_seo_filter, function ($tekst) {
        if (!is_singular('product')) {
            return $tekst;
        }
        $eigen = dtw_seo_eigen_productomschrijving();
        if ($eigen !== '') {
            return $eigen;
        }
        return dtw_seo_is_sjabloonzin($tekst) ? '' : $tekst;
    }, 100);
}
unset($dtw_seo_filter);

add_filter('wpseo_schema_webpage', function ($data) {
    if (is_array($data) && isset($data['description']) && dtw_seo_is_sjabloonzin($data['description'])) {
        $eigen = dtw_seo_eigen_productomschrijving();
        if ($eigen !== '') {
            $data['description'] = $eigen;
        } else {
            unset($data['description']);
        }
    }
    return $data;
}, 100);

/**
 * De categorie Best sellers blijft bestaan maar hoort niet in Google (besluit marketing-manager 24-11-2026):
 * "niet indexeren" op de pagina en niet in de sitemap.
 */
add_filter('wpseo_robots', function ($robots) {
    if (is_tax('product_cat', 'best-sellers')) {
        return 'noindex, follow';
    }
    // Merkpagina's met een of twee producten (besluit marketing-manager 24-11-2026 19:08); de merkpagina Vitavia blijft te indexeren.
    if (is_tax('product_brand', array('globel', 'pergart'))) {
        return 'noindex, follow';
    }
    return $robots;
}, 100);

add_filter('wpseo_exclude_from_sitemap_by_term_ids', function ($ids) {
    $ids  = is_array($ids) ? $ids : array();
    $term = get_term_by('slug', 'best-sellers', 'product_cat');
    if ($term && !is_wp_error($term)) {
        $ids[] = (int) $term->term_id;
    }
    foreach (array('globel', 'pergart') as $merk) {
        $term = get_term_by('slug', $merk, 'product_brand');
        if ($term && !is_wp_error($term)) {
            $ids[] = (int) $term->term_id;
        }
    }
    return $ids;
});

/**
 * Hoofdkop (h1) op twee pagina's die het thema zonder kop toont:
 * de berichtenpagina (tekst uit het veld dtw_seo_h1 van die pagina) en de merkpagina van Vitavia.
 */
add_action('flatsome_after_header', function () {
    $kop = '';
    if (is_home() && !is_front_page()) {
        $kop = dtw_seo_veld('dtw_seo_h1', '');
    } elseif (is_tax('product_brand', 'vitavia')) {
        $kop = 'Vitavia tuinkassen';
    }
    if ($kop === '') {
        return;
    }
    echo '<div class="container" style="padding-top:30px;"><h1 style="text-align:center; font-size:clamp(34px, 5vw, 46px); line-height:1.15; margin-bottom:0.3em;">' . esc_html($kop) . '</h1></div>';
}, 30);

/**
 * Zes pagina's die niet in Google horen (technische controle 22-11, punt 3; lijst marketing-manager 30-11, punt 2):
 * winkelwagen, mijn account, verlanglijst, de oude pagina Sitemap, "Let's Keep In Touch" en de testpagina Elementor #9606.
 * Niet indexeren en niet in de sitemap. Op productie pas met het bestand dtw-seo-zes.flag in mu-plugins.
 */
const DTW_SEO_ZES = array('winkelwagen', 'mijn-account', 'verlanglijst', 'sitemap', 'lets-keep-in-touch', 'elementor-9606');

function dtw_seo_zes_aan() {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    return strpos($host, 'staging.') === 0 || file_exists(WPMU_PLUGIN_DIR . '/dtw-seo-zes.flag');
}

add_filter('wpseo_robots', function ($robots) {
    if (dtw_seo_zes_aan() && is_page(DTW_SEO_ZES)) {
        return 'noindex, follow';
    }
    return $robots;
}, 100);

add_filter('wpseo_exclude_from_sitemap_by_post_ids', function ($ids) {
    $ids = is_array($ids) ? $ids : array();
    if (!dtw_seo_zes_aan()) {
        return $ids;
    }
    foreach (DTW_SEO_ZES as $slug) {
        $p = get_page_by_path($slug, OBJECT, 'page');
        if ($p) {
            $ids[] = (int) $p->ID;
        }
    }
    return array_values(array_unique(array_map('intval', $ids)));
}, 20);

/**
 * Blog over bestrijdingsmiddelen offline (besluit marketing-manager 22-11 19:25, keuze A): het bericht staat op concept;
 * het oude adres verwijst blijvend door naar de pagina Blogs. Op productie pas met dtw-seo-zes.flag.
 */
add_action('template_redirect', function () {
    if (!dtw_seo_zes_aan() || !is_404()) {
        return;
    }
    $pad = trim((string) wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
    if ($pad === 'houd-je-fruit-en-groente-gezond-en-veilig') {
        wp_safe_redirect(home_url('/blogs/'), 301);
        exit;
    }
}, 5);
/**
 * Auteur van blogs en gidsen is De Tuinierwinkel zelf (Sanne, D1: "Auteur: De Tuinierwinkel"), niet de oude bureaus
 * (MagneetMarketing, crossmediahouse) of het publicatieaccount. In de artikelopmaak wordt de organisatie de auteur;
 * het losse Person-blok vervalt. Op productie pas met het bestand dtw-seo-gidsen.flag in mu-plugins
 * (samen met de doorverwijzingen hieronder).
 */
function dtw_seo_gidsen_aan() {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    return strpos($host, 'staging.') === 0 || file_exists(WPMU_PLUGIN_DIR . '/dtw-seo-gidsen.flag');
}

add_filter('wpseo_schema_article', function ($data) {
    if (!is_array($data) || !dtw_seo_gidsen_aan() || !is_singular('post')) {
        return $data;
    }
    $data['author'] = array('@type' => 'Organization', '@id' => home_url('/#organization'), 'name' => 'De Tuinierwinkel', 'url' => home_url('/'));
    return $data;
}, 20);

add_filter('wpseo_schema_needs_author', function ($nodig) {
    return (dtw_seo_gidsen_aan() && is_singular('post')) ? false : $nodig;
}, 20);

add_filter('wpseo_meta_author', function ($naam) {
    return (dtw_seo_gidsen_aan() && is_singular('post')) ? 'De Tuinierwinkel' : $naam;
}, 20);

add_filter('wpseo_enhanced_slack_data', function ($data) {
    if (is_array($data) && dtw_seo_gidsen_aan() && is_singular('post')) {
        foreach ($data as $label => $waarde) {
            if (stripos($label, 'geschreven') !== false || stripos($label, 'written') !== false) {
                $data[$label] = 'De Tuinierwinkel';
            }
        }
    }
    return $data;
}, 20);

/**
 * Opruimen tegen kannibalisatie (C4 punt 3, akkoord marketing-manager 2-12 13:30): oude blogs gaan op concept
 * en hun adres verwijst blijvend door. Alleen bij een 404, dus pas als het bericht niet meer gepubliceerd is.
 */
const DTW_SEO_DOORVERWIJZEN = array(
    'de-voordelen-van-een-stalen-frame-fundering-voor-je-kweekkas' => '/tuinkas-fundering-en-plek/',
    'top-7-fouten-tuinkas-kopen'                                   => '/tuinkas-kopen-hier-moet-je-op-letten-gids-2025/',
    'tips-voor-het-kopen-van-een-kweekkas'                         => '/tuinkas-kopen-hier-moet-je-op-letten-gids-2025/',
);

add_action('template_redirect', function () {
    if (!dtw_seo_gidsen_aan() || !is_404()) {
        return;
    }
    $pad = trim((string) wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
    if (isset(DTW_SEO_DOORVERWIJZEN[$pad])) {
        wp_safe_redirect(home_url(DTW_SEO_DOORVERWIJZEN[$pad]), 301);
        exit;
    }
}, 5);

/** Oude productpagina's die naar een landing doorverwijzen horen niet in de sitemap. */
add_filter('wpseo_exclude_from_sitemap_by_post_ids', function ($ids) {
    $ids = is_array($ids) ? $ids : array();
    if (!function_exists('dtw_lr_is_staging') || !dtw_lr_is_staging() || !function_exists('dtw_lr_map')) {
        return $ids;
    }
    $landings = dtw_lr_landing_ids();
    foreach ((function_exists('dtw_lr_alle') ? dtw_lr_alle() : dtw_lr_map()) as $product_id => $slug) {
        if (isset($landings[$slug])) {
            $ids[] = (int) $product_id;
        }
    }
    return array_values(array_unique(array_map('intval', $ids)));
});
