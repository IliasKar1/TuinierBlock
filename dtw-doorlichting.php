<?php
/**
 * Plugin Name: DTW doorlichting ronde 1 (mu)
 * Description: Punten uit de site-doorlichting van 30-12 (werklijst MM, ronde 1): alleen de betaallogo's die we echt aanbieden (B1), leesbaar actief tabje op productpagina's (B4), WhatsApp-knop niet over de bestelknop (B7), en bij afrekenen de teksten van Sanne (T4: blogarchief zonder "#1 tuinwinkel" en zonder tuinwinkel.nl; T7, T8, T9: bankoverschrijving, iDEAL en Bancontact in de je-vorm, "kortingscode" in plaats van "waardebon" en geen Engelse regel). Ronde 2 (vanaf 0.2.0): lege categorie Berging accessoires uit Google (B6). Ronde 3 (vanaf 0.4.0): stappen en koppen bij afrekenen (T11, B31), 404-tekst (T16), /category/blog/ naar /blogs/ (B18), /merk/vitavia/ naar /winkel/ (B17), /winkel/ alleen in de paginasitemap (B24). Ja van Ilias 31-12 voor de testsite. Testsite: altijd aan. Productie: pas met het bestand dtw-doorlichting.flag in mu-plugins.
 * Author: Daan (web-dev-agent)
 * Version: 0.4.0
 */
defined('ABSPATH') || exit;

function dtw_dl_aan() {
    $host = isset($_SERVER['HTTP_HOST']) ? strtolower($_SERVER['HTTP_HOST']) : (string) wp_parse_url(get_option('siteurl'), PHP_URL_HOST);
    return strpos($host, 'staging.') === 0 || file_exists(WPMU_PLUGIN_DIR . '/dtw-doorlichting.flag');
}

/* B1: Flatsome-betaallogo's (voettekst en productpagina): alleen iDEAL en Bancontact.
   Overschrijving en betalen na ontvangst hebben geen logo; die staan als tekst bij het afrekenen. */
function dtw_dl_betaallogos($iconen) {
    if (!dtw_dl_aan() || is_admin()) {
        return $iconen;
    }
    return array('ideal', 'bancontact');
}
add_filter('theme_mod_payment_icons', 'dtw_dl_betaallogos', 99);
/* Het blok onder "In winkelwagen" gebruikt de shortcode met een eigen lijst (attribuut icons): die ook beperken. */
function dtw_dl_betaallogos_shortcode($uit, $tag, $attr, $m) {
    if ($tag !== 'ux_payment_icons' || !dtw_dl_aan() || is_admin() || !empty($GLOBALS['dtw_dl_bezig'])) {
        return $uit;
    }
    $attr = is_array($attr) ? $attr : array();
    $attr['icons'] = 'ideal,bancontact';
    $GLOBALS['dtw_dl_bezig'] = true;
    $html = do_shortcode('[ux_payment_icons ' . implode(' ', array_map(function ($k, $v) {
        return is_int($k) ? esc_attr($v) : $k . '="' . esc_attr($v) . '"';
    }, array_keys($attr), $attr)) . ']');
    $GLOBALS['dtw_dl_bezig'] = false;
    return $html;
}
add_filter('pre_do_shortcode_tag', 'dtw_dl_betaallogos_shortcode', 10, 4);
/* Het blok onder "In winkelwagen" op de productpagina heeft een vaste lijst van 10 logo's in het thema.
   Rond dat stuk de uitvoer opvangen en alleen iDEAL en Bancontact laten staan (herkend aan hun eigen tekening). */
function dtw_dl_logo_start() {
    if (dtw_dl_aan()) {
        ob_start();
        $GLOBALS['dtw_dl_ob'] = true;
    }
}
function dtw_dl_logo_eind() {
    if (empty($GLOBALS['dtw_dl_ob'])) {
        return;
    }
    $GLOBALS['dtw_dl_ob'] = false;
    $html = ob_get_clean();
    $houden = array('M50.355 15.931', 'M10.18 16.143h21.532');   // iDEAL, Bancontact
    $gevonden = 0;
    foreach ($houden as $teken) {
        $gevonden += substr_count($html, $teken) ? 1 : 0;
    }
    if ($gevonden === count($houden)) {
        $html = preg_replace_callback('#<div class="payment-icon">.*?</svg>\s*</div>#s', function ($m) use ($houden) {
            foreach ($houden as $teken) {
                if (strpos($m[0], $teken) !== false) {
                    return $m[0];
                }
            }
            return '';
        }, $html);
    }
    echo $html;
}
add_action('woocommerce_single_product_summary', 'dtw_dl_logo_start', 29);
add_action('woocommerce_single_product_summary', 'dtw_dl_logo_eind', 31);

/* T7, T8: naam en uitleg van de betaalmethodes (teksten Sanne, BEVINDINGEN_tekst-en-feiten nr. 7 en 8). */
function dtw_dl_betaalnaam($titel, $id = '') {
    if (!dtw_dl_aan()) {
        return $titel;
    }
    $namen = array(
        'pay_gateway_ideal' => 'iDEAL',
        'bacs'              => 'Bankoverschrijving',
    );
    return isset($namen[$id]) ? $namen[$id] : $titel;
}
add_filter('woocommerce_gateway_title', 'dtw_dl_betaalnaam', 99, 2);

function dtw_dl_betaaluitleg($tekst, $id = '') {
    if (!dtw_dl_aan()) {
        return $tekst;
    }
    $uitleg = array(
        'pay_gateway_ideal'      => 'Je betaalt veilig via de app of de website van je eigen bank.',
        'pay_gateway_mistercash' => 'Je betaalt veilig met Bancontact. Daarvoor heb je een Belgische bankrekening nodig.',
        'bacs'                   => 'Je maakt het bedrag zelf over op onze bankrekening. Gebruik je bestelnummer als betalingsreferentie.',
    );
    return isset($uitleg[$id]) ? $uitleg[$id] : $tekst;
}
add_filter('woocommerce_gateway_description', 'dtw_dl_betaaluitleg', 99, 2);

/* T9: "waardebon" wordt "kortingscode" (zo heet het in de voorwaarden), en de Engelse regel wordt Nederlands. */
function dtw_dl_teksten($vertaling, $tekst, $domein) {
    if ($domein !== 'woocommerce' || !dtw_dl_aan()) {
        return $vertaling;
    }
    static $kaart = array(
        'If you have a coupon code, please apply it below.' => 'Vul je kortingscode hieronder in.',
        'Have a coupon?'               => 'Heb je een kortingscode?',
        'Click here to enter your code' => 'Klik hier om hem in te vullen',
        'Apply coupon'                 => 'Code toepassen',
        'Coupon code'                  => 'Kortingscode',
        'Coupon:'                      => 'Kortingscode:',
        'Coupon: %s'                   => 'Kortingscode: %s',
    );
    return isset($kaart[$tekst]) ? $kaart[$tekst] : $vertaling;
}
add_filter('gettext', 'dtw_dl_teksten', 99, 3);

/* B4 en B7: opmaak. */
function dtw_dl_stijl() {
    if (!dtw_dl_aan()) {
        return;
    }
    ?>
<style id="dtw-doorlichting">
/* B4: actief tabje op productpagina's was donkergroen op zwart */
/* dtw-rebrand zet de tekst van een actief tabje (#main .tabs > li.active > a) met !important op bosgroen; daarom #main ervoor */
#main .product-tabs.nav-pills > li.active > a,
#main .product-tabs.nav-pills > li.active > a:hover { background-color:#1F3D2B !important; color:#F4EFE2 !important; }
#main .product-tabs.nav-pills > li > a { color:#1F3D2B; }
/* B7: WhatsApp-knop boven de vaste koopbalk van de landings zolang die in beeld is */
.ht-ctc-chat { transition: bottom .25s ease; }
body:has(.twb-stickybar.is-visible) .ht-ctc-chat { bottom: 92px !important; }
@media (max-width: 849px) {
  body:has(.twb-stickybar.is-visible) .ht-ctc-chat { bottom: 120px !important; }
  /* winkelwagen en afrekenen: de knop lag over "Plaats bestelling" */
  body.woocommerce-cart .ht-ctc-chat, body.woocommerce-checkout .ht-ctc-chat { display: none !important; }
}
</style>
    <?php
}
add_action('wp_head', 'dtw_dl_stijl', 99);

/* T4: blogarchief /category/blog/ (teksten Sanne, nr. 4). Yoast had "#1 tuinwinkel" en de naam van een andere site. */
function dtw_dl_is_blogarchief() {
    return dtw_dl_aan() && !is_admin() && is_category('blog');
}
function dtw_dl_blog_titel($titel) {
    return dtw_dl_is_blogarchief() ? 'Blog: tuinkassen kiezen, plaatsen en gebruiken | deTuinierwinkel' : $titel;
}
function dtw_dl_blog_desc($tekst) {
    return dtw_dl_is_blogarchief() ? 'Gidsen over het kiezen, plaatsen en gebruiken van een tuinkas: de maat, glas of kanaalplaat, de fundering, de vergunning en kweken op je balkon.' : $tekst;
}
foreach (array('wpseo_title', 'wpseo_opengraph_title', 'wpseo_twitter_title') as $dtw_dl_f) {
    add_filter($dtw_dl_f, 'dtw_dl_blog_titel', 120);
}
foreach (array('wpseo_metadesc', 'wpseo_opengraph_desc', 'wpseo_twitter_description') as $dtw_dl_f) {
    add_filter($dtw_dl_f, 'dtw_dl_blog_desc', 120);
}
unset($dtw_dl_f);
function dtw_dl_blog_h1($titel) {
    return dtw_dl_is_blogarchief() ? 'Blog' : $titel;
}
add_filter('get_the_archive_title', 'dtw_dl_blog_h1', 99);
/* Flatsome zet zelf "Categorie archieven: %s" boven het archief (vertaling van 'Category Archives: %s'). */
function dtw_dl_blog_kop($vertaling, $tekst, $domein) {
    if ($domein === 'flatsome' && $tekst === 'Category Archives: %s' && dtw_dl_is_blogarchief()) {
        return '%s';
    }
    return $vertaling;
}
add_filter('gettext', 'dtw_dl_blog_kop', 99, 3);
function dtw_dl_blog_naam($naam) {
    return dtw_dl_is_blogarchief() ? 'Blog' : $naam;
}
add_filter('single_cat_title', 'dtw_dl_blog_naam', 99);
/* Yoast zet de oude titel en omschrijving ook in het schema (CollectionPage). */
function dtw_dl_blog_schema($data) {
    if (dtw_dl_is_blogarchief() && is_array($data)) {
        $data['name'] = dtw_dl_blog_titel('');
        $data['description'] = dtw_dl_blog_desc('');
    }
    return $data;
}
add_filter('wpseo_schema_webpage', 'dtw_dl_blog_schema', 120);

/* Ronde 2, B6: lege categorie Berging accessoires (0 producten, oude u-vormtekst) niet in Google en niet in de sitemap. Het menu-item is uitgezet. */
function dtw_dl_lege_cat() {
    return dtw_dl_aan() && !is_admin() && function_exists('is_product_category') && is_product_category('berging-accessoires');
}
function dtw_dl_lege_cat_robots($robots) {
    return dtw_dl_lege_cat() ? 'noindex, follow' : $robots;
}
add_filter('wpseo_robots', 'dtw_dl_lege_cat_robots', 120);
function dtw_dl_lege_cat_sitemap($ids) {
    if (!dtw_dl_aan()) {
        return $ids;
    }
    $term = get_term_by('slug', 'berging-accessoires', 'product_cat');
    if ($term) {
        $ids = is_array($ids) ? $ids : array();
        $ids[] = (int) $term->term_id;
    }
    return $ids;
}
add_filter('wpseo_exclude_from_sitemap_by_term_ids', 'dtw_dl_lege_cat_sitemap', 120);

/* Ronde 2, B10/B13: zoeken.
 * - Zoeken zonder producttype (/?s=ida gaf een lege pagina) zoekt voortaan in de producten.
 * - Bij producten alleen op de naam zoeken ("fundering" gaf bijna alle kassen, omdat het woord in hun tekst staat).
 * - Een kas met een eigen landing linkt in de zoekresultaten direct naar die landing, niet naar het oude /product/-adres dat doorverwijst.
 * - Tekst van het aantal: "13 resultaten" in plaats van "Alle 13 resultaten wordt getoond". */
function dtw_dl_is_zoeken($query = null) {
    if (wp_doing_ajax()) {
        return isset($_REQUEST['action']) && $_REQUEST['action'] === 'flatsome_ajax_search_products';
    }
    if (is_admin() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return false;
    }
    return $query ? ($query->is_main_query() && $query->is_search()) : is_search();
}
function dtw_dl_zoek_producten($query) {
    if (!dtw_dl_aan() || !dtw_dl_is_zoeken($query) || (string) $query->get('s') === '') {
        return;
    }
    $query->set('dtw_alleen_titel', 1);
}
add_action('pre_get_posts', 'dtw_dl_zoek_producten', 5);
function dtw_dl_zoek_titel($search, $query) {
    if (!dtw_dl_aan() || !$query->get('dtw_alleen_titel') || $search === '') {
        return $search;
    }
    global $wpdb;
    $woorden = preg_split('/\s+/', trim((string) $query->get('s')));
    $delen = array();
    foreach ($woorden as $w) {
        if ($w !== '') {
            $delen[] = $wpdb->prepare("{$wpdb->posts}.post_title LIKE %s", '%' . $wpdb->esc_like($w) . '%');
        }
    }
    return $delen ? ' AND (' . implode(' AND ', $delen) . ') ' : $search;
}
add_filter('posts_search', 'dtw_dl_zoek_titel', 50, 2);
function dtw_dl_zoek_link($url, $post) {
    if (!dtw_dl_aan() || !function_exists('dtw_lr_alle') || !function_exists('dtw_lr_is_staging') || !dtw_lr_is_staging() || !dtw_dl_is_zoeken()) {
        return $url;
    }
    $map = dtw_lr_alle();
    $id = is_object($post) ? (int) $post->ID : (int) $post;
    if (isset($map[$id])) {
        $page = get_page_by_path($map[$id]);
        if ($page && $page->post_status === 'publish') {
            return get_permalink($page);
        }
    }
    return $url;
}
add_filter('post_type_link', 'dtw_dl_zoek_link', 50, 2);
function dtw_dl_aantal($vertaling, $enkel, $meer, $n, $domein) {
    if ($domein !== 'woocommerce' || !dtw_dl_aan()) {
        return $vertaling;
    }
    if ($enkel === 'Showing all %d result') {
        return $n == 1 ? '%d resultaat' : '%d resultaten';
    }
    if ($enkel === 'Showing %1$d&ndash;%2$d of %3$d result') {
        return $n == 1 ? '%1$d&ndash;%2$d van %3$d resultaat' : '%1$d&ndash;%2$d van %3$d resultaten';
    }
    return $vertaling;
}
add_filter('ngettext', 'dtw_dl_aantal', 20, 5);
function dtw_dl_aantal_enkel($vertaling, $tekst, $domein) {
    if ($domein === 'woocommerce' && $tekst === 'Showing the single result' && dtw_dl_aan()) {
        return '1 resultaat';
    }
    return $vertaling;
}
add_filter('gettext', 'dtw_dl_aantal_enkel', 20, 3);

/* B13: zoeken zonder producttype (/?s=ida) gaf het berichtensjabloon zonder resultaten. Doorsturen naar het productzoeken. */
function dtw_dl_zoek_door() {
    if (!dtw_dl_aan() || is_admin() || !is_search() || isset($_GET['post_type']) || (string) get_query_var('s') === '') {
        return;
    }
    wp_safe_redirect(add_query_arg(array('s' => rawurlencode((string) get_query_var('s')), 'post_type' => 'product'), home_url('/')), 302);
    exit;
}
add_action('template_redirect', 'dtw_dl_zoek_door', 5);

/* ===== Ronde 3 (0.4.0) ===== */

/* T11/B31: stappen bovenaan winkelwagen en afrekenen, en de 404-tekst (T16).
   Herkend aan de Engelse bron of de huidige Nederlandse vertaling, in elk tekstdomein. */
function dtw_dl_r3_teksten($vertaling, $tekst, $domein) {
    if (!dtw_dl_aan() || is_admin()) {
        return $vertaling;
    }
    static $kaart = array(
        'Checkout details'   => 'Gegevens en betalen',
        'Afrekeningsdetails' => 'Gegevens en betalen',
        'Order Complete'     => 'Bestelling geplaatst',
        'Order Afgerond'     => 'Bestelling geplaatst',
        'Oops! Die pagina kan niet worden gevonden.' => 'Deze pagina bestaat niet (meer).',
        'Het lijkt erop dat er niets is gevonden. Probeer een van onderstaande links of de zoekbalk.' => 'Zoek hieronder verder, of bekijk alle kassen.',
    );
    if (isset($kaart[$vertaling])) {
        return $kaart[$vertaling];
    }
    if (isset($kaart[$tekst])) {
        return $kaart[$tekst];
    }
    return $vertaling;
}
add_filter('gettext', 'dtw_dl_r3_teksten', 98, 3);

/* B31: een eigen (onzichtbare) hoofdkop op winkelwagen en afrekenen; de voorwaardentekst die bij afrekenen
   wordt ingevoegd, krijgt daar een h2 in plaats van een h1. */
function dtw_dl_r3_kop_tekst($tekst) {
    echo '<h1 class="screen-reader-text">' . esc_html($tekst) . '</h1>';
}
function dtw_dl_r3_kop_wagen() {
    if (dtw_dl_aan()) { dtw_dl_r3_kop_tekst('Winkelwagen'); }
}
function dtw_dl_r3_kop_afrekenen() {
    if (dtw_dl_aan()) { dtw_dl_r3_kop_tekst('Afrekenen'); }
}
add_action('woocommerce_before_cart', 'dtw_dl_r3_kop_wagen', 1);
add_action('woocommerce_cart_is_empty', 'dtw_dl_r3_kop_wagen', 1);
add_action('woocommerce_before_checkout_form', 'dtw_dl_r3_kop_afrekenen', 1);
function dtw_dl_r3_voorwaarden_h2($html) {
    if (!dtw_dl_aan() || !function_exists('is_checkout') || !is_checkout()) {
        return $html;
    }
    return str_replace(array('<h1', '</h1>'), array('<h2', '</h2>'), $html);
}
add_filter('woocommerce_format_content', 'dtw_dl_r3_voorwaarden_h2', 99);

/* B18: /category/blog/ is dubbel met /blogs/: doorsturen en uit de sitemap.
   B17: /merk/vitavia/ toont het oude winkelsjabloon: doorsturen naar /winkel/ (het hele aanbod is Vitavia). */
function dtw_dl_r3_door() {
    if (!dtw_dl_aan() || is_admin()) {
        return;
    }
    if (is_category('blog')) {
        $blogs = (int) get_option('page_for_posts');
        $doel  = $blogs ? get_permalink($blogs) : home_url('/blogs/');
        $pagina = (int) get_query_var('paged');
        if ($pagina > 1) {
            $doel = trailingslashit($doel) . 'page/' . $pagina . '/';
        }
        wp_safe_redirect($doel, 301);
        exit;
    }
    if (is_tax('product_brand', 'vitavia')) {
        wp_safe_redirect(home_url('/winkel/'), 301);
        exit;
    }
}
add_action('template_redirect', 'dtw_dl_r3_door', 4);
function dtw_dl_r3_sitemap_termen($ids) {
    if (!dtw_dl_aan()) {
        return $ids;
    }
    $ids = is_array($ids) ? $ids : array();
    foreach (array(array('blog', 'category'), array('vitavia', 'product_brand')) as $t) {
        $term = get_term_by('slug', $t[0], $t[1]);
        if ($term && !is_wp_error($term)) {
            $ids[] = (int) $term->term_id;
        }
    }
    return $ids;
}
add_filter('wpseo_exclude_from_sitemap_by_term_ids', 'dtw_dl_r3_sitemap_termen', 121);

/* B24: /winkel/ staat in de paginasitemap; niet nog eens als archief in de productsitemap. */
function dtw_dl_r3_geen_archief($link, $post_type) {
    if (dtw_dl_aan() && $post_type === 'product') {
        return false;
    }
    return $link;
}
add_filter('wpseo_sitemap_post_type_archive_link', 'dtw_dl_r3_geen_archief', 20, 2);

