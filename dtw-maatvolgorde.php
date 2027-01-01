<?php
/**
 * Plugin Name: DTW Maatvolgorde (mu)
 * Description: De maatlijst van Fundering tuinkas (eigenschap Maat, pa_groote) volgt de termvolgorde (900, 1300, ... 11500). wp_get_post_terms sorteert op naam, ook als de eigenschap op "aangepaste volgorde" staat; Variation Swatches toont die lijst. Dit filter sorteert op de termvolgorde (term meta "order_pa_groote", zoals de REST-koppeling die opslaat; anders "order").
 * Author: Daan (web-dev-agent)
 * Version: 0.2.0
 *
 * Ja van Ilias in de chat van Daan, 30-12-2026 (prio-lijst punt 8).
 * 0.2.0 (doorlichting ronde 2, B3): op de productpagina staat bij elke maat voor welke kassen het frame is (stamgegevens 2027, kolom 116), en keuzes die niet bestaan (Orion in groen) worden grijs. Uitzetten: dit bestand verwijderen.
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

/* B3: label per maat met de kassen waarvoor het frame is (stamgegevens 2027, kolom 116). Alleen op de productpagina, niet in winkelwagen, feed of beheer. */
function dtw_mv_labels() {
    return array(
        '900' => 'Ida 900', '1300' => 'Ida 1300', '2500' => 'Venus/Comet 2500', '3300' => 'Ida 3300',
        '3800' => 'Venus/Comet 3800', 'orion-3800' => 'Orion 3800', '5000' => 'Venus/Comet/Diana 5000', 'orion-5000' => 'Orion 5000',
        'ida-5200' => 'Ida 5200', '6200' => 'Venus/Comet 6200', 'ida-6500' => 'Ida 6500', '6700' => 'Diana/Jupiter/Meridian/Uranus 6700',
        'ida-7800' => 'Ida 7800', '8300' => 'Diana/Meridian 8300', '9900' => 'Diana/Jupiter/Meridian/Uranus 9900', '11500' => 'Diana/Jupiter/Meridian/Uranus 11500',
    );
}
function dtw_mv_label_hier() {
    return !is_admin() && !wp_doing_cron() && !(defined('REST_REQUEST') && REST_REQUEST) && function_exists('is_product') && is_product();
}
function dtw_mv_label_termen($terms, $product_id, $taxonomy, $args) {
    if ($taxonomy !== 'pa_groote' || !is_array($terms) || !dtw_mv_label_hier()) {
        return $terms;
    }
    $labels = dtw_mv_labels();
    foreach ($terms as $i => $t) {
        if (is_object($t) && isset($labels[$t->slug])) {
            $kopie = clone $t;
            $kopie->name = $labels[$t->slug];
            $terms[$i] = $kopie;
        }
    }
    return $terms;
}
add_filter('woocommerce_get_product_terms', 'dtw_mv_label_termen', 30, 4);
function dtw_mv_label_optie($naam, $term = null, $attribute = null, $product = null) {
    if (is_object($term) && isset($term->taxonomy) && $term->taxonomy === 'pa_groote' && dtw_mv_label_hier()) {
        $labels = dtw_mv_labels();
        if (isset($labels[$term->slug])) {
            return $labels[$term->slug];
        }
    }
    return $naam;
}
add_filter('woocommerce_variation_option_name', 'dtw_mv_label_optie', 20, 4);

/* B3: alle varianten direct in de pagina, zodat keuzes die niet bestaan (Orion 3800/5000 in groen) grijs worden. */
function dtw_mv_drempel($aantal, $product = null) {
    if (is_object($product) && method_exists($product, 'get_attributes')) {
        $attr = $product->get_attributes();
        if (isset($attr['pa_groote'])) {
            return max((int) $aantal, 200);
        }
    }
    return $aantal;
}
add_filter('woocommerce_ajax_variation_threshold', 'dtw_mv_drempel', 20, 2);
