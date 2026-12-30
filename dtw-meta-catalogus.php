<?php
/**
 * Plugin Name: DTW Meta-catalogus (mu)
 * Description: Uitgeschakelde varianten (status niet "publish") gaan nooit naar de Meta-catalogus. Facebook for WooCommerce 3.6.2 controleert bij een variant alleen de status van het hoofdproduct; bij opslaan in het beheer of een voorraadwijziging kon een uitgeschakelde variant daardoor weer naar Meta. Het dagbestand neemt ze al niet mee. Aanleiding: Comet 6 cm-varianten 10683, 10684, 6016, 6020 (29-12-2026).
 * Author: Daan (web-dev-agent)
 * Version: 0.1.0
 *
 * Ja van Ilias in de chat van Daan, 30-12-2026 (prio-lijst punt 1).
 * Uitzetten: dit bestand verwijderen.
 */

defined('ABSPATH') || exit;

function dtw_mc_alleen_actieve_varianten($sync, $product) {
    if (!$sync || !is_object($product) || !method_exists($product, 'is_type')) {
        return $sync;
    }
    if ($product->is_type('variation') && $product->get_status() !== 'publish') {
        return false;
    }
    return $sync;
}
add_filter('wc_facebook_should_sync_product', 'dtw_mc_alleen_actieve_varianten', 10, 2);
