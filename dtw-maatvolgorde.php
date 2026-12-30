<?php
/**
 * Plugin Name: DTW Maatvolgorde (mu)
 * Description: De maatlijst van Fundering tuinkas (eigenschap Maat, pa_groote) volgt de termvolgorde (900, 1300, ... 11500). wp_get_post_terms sorteert op naam, ook als de eigenschap op "aangepaste volgorde" staat; Variation Swatches toont die lijst. Dit filter sorteert op de termvolgorde (term meta "order_pa_groote", zoals de REST-koppeling die opslaat; anders "order").
 * Author: Daan (web-dev-agent)
 * Version: 0.1.1
 *
 * Ja van Ilias in de chat van Daan, 30-12-2026 (prio-lijst punt 8). Uitzetten: dit bestand verwijderen.
 */

defined('ABSPATH') || exit;

/* De REST-koppeling van WooCommerce bewaart de volgorde van eigenschapstermen onder "order_pa_<naam>", WooCommerce zelf leest "order". */
function dtw_mv_sleutel($t, $taxonomy) {
    $id = is_object($t) ? (int) $t->term_id : (int) $t;
    $v = get_term_meta($id, 'order_' . $taxonomy, true);
    if ($v === '' || $v === false) {
        $v = get_term_meta($id, 'order', true);
    }
    return (int) $v;
}

function dtw_mv_sorteer($terms, $product_id, $taxonomy, $args) {
    if ($taxonomy !== 'pa_groote' || !is_array($terms) || count($terms) < 2) {
        return $terms;
    }
    $eerste = reset($terms);
    if (!is_object($eerste) && !is_numeric($eerste)) {
        return $terms;
    }
    usort($terms, function ($a, $b) use ($taxonomy) {
        return dtw_mv_sleutel($a, $taxonomy) <=> dtw_mv_sleutel($b, $taxonomy);
    });
    return $terms;
}
add_filter('woocommerce_get_product_terms', 'dtw_mv_sorteer', 20, 4);
