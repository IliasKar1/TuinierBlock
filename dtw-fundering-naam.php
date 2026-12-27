<?php
/**
 * Plugin Name: DTW Funderingsframe-naam (mu)
 * Description: Toont in de winkelwagen, de kassa, de bestelling en de bevestigingsmail "Funderingsframe: ..." in plaats van "Fundering: Exclusief/Inclusief fundering". Alleen de weergave verandert; de varianten, waarden, prijzen en de productfeed blijven gelijk. Op productie pas actief als het bestand dtw-fundering-naam.flag in mu-plugins staat.
 * Author: Daan (web-dev-agent)
 * Version: 0.1.1
 *
 * Namen: Sanne (copywriter) 23-11-2026; opdracht marketing-manager 28-11 (prioriteit 3), deadline 30-11.
 *   Frame zit in de doos (Hera, Apollo, Olymp, Planet, Playa, Sirius, Triton) + exclusief  -> inbegrepen
 *   Geen los frame (Fortuna, Zeus Comfort) + exclusief                                    -> niet nodig, bodemprofiel ingebouwd
 *   Overige modellen + exclusief                                                          -> niet meebesteld
 *   Inclusief funderingsframe 6 cm / 12,5 cm                                              -> meebesteld, 6 cm / 12,5 cm
 *   Inclusief fundering (hoogte niet vastgelegd)                                          -> meebesteld
 * Uitzetten: het bestand dtw-fundering-naam.flag verwijderen (productie), of dit bestand verwijderen of hernoemen.
 */

defined('ABSPATH') || exit;

const DTW_FN_LABEL = 'Funderingsframe';

/** Testsite: altijd aan. Productie: pas met het bestand dtw-fundering-naam.flag. */
function dtw_fn_aan() {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    if (strpos($host, 'staging.') === 0) {
        return true;
    }
    return file_exists(WPMU_PLUGIN_DIR . '/dtw-fundering-naam.flag');
}

/** Nieuwe waarde bij een funderingswaarde (slug of naam) en de naam van het hoofdproduct; null = niet aanraken. */
function dtw_fn_waarde($waarde, $productnaam) {
    $slug = sanitize_title((string) $waarde);
    switch ($slug) {
        case 'inclusief-funderingsframe-6-cm':
            return 'meebesteld, 6 cm';
        case 'inclusief-fundering-125-cm':
        case 'inclusief-funderingsframe-125-cm':
            return 'meebesteld, 12,5 cm';
        case 'inclusief-fundering':
            return 'meebesteld';
        case 'exclusief-fundering':
            $naam = (string) $productnaam;
            if (preg_match('/\b(Hera|Apollo|Olymp|Planet|Playa|Sirius|Triton)\b/i', $naam)) {
                return 'inbegrepen';
            }
            if (preg_match('/\b(Fortuna|Zeus)\b/i', $naam)) {
                return 'niet nodig, bodemprofiel ingebouwd';
            }
            return 'niet meebesteld';
    }
    return null;
}

/** Is dit het kenmerk Fundering? (sleutel pa_fundering of het label daarvan) */
function dtw_fn_is_fundering($sleutel) {
    $sleutel = (string) $sleutel;
    if ($sleutel === 'pa_fundering' || $sleutel === 'attribute_pa_fundering') {
        return true;
    }
    $label = function_exists('wc_attribute_label') ? wc_attribute_label('pa_fundering') : 'Fundering';
    return strcasecmp(wp_strip_all_tags($sleutel), $label) === 0;
}

/** Winkelwagen, kassa en de blokken (Store API). */
add_filter('woocommerce_get_item_data', function ($item_data, $cart_item) {
    if (!dtw_fn_aan() || !is_array($item_data)) {
        return $item_data;
    }
    $productnaam = get_the_title((int) ($cart_item['product_id'] ?? 0));
    $slug = $cart_item['variation']['attribute_pa_fundering'] ?? '';
    foreach ($item_data as $i => $rij) {
        if (!isset($rij['key']) || !dtw_fn_is_fundering($rij['key'])) {
            continue;
        }
        $nieuw = dtw_fn_waarde($slug !== '' ? $slug : ($rij['value'] ?? ''), $productnaam);
        if ($nieuw === null) {
            continue;
        }
        $item_data[$i]['key'] = DTW_FN_LABEL;
        $item_data[$i]['value'] = $nieuw;
        if (isset($item_data[$i]['display'])) {
            $item_data[$i]['display'] = $nieuw;
        }
    }
    return $item_data;
}, 20, 2);

/** Bestelling: bedankpagina, Mijn account, beheer en de mails. */
add_filter('woocommerce_order_item_get_formatted_meta_data', function ($formatted, $item) {
    if (!dtw_fn_aan() || !is_array($formatted) || !is_object($item) || !method_exists($item, 'get_product_id')) {
        return $formatted;
    }
    $productnaam = get_the_title((int) $item->get_product_id());
    if ($productnaam === '') {
        $productnaam = (string) $item->get_name();
    }
    foreach ($formatted as $id => $meta) {
        if (!is_object($meta) || !isset($meta->key) || !dtw_fn_is_fundering($meta->key)) {
            continue;
        }
        $nieuw = dtw_fn_waarde($meta->value, $productnaam);
        if ($nieuw === null) {
            continue;
        }
        $formatted[$id]->display_key = DTW_FN_LABEL;
        $formatted[$id]->display_value = wpautop(esc_html($nieuw));
    }
    return $formatted;
}, 20, 2);

/**
 * Maatlijst van Fundering tuinkas (pa_groote) oplopend, volgens de termvolgorde 1..16 (opdracht MM 24-12 punt 6).
 * Deze WooCommerce sorteert de keuzelijst niet op de termvolgorde; daarom hier zelf op de termmeta "order".
 */
add_filter('woocommerce_get_product_terms', function ($terms, $product_id, $taxonomy, $args) {
    if ($taxonomy !== 'pa_groote' || !dtw_fn_aan() || !is_array($terms) || count($terms) < 2) {
        return $terms;
    }
    $sleutel = function ($t) {
        $id = is_object($t) ? (int) $t->term_id : (int) $t;
        return $id ? (int) get_term_meta($id, 'order', true) : 0;
    };
    if (!is_object(reset($terms)) && !is_numeric(reset($terms))) {
        return $terms; // namen of slugs: niets aan doen
    }
    usort($terms, function ($a, $b) use ($sleutel) { return $sleutel($a) <=> $sleutel($b); });
    return $terms;
}, 20, 4);

