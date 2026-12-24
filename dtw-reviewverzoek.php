<?php
/**
 * Plugin Name: DTW Reviewverzoek (mu)
 * Description: Stuurt 7 dagen nadat een bestelling op Voltooid is gezet één mail met het verzoek om een review op Google (knop) of Trustpilot (link). Tekst: Sanne, B1 (seo/B1_reviewverzoek-mail-en-whatsapp.md). Iedereen met een voltooide bestelling krijgt hetzelfde verzoek: geen selectie op tevredenheid, geen beloning (EU-regels, ACM). Eén keer per bestelling, met een afmeldlink. Bestellingen ouder dan 60 dagen krijgen niets (eerdere kopers gaan via de communicatie-agent, B3). Op productie pas actief met het bestand dtw-reviewverzoek.flag in mu-plugins.
 * Author: Daan (web-dev-agent)
 * Version: 0.3.1
 *
 * Besluit eigenaar 13-12-2026: hij zet een bestelling op Voltooid op de dag van bezorging. Impactlijst MM 13-12, punt 4.
 * Voorbeeld bekijken (beheerders): GET /wp-json/dtw/v1/reviewverzoek?order=<id>   Logboek: GET /wp-json/dtw/v1/reviewverzoek-log
 * Uitzetten: de flag of dit bestand verwijderen. Al ingeplande mails gaan dan niet meer uit (de verzendfunctie controleert de flag).
 */

defined('ABSPATH') || exit;

const DTW_RV_DAGEN       = 7;
const DTW_RV_UUR         = 19;   // verzendtijd (tijdzone van de site), keuze Ilias 24-12-2026
const DTW_RV_MINUUT      = 30;
const DTW_RV_MAX_LEEFTIJD = 60;   // dagen tussen bestellen en Voltooid; daarboven geen mail
const DTW_RV_GOOGLE      = 'https://search.google.com/local/writereview?placeid=ChIJk3awriPRxUcRfGvHVnKw_6w';
const DTW_RV_TRUSTPILOT  = 'https://nl.trustpilot.com/evaluate/detuinierwinkel.nl';

function dtw_rv_aan() {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    return strpos($host, 'staging.') === 0 || file_exists(WPMU_PLUGIN_DIR . '/dtw-reviewverzoek.flag');
}

/* Dag 7 na Voltooid, om 19:30 (tijdzone van de site). */
function dtw_rv_tijdstip($basis) {
    $d = (new DateTimeImmutable('@' . (int) $basis))->setTimezone(wp_timezone());
    return $d->modify('+' . DTW_RV_DAGEN . ' days')->setTime(DTW_RV_UUR, DTW_RV_MINUUT)->getTimestamp();
}

function dtw_rv_log($regel) {
    $log = get_option('dtw_reviewverzoek_log', array());
    if (!is_array($log)) {
        $log = array();
    }
    array_unshift($log, array_merge(array('tijd' => current_time('mysql')), $regel));
    update_option('dtw_reviewverzoek_log', array_slice($log, 0, 60), false);
}

function dtw_rv_hash($email) {
    return hash('sha256', strtolower(trim((string) $email)));
}

function dtw_rv_afgemeld($email) {
    $lijst = get_option('dtw_reviewverzoek_afgemeld', array());
    return is_array($lijst) && in_array(dtw_rv_hash($email), $lijst, true);
}

function dtw_rv_token($order) {
    return substr(hash_hmac('sha256', $order->get_id() . '|' . strtolower($order->get_billing_email()), wp_salt('auth')), 0, 24);
}

/* ---------- inplannen bij Voltooid ---------- */
add_action('woocommerce_order_status_completed', function ($order_id) {
    if (!dtw_rv_aan()) {
        return;
    }
    $order = wc_get_order($order_id);
    if (!$order || $order->get_meta('_dtw_rv_gepland')) {
        return;
    }
    $besteld = $order->get_date_created();
    if ($besteld && (time() - $besteld->getTimestamp()) > DTW_RV_MAX_LEEFTIJD * DAY_IN_SECONDS) {
        dtw_rv_log(array('order' => $order_id, 'uitkomst' => 'niet ingepland: bestelling ouder dan ' . DTW_RV_MAX_LEEFTIJD . ' dagen'));
        return;
    }
    $wanneer = dtw_rv_tijdstip(time());
    if (function_exists('as_schedule_single_action')) {
        as_schedule_single_action($wanneer, 'dtw_reviewverzoek_stuur', array('order_id' => (int) $order_id), 'dtw');
    } else {
        wp_schedule_single_event($wanneer, 'dtw_reviewverzoek_stuur', array((int) $order_id));
    }
    $order->update_meta_data('_dtw_rv_gepland', gmdate('c', $wanneer));
    $order->save_meta_data();
    dtw_rv_log(array('order' => $order_id, 'uitkomst' => 'ingepland voor ' . wp_date('Y-m-d H:i', $wanneer)));
});

/* ---------- eenmalig: al ingeplande verzoeken naar 19:30 op dezelfde dag ---------- */
add_action('init', function () {
    $tijd = sprintf('%02d:%02d', DTW_RV_UUR, DTW_RV_MINUUT);
    if (get_option('dtw_rv_tijd') === $tijd || !function_exists('as_get_scheduled_actions') || !class_exists('ActionScheduler_Store')) {
        return;
    }
    /* Slot: add_option is een INSERT op een unieke naam, dus maar één verzoek tegelijk komt hier voorbij. */
    if (!add_option('dtw_rv_tijd_slot_' . str_replace(':', '', $tijd), current_time('mysql'), '', false)) {
        return;
    }
    update_option('dtw_rv_tijd', $tijd);
    $acties = as_get_scheduled_actions(array('hook' => 'dtw_reviewverzoek_stuur', 'status' => ActionScheduler_Store::STATUS_PENDING, 'per_page' => 200));
    foreach ($acties as $actie) {
        $args  = $actie->get_args();
        $datum = $actie->get_schedule()->get_date();
        if (!$datum || empty($args['order_id'])) {
            continue;
        }
        $nieuw = (new DateTimeImmutable('@' . $datum->getTimestamp()))->setTimezone(wp_timezone())->setTime(DTW_RV_UUR, DTW_RV_MINUUT)->getTimestamp();
        as_unschedule_action('dtw_reviewverzoek_stuur', $args, 'dtw');
        as_schedule_single_action($nieuw, 'dtw_reviewverzoek_stuur', $args, 'dtw');
        $order = wc_get_order((int) $args['order_id']);
        if ($order) {
            $order->update_meta_data('_dtw_rv_gepland', gmdate('c', $nieuw));
            $order->save_meta_data();
        }
        dtw_rv_log(array('order' => (int) $args['order_id'], 'uitkomst' => 'verzet naar ' . wp_date('Y-m-d H:i', $nieuw)));
    }
}, 20);

/* ---------- de mail ---------- */
function dtw_rv_product($order) {
    $beste = null;
    foreach ($order->get_items() as $item) {
        if (!$beste || (float) $item->get_total() > (float) $beste->get_total()) {
            $beste = $item;
        }
    }
    if (!$beste) {
        return 'bestelling';
    }
    $naam = trim(preg_replace('/\s*[-–,].*$/u', '', $beste->get_name()));
    return $naam !== '' ? $naam : 'bestelling';
}

/* Link via onze eigen doorverwijzing, zodat we zien wie klikt (alleen ordernummer in ons logboek; geen cookies, geen pixel). */
function dtw_rv_kliklink($order, $doel) {
    return add_query_arg(array('dtw_review_klik' => $doel, 'o' => $order->get_id(), 't' => dtw_rv_token($order)), home_url('/'));
}

/* Tekst: Sanne, B1 in de u-vorm (seo/B1_reviewverzoek-mail-u-vorm.md, 24-12-2026). Besluit eigenaar 18-12: klantmails in de u-vorm. */
function dtw_rv_html($order) {
    $naam = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
    $afmelden = add_query_arg(array('dtw_review_afmelden' => $order->get_id(), 't' => dtw_rv_token($order)), home_url('/'));
    $p = 'style="margin:0 0 14px;font-size:15px;line-height:1.55;color:#1A1A1A;"';
    $h  = '<div style="display:none;max-height:0;overflow:hidden;">Twee minuten van uw tijd helpen een volgende koper kiezen.</div>';
    $h .= '<p ' . $p . '>Beste ' . ($naam !== '' ? esc_html($naam) : 'klant') . ',</p>';
    $h .= '<p ' . $p . '>Ongeveer een week geleden bezorgden we uw ' . esc_html(dtw_rv_product($order)) . '. Misschien staat hij al, misschien ligt hij nog in de doos tot het voorjaar. Allebei prima.</p>';
    $h .= '<p ' . $p . '>Wilt u ons vertellen hoe het ging? Over het bestellen, de bezorging en het contact met ons. Positief of kritisch: elke eerlijke review helpt een volgende koper kiezen, en helpt ons beter te worden.</p>';
    $h .= '<p style="margin:22px 0;"><a href="' . esc_url(dtw_rv_kliklink($order, 'google')) . '" style="background:#1F3D2B;color:#ffffff;text-decoration:none;padding:13px 22px;border-radius:8px;font-weight:600;font-size:15px;display:inline-block;">Schrijf een review op Google</a></p>';
    $h .= '<p ' . $p . '>Liever Trustpilot? Dat kan <a href="' . esc_url(dtw_rv_kliklink($order, 'trustpilot')) . '">hier</a>.</p>';
    $h .= '<p ' . $p . '>Het kost een paar minuten. U krijgt er niets voor terug; zo blijven reviews eerlijk.</p>';
    $h .= '<p ' . $p . '>Ging er iets niet goed, of mist u een onderdeel? Laat het ons dan ook weten, zodat we het kunnen oplossen. Stuur een WhatsApp naar <a href="https://wa.me/31640501317">06-40501317</a> (elke dag van 9 tot 22 uur) of mail naar <a href="mailto:info@detuinierwinkel.nl">info@detuinierwinkel.nl</a>.</p>';
    $h .= '<p ' . $p . '>Met vriendelijke groet,<br>Team De Tuinierwinkel</p>';
    $h .= '<p style="margin:24px 0 0;font-size:12px;line-height:1.5;color:#6B6B6B;">U krijgt deze mail omdat u bij ons bestelde (bestelling ' . esc_html($order->get_order_number()) . '). We vragen het één keer. Liever geen mails meer van ons? <a href="' . esc_url($afmelden) . '" style="color:#6B6B6B;">Afmelden</a></p>';
    return $h;
}

function dtw_rv_stuur($order_id) {
    $order_id = (int) (is_array($order_id) ? ($order_id['order_id'] ?? 0) : $order_id);
    if (!dtw_rv_aan()) {
        return;
    }
    $order = wc_get_order($order_id);
    if (!$order) {
        return;
    }
    $email = $order->get_billing_email();
    $reden = '';
    if ($order->get_meta('_dtw_rv_verstuurd')) {
        $reden = 'al verstuurd';
    } elseif ($order->get_status() !== 'completed') {
        $reden = 'status is nu ' . $order->get_status();
    } elseif (!is_email($email)) {
        $reden = 'geen geldig mailadres';
    } elseif (dtw_rv_afgemeld($email)) {
        $reden = 'klant heeft zich afgemeld';
    }
    if ($reden) {
        dtw_rv_log(array('order' => $order_id, 'uitkomst' => 'niet verstuurd: ' . $reden));
        return;
    }
    $mailer = WC()->mailer();
    $html = $mailer->wrap_message('Hoe ging het met je bestelling?', dtw_rv_html($order));
    $ok = $mailer->send($email, 'Hoe ging het met je bestelling?', $html, array('Content-Type: text/html; charset=UTF-8'));
    $order->update_meta_data('_dtw_rv_verstuurd', current_time('mysql'));
    $order->save_meta_data();
    $order->add_order_note('Reviewverzoek verstuurd (7 dagen na Voltooid)' . ($ok ? '' : ' — de mailer meldde een fout'));
    dtw_rv_log(array('order' => $order_id, 'uitkomst' => $ok ? 'verstuurd' : 'mailer meldde een fout'));
}
add_action('dtw_reviewverzoek_stuur', 'dtw_rv_stuur');

/* ---------- klikteller: doorverwijzen naar Google of Trustpilot ---------- */
add_action('wp_loaded', function () {
    if (empty($_GET['dtw_review_klik'])) {
        return;
    }
    $doelen = array('google' => DTW_RV_GOOGLE, 'trustpilot' => DTW_RV_TRUSTPILOT);
    $doel = sanitize_key(wp_unslash($_GET['dtw_review_klik']));
    if (!isset($doelen[$doel])) {
        return;
    }
    $order = !empty($_GET['o']) ? wc_get_order((int) $_GET['o']) : null;
    if (strpos((string) wp_parse_url(home_url(), PHP_URL_HOST), 'staging.') === 0) { /* TIJDELIJK */
        header('X-DTW-Debug: order=' . ($order ? get_class($order) . ':' . $order->get_id() : 'geen') . ' mail=' . ($order ? strlen($order->get_billing_email()) : '-') . ' t_ok=' . ($order && hash_equals(dtw_rv_token($order), (string) wp_unslash($_GET['t'] ?? '')) ? 'ja' : 'nee') . ' verwacht=' . ($order ? substr(dtw_rv_token($order), 0, 4) : '-') . ' kreeg=' . substr((string) ($_GET['t'] ?? ''), 0, 4) . ' user=' . get_current_user_id());
    }
    if ($order && !empty($_GET['t']) && hash_equals(dtw_rv_token($order), (string) wp_unslash($_GET['t']))) {
        dtw_rv_log(array('order' => $order->get_id(), 'uitkomst' => 'klik ' . $doel));
    }
    nocache_headers();
    wp_redirect($doelen[$doel], 302, 'DTW reviewverzoek');
    exit;
}, 1); /* wp_loaded: pas dan kan WooCommerce bestellingen ophalen */

/* ---------- afmelden ---------- */
add_action('wp_loaded', function () {
    if (empty($_GET['dtw_review_afmelden']) || empty($_GET['t'])) {
        return;
    }
    $order = wc_get_order((int) $_GET['dtw_review_afmelden']);
    if (!$order || !hash_equals(dtw_rv_token($order), (string) $_GET['t'])) {
        wp_die('Deze afmeldlink klopt niet. Stuur ons een mail aan info@detuinierwinkel.nl, dan regelen we het.', 'Afmelden', array('response' => 400));
    }
    $lijst = get_option('dtw_reviewverzoek_afgemeld', array());
    $lijst = is_array($lijst) ? $lijst : array();
    $h = dtw_rv_hash($order->get_billing_email());
    if (!in_array($h, $lijst, true)) {
        $lijst[] = $h;
        update_option('dtw_reviewverzoek_afgemeld', $lijst, false);
    }
    dtw_rv_log(array('order' => $order->get_id(), 'uitkomst' => 'afgemeld'));
    wp_die('Je bent afgemeld. Je krijgt van ons geen reviewverzoek meer. Vragen? Stuur een WhatsApp naar 06-40501317.', 'Afgemeld', array('response' => 200));
}, 5);

/* ---------- voorbeeld en logboek (alleen beheerders) ---------- */
add_action('rest_api_init', function () {
    register_rest_route('dtw/v1', '/reviewverzoek', array(
        'methods'             => 'GET',
        'permission_callback' => function () { return current_user_can('manage_woocommerce'); },
        'callback'            => function (WP_REST_Request $req) {
            $order = wc_get_order((int) $req->get_param('order'));
            if (!$order) {
                return new WP_REST_Response(array('fout' => 'bestelling niet gevonden'), 404);
            }
            return array('aan' => dtw_rv_aan(), 'order' => $order->get_id(), 'product' => dtw_rv_product($order),
                         'onderwerp' => 'Hoe ging het met je bestelling?', 'html' => dtw_rv_html($order));
        },
    ));
    /* Alleen op de testsite: de verzending nu uitvoeren voor een bestelling (de mailslot houdt mail naar klanten tegen). */
    register_rest_route('dtw/v1', '/reviewverzoek-test', array(
        'methods'             => 'POST',
        'permission_callback' => function () {
            return current_user_can('manage_woocommerce') && strpos((string) wp_parse_url(home_url(), PHP_URL_HOST), 'staging.') === 0;
        },
        'callback'            => function (WP_REST_Request $req) {
            $id = (int) $req->get_param('order');
            if ($req->get_param('opnieuw')) {
                $o = wc_get_order($id);
                if ($o) { $o->delete_meta_data('_dtw_rv_verstuurd'); $o->save_meta_data(); }
            }
            dtw_rv_stuur($id);
            $log = get_option('dtw_reviewverzoek_log', array());
            return array('laatste' => is_array($log) ? array_slice($log, 0, 3) : array(), 'mailslot' => array_slice((array) get_option('dtw_mailslot_log', array()), 0, 2));
        },
    ));
    register_rest_route('dtw/v1', '/reviewverzoek-log', array(
        'methods'             => 'GET',
        'permission_callback' => function () { return current_user_can('manage_woocommerce'); },
        'callback'            => function () {
            return array('aan' => dtw_rv_aan(), 'log' => get_option('dtw_reviewverzoek_log', array()),
                         'afgemeld' => count((array) get_option('dtw_reviewverzoek_afgemeld', array())));
        },
    ));
});
