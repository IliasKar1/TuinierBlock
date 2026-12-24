<?php
/**
 * Plugin Name: DTW Herkomst bij afrekenen (mu)
 * Description: Vraag "Hoe heb je ons gevonden?" bij het afrekenen (opdracht MM 20-12 en 23-12, besluit Ilias). Niet verplicht. Het antwoord komt als meta dtw_herkomst bij de bestelling en staat in het beheer onder het factuuradres. Geen cookies, niets naar derden. Op productie pas met het bestand dtw-herkomst.flag in mu-plugins.
 * Author: Daan (web-dev-agent)
 * Version: 0.1.1
 *
 * Overzicht (beheerders): GET /wp-json/dtw/v1/herkomst?dagen=90
 */

defined('ABSPATH') || exit;

function dtw_hk_aan() {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    return strpos($host, 'staging.') === 0 || file_exists(WPMU_PLUGIN_DIR . '/dtw-herkomst.flag');
}

function dtw_hk_keuzes() {
    return array(
        'instagram_facebook' => 'Instagram of Facebook',
        'google'             => 'Google',
        'via_iemand'         => 'Via iemand anders',
        'eerder_klant'       => 'Ik was al klant',
        'anders'             => 'Anders',
    );
}

/* Het veld, onder de bestelnotities. */
add_filter('woocommerce_checkout_fields', function ($velden) {
    if (defined('DOING_AJAX') || (isset($_GET['wc-ajax']) && $_GET['wc-ajax'] === 'checkout')) { dtw_hk_debug('velden-filter tijdens ' . (isset($_GET['wc-ajax']) ? sanitize_key($_GET['wc-ajax']) : 'ajax')); }
    if (!dtw_hk_aan()) {
        return $velden;
    }
    $velden['order']['dtw_herkomst'] = array(
        'type'     => 'select',
        'label'    => 'Hoe heb je ons gevonden?',
        'required' => false,
        'class'    => array('form-row-wide', 'dtw-herkomst'),
        'options'  => array('' => 'Kies (niet verplicht)') + dtw_hk_keuzes(),
        'priority' => 200,
    );
    return $velden;
}, 20);

/* Opslaan bij de bestelling. */
add_action('woocommerce_checkout_create_order', function ($order, $data) {
    if (!dtw_hk_aan()) {
        return;
    }
    dtw_hk_zet($order, $data);
}, 10, 2);

/* Vangnet: sommige afrekenroutes geven het veld niet door in $data; dan uit het formulier zelf. */
add_action('woocommerce_checkout_order_processed', function ($order_id, $data = array(), $order = null) {
    if (!dtw_hk_aan()) {
        return;
    }
    $order = $order instanceof WC_Order ? $order : wc_get_order($order_id);
    if ($order && !$order->get_meta('dtw_herkomst') && dtw_hk_zet($order, (array) $data)) {
        $order->save();
    }
}, 10, 3);

function dtw_hk_debug($regel) {
    if (strpos((string) wp_parse_url(home_url(), PHP_URL_HOST), 'staging.') !== 0) {
        return;
    }
    $l = (array) get_option('dtw_hk_debug', array());
    array_unshift($l, current_time('mysql') . ' ' . $regel);
    update_option('dtw_hk_debug', array_slice($l, 0, 30), false);
}

function dtw_hk_zet($order, $data) {
    dtw_hk_debug('zet order=' . ($order ? $order->get_id() : '-') . ' data=' . (isset($data['dtw_herkomst']) ? $data['dtw_herkomst'] : 'geen') . ' post=' . (isset($_POST['dtw_herkomst']) ? sanitize_key(wp_unslash($_POST['dtw_herkomst'])) : 'geen'));
    $ruw = isset($data['dtw_herkomst']) ? $data['dtw_herkomst'] : (isset($_POST['dtw_herkomst']) ? wp_unslash($_POST['dtw_herkomst']) : ''); // phpcs:ignore WordPress.Security.NonceVerification -- nonce is al gecontroleerd door WooCommerce
    $k = sanitize_key((string) $ruw);
    if ($k !== '' && isset(dtw_hk_keuzes()[$k])) {
        $order->update_meta_data('dtw_herkomst', $k);
        return true;
    }
    return false;
}

/* Tonen in het beheer. */
add_action('woocommerce_admin_order_data_after_billing_address', function ($order) {
    $k = $order->get_meta('dtw_herkomst');
    if (!$k) {
        return;
    }
    $keuzes = dtw_hk_keuzes();
    echo '<p><strong>Hoe gevonden:</strong> ' . esc_html(isset($keuzes[$k]) ? $keuzes[$k] : $k) . '</p>';
});

/* Telling per antwoord, met de herkomst van WooCommerce (Order Attribution) ernaast. */
add_action('rest_api_init', function () {
    register_rest_route('dtw/v1', '/herkomst', array(
        'methods'             => 'GET',
        'permission_callback' => function () { return current_user_can('manage_woocommerce'); },
        'callback'            => function (WP_REST_Request $req) {
            $dagen = max(1, min(365, (int) ($req->get_param('dagen') ?: 90)));
            $orders = wc_get_orders(array(
                'limit'        => 500,
                'date_created' => '>' . (time() - $dagen * DAY_IN_SECONDS),
                'status'       => array('wc-processing', 'wc-completed', 'wc-on-hold'),
            ));
            $telling = array();
            $regels = array();
            foreach ($orders as $o) {
                $k = $o->get_meta('dtw_herkomst') ?: '(geen antwoord)';
                $telling[$k] = isset($telling[$k]) ? $telling[$k] + 1 : 1;
                $regels[] = array('order' => $o->get_id(), 'datum' => $o->get_date_created() ? $o->get_date_created()->date('Y-m-d') : '',
                                  'antwoord' => $k, 'bron_woocommerce' => trim($o->get_meta('_wc_order_attribution_source_type') . ' ' . $o->get_meta('_wc_order_attribution_utm_source')));
            }
            return array('debug' => get_option('dtw_hk_debug'), 'aan' => dtw_hk_aan(), 'dagen' => $dagen, 'telling' => $telling, 'bestellingen' => $regels);
        },
    ));
});
