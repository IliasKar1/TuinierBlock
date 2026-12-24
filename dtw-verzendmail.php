<?php
/**
 * Plugin Name: DTW verzendmail (status Verzonden + bezorgdag)
 * Description: Eigen bestelstatus "Verzonden" met in de bestelling een veld voor de bezorgdag en twee vinkjes (fabrikant levert rechtstreeks, montage). Zodra een bestelling op Verzonden staat én een bezorgdag heeft, gaat er één keer een mail naar de klant in de u-vorm, tekst Sanne versie 4 (24-12-2026). Zonder bezorgdag gaat er geen mail; dan komt er een notitie bij de bestelling. Besluit eigenaar 24-12 (03:28 en 11:35, via MM). Testsite altijd aan; productie alleen met het schakelbestand dtw-verzendmail.flag.
 * Version: 0.1.1
 * Author: Daan (web-dev)
 */

if (!defined('ABSPATH')) {
    exit;
}

function dtw_vzm_aan() {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    return strpos($host, 'staging.') === 0 || file_exists(WPMU_PLUGIN_DIR . '/dtw-verzendmail.flag');
}

if (!dtw_vzm_aan()) {
    return;
}

define('DTW_VZM_FOREST', '#1f3d2b');
define('DTW_VZM_MUSTARD', '#d9a441');
define('DTW_VZM_CREAM', '#f4efe2');
define('DTW_VZM_INK', '#1a1a1a');

/* ---------- status Verzonden ---------- */
add_action('init', function () {
    register_post_status('wc-verzonden', array(
        'label'                     => 'Verzonden',
        'public'                    => false,
        'exclude_from_search'       => false,
        'show_in_admin_all_list'    => true,
        'show_in_admin_status_list' => true,
        /* translators: %s: aantal */
        'label_count'               => _n_noop('Verzonden <span class="count">(%s)</span>', 'Verzonden <span class="count">(%s)</span>'),
    ));
});

add_filter('wc_order_statuses', function ($statussen) {
    $uit = array();
    $na = isset($statussen['wc-leverancier']) ? 'wc-leverancier' : 'wc-processing';
    foreach ($statussen as $sleutel => $label) {
        $uit[$sleutel] = $label;
        if ($sleutel === $na) {
            $uit['wc-verzonden'] = 'Verzonden';
        }
    }
    if (!isset($uit['wc-verzonden'])) {
        $uit['wc-verzonden'] = 'Verzonden';
    }
    return $uit;
});

/* Verzonden telt als lopende, betaalde bestelling (net als In behandeling). */
add_filter('woocommerce_order_is_paid_statuses', function ($s) {
    $s[] = 'verzonden';
    return $s;
});

/* ---------- velden in de bestelling (beheer) ---------- */
function dtw_vzm_montage_geraden($order) {
    foreach ($order->get_items() as $item) {
        $tekst = $item->get_name();
        foreach ($item->get_meta_data() as $m) {
            $tekst .= ' ' . (is_scalar($m->value) ? $m->value : '');
        }
        if (stripos($tekst, 'montage') !== false) {
            return true;
        }
    }
    return false;
}

add_action('woocommerce_admin_order_data_after_shipping_address', function ($order) {
    if (!$order instanceof WC_Order) {
        return;
    }
    $dag = (string) $order->get_meta('_dtw_bezorgdag');
    $fab = $order->get_meta('_dtw_fabrikant_levert') === 'ja';
    $mon = $order->get_meta('_dtw_montage');
    $mon = $mon === '' ? dtw_vzm_montage_geraden($order) : $mon === 'ja';
    $verstuurd = (string) $order->get_meta('_dtw_verzendmail_verstuurd');
    echo '<div style="clear:both;padding-top:12px;"><h3>Verzending</h3>';
    echo '<p class="form-field form-field-wide"><label for="dtw_bezorgdag">Bezorgdag (komt in de verzendmail)</label>'
        . '<input type="date" id="dtw_bezorgdag" name="dtw_bezorgdag" value="' . esc_attr($dag) . '" style="width:100%;"></p>';
    echo '<p class="form-field form-field-wide"><label><input type="checkbox" name="dtw_fabrikant_levert" value="ja"' . checked($fab, true, false) . '> De fabrikant levert rechtstreeks</label></p>';
    echo '<p class="form-field form-field-wide"><label><input type="checkbox" name="dtw_montage" value="ja"' . checked($mon, true, false) . '> Montage door onze monteur</label></p>';
    if ($verstuurd !== '') {
        echo '<p style="color:#1f7a3a;">Verzendmail verstuurd op ' . esc_html($verstuurd) . '.</p>';
    } else {
        echo '<p style="color:#555;">De verzendmail gaat vanzelf zodra de status <strong>Verzonden</strong> is en de bezorgdag is ingevuld.</p>';
    }
    echo '</div>';
});

/* Eerst de velden bewaren (prioriteit 30), daarna slaat WooCommerce de status op (40). */
add_action('woocommerce_process_shop_order_meta', function ($order_id) {
    $order = wc_get_order($order_id);
    if (!$order || !isset($_POST['dtw_bezorgdag'])) {
        return;
    }
    $dag = sanitize_text_field(wp_unslash($_POST['dtw_bezorgdag']));
    if ($dag !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dag)) {
        $dag = '';
    }
    $order->update_meta_data('_dtw_bezorgdag', $dag);
    $order->update_meta_data('_dtw_fabrikant_levert', isset($_POST['dtw_fabrikant_levert']) ? 'ja' : 'nee');
    $order->update_meta_data('_dtw_montage', isset($_POST['dtw_montage']) ? 'ja' : 'nee');
    $order->save_meta_data();
}, 30);

/* Na het opslaan: staat hij al op Verzonden en is de bezorgdag er nu pas, dan alsnog versturen. */
add_action('woocommerce_process_shop_order_meta', function ($order_id) {
    $order = wc_get_order($order_id);
    if ($order) {
        dtw_vzm_stuur($order);
    }
}, 60);

/* Ook als de bezorgdag op een andere manier wordt opgeslagen (koppeling, bulk): na elke opslag nakijken. */
add_action('woocommerce_update_order', function ($order_id, $order = null) {
    $order = $order instanceof WC_Order ? $order : wc_get_order($order_id);
    if ($order && $order->get_status() === 'verzonden') {
        dtw_vzm_stuur($order);
    }
}, 20, 2);

add_action('woocommerce_order_status_verzonden', function ($order_id, $order = null) {
    $order = $order instanceof WC_Order ? $order : wc_get_order($order_id);
    if ($order) {
        dtw_vzm_stuur($order);
    }
}, 20, 2);

/* ---------- de mail ---------- */
function dtw_vzm_dag_voluit($ymd) {
    $t = strtotime($ymd . ' 12:00:00');
    if (!$t) {
        return '';
    }
    $dagen = array('zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag');
    $maanden = array(1 => 'januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december');
    return $dagen[(int) gmdate('w', $t)] . ' ' . (int) gmdate('j', $t) . ' ' . $maanden[(int) gmdate('n', $t)];
}

function dtw_vzm_p($tekst) {
    return '<p style="margin:0 0 14px;font-size:15px;line-height:1.55;color:' . DTW_VZM_INK . ';">' . $tekst . '</p>';
}

function dtw_vzm_onderwerp($order, $dag) {
    return 'Uw bestelling is onderweg, verwachte bezorging ' . dtw_vzm_dag_voluit($dag);
}

function dtw_vzm_inhoud($order, $dag, $fabrikant, $montage) {
    $a = 'style="color:' . DTW_VZM_FOREST . ';"';
    $naam = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
    $nr = esc_html($order->get_order_number());
    $h  = '<div style="display:none;max-height:0;overflow:hidden;">Bestelling ' . $nr . ': zo bereidt u de bezorging voor.</div>';
    $h .= dtw_vzm_p('Beste ' . ($naam !== '' ? esc_html($naam) : 'klant') . ',');
    $h .= dtw_vzm_p('Goed nieuws: uw bestelling ' . $nr . ' is onderweg. We verwachten hem te bezorgen op <strong>' . esc_html(dtw_vzm_dag_voluit($dag)) . '</strong>. Op de bezorgdag zelf hoort u in welk tijdvak de bezorging komt.');
    $lijst = '';
    foreach ($order->get_items() as $item) {
        $lijst .= '<li style="margin:0 0 4px;">' . (int) $item->get_quantity() . ' × ' . esc_html($item->get_name()) . '</li>';
    }
    $h .= dtw_vzm_p('<strong>Wat u krijgt:</strong>');
    $h .= '<ul style="margin:-8px 0 14px;padding-left:18px;font-size:15px;line-height:1.55;color:' . DTW_VZM_INK . ';">' . $lijst . '</ul>';
    $li = 'style="margin:0 0 8px;"';
    $h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:4px 0 18px;"><tr><td style="background:' . DTW_VZM_CREAM . ';border-left:4px solid ' . DTW_VZM_MUSTARD . ';padding:14px 18px;font-size:15px;line-height:1.5;color:' . DTW_VZM_INK . ';">'
        . '<strong>Zo gaat de bezorging soepel:</strong><ul style="margin:8px 0 0;padding-left:18px;">'
        . '<li ' . $li . '>Er moet bij de bezorging iemand thuis zijn om de bestelling aan te nemen.</li>'
        . '<li ' . $li . '>Een kas komt in een paar lange, zware dozen. Maak alvast een droge plek vrij waar ze kunnen liggen tot u gaat bouwen.</li>'
        . '<li style="margin:0;">Kijk bij aflevering of de dozen heel zijn. Ziet u schade, maak dan een foto en stuur die binnen 14 dagen na bezorging via WhatsApp naar <a href="https://wa.me/31640501317" ' . $a . '>06-40501317</a>. Beschadigde onderdelen door transport vervangen we gratis.</li>'
        . '</ul></td></tr></table>';
    if ($fabrikant) {
        $h .= dtw_vzm_p('<strong>Wie bezorgt:</strong> uw kas komt rechtstreeks van de fabrikant bij u thuis. De fabrikant en de vervoerder nemen zelf geen contact met u op. Alles over de bezorging loopt via ons.');
    }
    if ($montage) {
        $h .= dtw_vzm_p('<strong>Montage:</strong> wij nemen contact met u op om de afspraak met de monteur te maken.');
    }
    if ($order->get_payment_method() === 'cod') {
        $h .= dtw_vzm_p('<strong>Betalen:</strong> u betaalt na ontvangst: met pin of contant bij de bezorger, via een betaalverzoek of per overschrijving binnen 14 dagen.');
    }
    $h .= dtw_vzm_p('<strong>Komt de bezorgdag u niet uit, of hoort u niets?</strong><br>Stuur een WhatsApp naar <a href="https://wa.me/31640501317" ' . $a . '>06-40501317</a> (elke dag van 9 tot 22 uur) of mail naar <a href="mailto:info@detuinierwinkel.nl" ' . $a . '>info@detuinierwinkel.nl</a>, met uw bestelnummer erbij. We reageren binnen één werkdag.');
    $h .= dtw_vzm_p('Met vriendelijke groet,<br><strong style="color:' . DTW_VZM_FOREST . ';">Team De Tuinierwinkel</strong>');
    return $h;
}

function dtw_vzm_mail($order) {
    $dag = (string) $order->get_meta('_dtw_bezorgdag');
    $fab = $order->get_meta('_dtw_fabrikant_levert') === 'ja';
    $mon = $order->get_meta('_dtw_montage');
    $mon = $mon === '' ? dtw_vzm_montage_geraden($order) : $mon === 'ja';
    $mailer = WC()->mailer();
    return array(
        'onderwerp' => dtw_vzm_onderwerp($order, $dag),
        'html'      => $mailer->wrap_message('Uw bestelling is onderweg', dtw_vzm_inhoud($order, $dag, $fab, $mon)),
    );
}

function dtw_vzm_stuur($order) {
    if ($order->get_status() !== 'verzonden' || $order->get_meta('_dtw_verzendmail_verstuurd') !== '') {
        return;
    }
    if ((string) $order->get_meta('_dtw_bezorgdag') === '') {
        if ($order->get_meta('_dtw_vzm_zonder_dag') === '') {
            $order->update_meta_data('_dtw_vzm_zonder_dag', '1');
            $order->save_meta_data();
            $order->add_order_note('Verzendmail nog niet verstuurd: vul de bezorgdag in (blok Verzending) en sla de bestelling op.');
        }
        return;
    }
    $aan = $order->get_billing_email();
    if (!is_email($aan)) {
        $order->add_order_note('Verzendmail niet verstuurd: geen geldig e-mailadres.');
        return;
    }
    /* Eerst markeren, zodat een tweede haak in dezelfde opslag niet nog een keer verstuurt. */
    $order->update_meta_data('_dtw_verzendmail_verstuurd', current_time('d-m-Y H:i'));
    $order->save_meta_data();
    $m = dtw_vzm_mail($order);
    $ok = WC()->mailer()->send($aan, $m['onderwerp'], $m['html']);
    if ($ok) {
        $order->add_order_note('Verzendmail verstuurd (bezorgdag ' . dtw_vzm_dag_voluit($order->get_meta('_dtw_bezorgdag')) . ').');
    } else {
        $order->delete_meta_data('_dtw_verzendmail_verstuurd');
        $order->save_meta_data();
        $order->add_order_note('Verzendmail kon niet worden verstuurd. Zet de status opnieuw op Verzonden om het nog eens te proberen.');
    }
}

/* ---------- voorbeeld op de testsite (niets versturen) ---------- */
add_action('rest_api_init', function () {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    if (strpos($host, 'staging.') !== 0) {
        return;
    }
    /* GET /wp-json/dtw/v1/verzendmailvoorbeeld?order=<id>&dag=2027-01-06&fabrikant=1&montage=1 */
    register_rest_route('dtw/v1', '/verzendmailvoorbeeld', array(
        'methods' => 'GET',
        'permission_callback' => function () { return current_user_can('manage_woocommerce'); },
        'callback' => function (WP_REST_Request $req) {
            $order = wc_get_order((int) $req->get_param('order'));
            if (!$order) {
                return new WP_REST_Response(array('fout' => 'bestelling niet gevonden'), 404);
            }
            $dag = (string) ($req->get_param('dag') ?: gmdate('Y-m-d', time() + 3 * DAY_IN_SECONDS));
            $mailer = WC()->mailer();
            $html = $mailer->wrap_message('Uw bestelling is onderweg', dtw_vzm_inhoud($order, $dag, (bool) $req->get_param('fabrikant'), (bool) $req->get_param('montage')));
            $e = new WC_Email();
            return array('onderwerp' => dtw_vzm_onderwerp($order, $dag), 'html' => apply_filters('woocommerce_mail_content', $e->style_inline($html)));
        },
    ));
});
