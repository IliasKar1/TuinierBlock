<?php
/**
 * Plugin Name: DTW Maatvolgorde (mu)
 * Description: De maatlijst van Fundering tuinkas (eigenschap Maat, pa_groote) volgt de termvolgorde (900, 1300, ... 11500). wp_get_post_terms sorteert op naam, ook als de eigenschap op "aangepaste volgorde" staat; Variation Swatches toont die lijst. Dit filter sorteert op de termvolgorde (term meta "order").
 * Author: Daan (web-dev-agent)
 * Version: 0.1.0
 *
 * Ja van Ilias in de chat van Daan, 30-12-2026 (prio-lijst punt 8). Uitzetten: dit bestand verwijderen.
 */

defined('ABSPATH') || exit;

function dtw_mv_sorteer($terms, $product_id, $taxonomy, $args) {
    if ($taxonomy !== 'pa_groote' || !is_array($terms) || count($terms) < 2) {
        return $terms;
    }
    $eerste = reset($terms);
    if (!is_object($eerste) && !is_numeric($eerste)) {
        return $terms;
    }
    usort($terms, function ($a, $b) {
        $ia = is_object($a) ? (int) $a->term_id : (int) $a;
        $ib = is_object($b) ? (int) $b->term_id : (int) $b;
        return ((int) get_term_meta($ia, 'order', true)) <=> ((int) get_term_meta($ib, 'order', true));
    });
    return $terms;
}
add_filter('woocommerce_get_product_terms', 'dtw_mv_sorteer', 20, 4);

/* Tijdelijk (testsite): telt de aanroepen, zichtbaar als html-commentaar onderaan de pagina. */
function dtw_mv_teller($terms, $product_id, $taxonomy, $args) {
    if (strpos((string) wp_parse_url(home_url(), PHP_URL_HOST), 'staging.') === 0) {
        $GLOBALS['dtw_mv_n'][] = $taxonomy . ':' . (is_array($terms) ? count($terms) : '-');
    }
    return $terms;
}
add_filter('woocommerce_get_product_terms', 'dtw_mv_teller', 1, 4);
function dtw_mv_na($terms, $product_id, $taxonomy, $args) {
    if ($taxonomy === 'pa_groote' && is_array($terms) && strpos((string) wp_parse_url(home_url(), PHP_URL_HOST), 'staging.') === 0) {
        $GLOBALS['dtw_mv_n'][] = 'NA:' . implode(',', array_map(function ($t) { return is_object($t) ? $t->slug . '=' . get_term_meta($t->term_id, 'order', true) : (string) $t; }, array_slice($terms, 0, 4)));
    }
    return $terms;
}
add_filter('woocommerce_get_product_terms', 'dtw_mv_na', 9999, 4);
add_action('wp_footer', function () {
    if (strpos((string) wp_parse_url(home_url(), PHP_URL_HOST), 'staging.') === 0) {
        echo "\n<!-- dtw-maatvolgorde: " . esc_html(implode(' ', isset($GLOBALS['dtw_mv_n']) ? $GLOBALS['dtw_mv_n'] : array('geen'))) . " -->\n";
    }
}, 999);
