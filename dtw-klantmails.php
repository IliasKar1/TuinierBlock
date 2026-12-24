<?php
/**
 * Plugin Name: DTW klantmails (u-vorm)
 * Description: Mail "bestelling voltooid" in de u-vorm met de tekst van Sanne (24-12-2026): onderwerp, kop, opening met controlelijst, opbouwblok voor de Ida 900 en Ida 3300 (film en handleiding) en een afsluiting met WhatsApp. Voettekst van alle mails met WhatsApp. Besluit eigenaar 18-12: klantmails in de u-vorm. Testsite altijd aan; productie alleen met het schakelbestand dtw-klantmails.flag.
 * Version: 0.1.3
 * Author: Daan (web-dev)
 */

if (!defined('ABSPATH')) {
    exit;
}

function dtw_kmail_aan() {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    return strpos($host, 'staging.') === 0 || file_exists(WPMU_PLUGIN_DIR . '/dtw-klantmails.flag');
}

if (!dtw_kmail_aan()) {
    return;
}

define('DTW_KMAIL_FOREST', '#1f3d2b');
define('DTW_KMAIL_MUSTARD', '#d9a441');
define('DTW_KMAIL_CREAM', '#f4efe2');
define('DTW_KMAIL_INK', '#1a1a1a');

/* Welke mail wordt nu opgebouwd (gezet in de kop van de mail). */
$GLOBALS['dtw_kmail_mail'] = null;
add_action('woocommerce_email_header', function ($kop, $email = null) {
    $GLOBALS['dtw_kmail_mail'] = ($email && isset($email->id)) ? $email->id : null;
}, 1, 2);
add_action('woocommerce_email_footer', function () {
    $GLOBALS['dtw_kmail_mail'] = null;
}, 99);

/* ---------- onderwerp en kop ---------- */
add_filter('woocommerce_email_subject_customer_completed_order', function ($onderwerp, $order) {
    return $order ? 'Uw bestelling ' . $order->get_order_number() . ' is bezorgd: zo gaat u verder' : $onderwerp;
}, 20, 2);
add_filter('woocommerce_email_heading_customer_completed_order', function () {
    return 'Uw bestelling is bezorgd';
}, 20);

/* ---------- standaardzinnen vervangen door merktekens ---------- */
add_filter('gettext', function ($vertaald, $tekst, $domein) {
    if ($domein !== 'woocommerce' || $GLOBALS['dtw_kmail_mail'] !== 'customer_completed_order') {
        return $vertaald;
    }
    if ($tekst === 'We have finished processing your order.') {
        return '[[DTW_KMAIL_OPENING]]';
    }
    if ($tekst === 'Hi %s,' || $tekst === 'Hi,') {
        return '[[DTW_KMAIL_WEG]]';
    }
    return $vertaald;
}, 20, 3);

/* ---------- afsluiting (in plaats van "Bedankt dat je bij ons winkelt.") ---------- */
add_filter('woocommerce_email_additional_content_customer_completed_order', function () {
    return '[[DTW_KMAIL_AFSLUITING]]';
}, 20);

function dtw_kmail_p($tekst, $extra = '') {
    return '<p style="margin:0 0 14px;font-size:15px;line-height:1.55;color:' . DTW_KMAIL_INK . ';' . $extra . '">' . $tekst . '</p>';
}

function dtw_kmail_kader($binnen) {
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:4px 0 18px;"><tr><td style="background:' . DTW_KMAIL_CREAM . ';border-left:4px solid ' . DTW_KMAIL_MUSTARD . ';padding:14px 18px;font-size:15px;line-height:1.5;color:' . DTW_KMAIL_INK . ';">' . $binnen . '</td></tr></table>';
}

function dtw_kmail_knop($tekst, $url) {
    return '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:4px 0 12px;"><tr><td style="background:' . DTW_KMAIL_FOREST . ';border-radius:6px;"><a href="' . esc_url($url) . '" style="display:inline-block;padding:12px 22px;font-size:15px;font-weight:700;color:#ffffff;text-decoration:none;">' . esc_html($tekst) . '</a></td></tr></table>';
}

/* Opbouwblok per model (Sanne 24-12, blok 3). Alleen modellen met film en handleiding. */
function dtw_kmail_modellen() {
    return array(
        'Ida 900' => array(
            'pagina' => '/muurkas-ida-900/#montage',
            'pdf'    => '/wp-content/uploads/2026/12/vitavia-ida-900-handleiding.pdf',
            'tips'   => array('Plan een middag met z\'n tweeën.', 'De Ida 900 komt tegen een stevige muur. Pluggen van 6 mm, schroeven en een boor zitten er niet bij. Leg die alvast klaar.', 'Zorg dat de ondergrond haaks en waterpas is.'),
        ),
        'Ida 3300' => array(
            'pagina' => '/muurkas-ida-3300/#montage',
            'pdf'    => '/wp-content/uploads/2026/12/vitavia-ida-3300-handleiding.pdf',
            'tips'   => array('Plan een dag met z\'n tweeën.', 'De Ida 3300 komt tegen een stevige muur. Pluggen en schroeven voor de muur zitten er niet bij. Leg die alvast klaar.', 'Zorg dat de ondergrond haaks en waterpas is.'),
        ),
    );
}

function dtw_kmail_modellen_in($order) {
    $gevonden = array();
    foreach ($order->get_items() as $item) {
        $naam = $item->get_name();
        foreach (array_keys(dtw_kmail_modellen()) as $model) {
            if (preg_match('/\b' . preg_quote($model, '/') . '\b/i', $naam)) {
                $gevonden[$model] = true;
            }
        }
    }
    return array_keys($gevonden);
}

function dtw_kmail_opening($order) {
    $naam = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
    $nr = esc_html($order->get_order_number());
    $h  = '<div style="display:none;max-height:0;overflow:hidden;">Kijk eerst even of alles compleet en heel is.</div>';
    $h .= dtw_kmail_p('Beste ' . ($naam !== '' ? esc_html($naam) : 'klant') . ',');
    $h .= dtw_kmail_p('Uw bestelling ' . $nr . ' is bezorgd. Fijn dat u bij ons hebt besteld. Voor u aan de slag gaat, nog even dit:');
    $li = 'style="margin:0 0 8px;"';
    $h .= dtw_kmail_kader('<ul style="margin:0;padding-left:18px;">'
        . '<li ' . $li . '><strong>Kijk of alles er is en heel is.</strong> Gaat u pas later bouwen? Pak de dozen toch nu al uit, dan weet u het op tijd.</li>'
        . '<li ' . $li . '><strong>Bewaar de dozen en het verpakkingsmateriaal</strong> tot u zeker weet dat alles compleet en heel is.</li>'
        . '<li style="margin:0;"><strong>Mist er iets of is er iets beschadigd?</strong> Maak een foto en stuur die binnen 14 dagen na bezorging, met uw bestelnummer, via WhatsApp naar <a href="https://wa.me/31640501317" style="color:' . DTW_KMAIL_FOREST . ';">06-40501317</a> of per mail naar <a href="mailto:info@detuinierwinkel.nl" style="color:' . DTW_KMAIL_FOREST . ';">info@detuinierwinkel.nl</a>. Onderdelen die door het transport beschadigd zijn, vervangen we gratis.</li>'
        . '</ul>');
    $modellen = dtw_kmail_modellen();
    foreach (dtw_kmail_modellen_in($order) as $model) {
        $m = $modellen[$model];
        $h .= '<h2 style="margin:22px 0 10px;font-size:19px;line-height:1.3;color:' . DTW_KMAIL_FOREST . ';">Zo bouwt u uw ' . esc_html($model) . ' op</h2>';
        $h .= dtw_kmail_p('In de montagefilm ziet u stap voor stap hoe het gaat, in 7 hoofdstukken. Het is een 3D-animatie die de handleiding van Vitavia volgt. De onderdeelnummers staan in beeld, zodat u elk profiel terugvindt in de onderdelenlijst.');
        $h .= dtw_kmail_knop('Bekijk de montagefilm', home_url($m['pagina']));
        $h .= dtw_kmail_p('<a href="' . esc_url(home_url($m['pdf'])) . '" style="color:' . DTW_KMAIL_FOREST . ';">Download de handleiding (PDF)</a>');
        $h .= '<ul style="margin:0 0 14px;padding-left:18px;font-size:15px;line-height:1.55;color:' . DTW_KMAIL_INK . ';">';
        foreach ($m['tips'] as $tip) {
            $h .= '<li style="margin:0 0 6px;">' . esc_html($tip) . '</li>';
        }
        $h .= '</ul>';
        $h .= dtw_kmail_p('Mist er een onderdeel? Zet het onderdeelnummer uit de onderdelenlijst in uw bericht, dan zien we meteen wat het is.');
    }
    return $h;
}

function dtw_kmail_afsluiting() {
    $h  = dtw_kmail_p('<strong>Vragen over de opbouw of over uw bestelling?</strong><br>Stuur ons een WhatsApp op <a href="https://wa.me/31640501317" style="color:' . DTW_KMAIL_FOREST . ';">06-40501317</a> (elke dag van 9 tot 22 uur) of mail naar <a href="mailto:info@detuinierwinkel.nl" style="color:' . DTW_KMAIL_FOREST . ';">info@detuinierwinkel.nl</a>. Zet uw bestelnummer erbij, dan kunnen we direct in uw bestelling kijken. We reageren binnen één werkdag.');
    $h .= dtw_kmail_p('Veel plezier ermee.');
    $h .= dtw_kmail_p('Met vriendelijke groet,<br><strong style="color:' . DTW_KMAIL_FOREST . ';">Team De Tuinierwinkel</strong>');
    return $h;
}

/* Merktekens vervangen in de opgemaakte mail. Ook bruikbaar voor het voorbeeld op de testsite. */
function dtw_kmail_vul_in($html, $order) {
    if ($order && strpos($html, '[[DTW_KMAIL_OPENING]]') === false) {
        /* Valt de vertaalfilter niet, vervang dan de vertaalde standaardzin zelf. */
        $zin = preg_quote(esc_html(__('We have finished processing your order.', 'woocommerce')), '#');
        $html = preg_replace('#<p[^>]*>\s*' . $zin . '\s*</p>#u', '<p>[[DTW_KMAIL_OPENING]]</p>', $html, 1, $n);
        if (!$n) {
            $html = preg_replace('#<p[^>]*>\s*We zijn klaar met het verwerken van je bestelling\.?\s*</p>#u', '<p>[[DTW_KMAIL_OPENING]]</p>', $html, 1);
        }
        $voornaam = $order->get_billing_first_name();
        $groet = preg_quote(esc_html(sprintf(__('Hi %s,', 'woocommerce'), $voornaam)), '#');
        $html = preg_replace('#<p[^>]*>\s*' . $groet . '\s*</p>#u', '', $html, 1);
    }
    if (strpos($html, '[[DTW_KMAIL_') === false) {
        return $html;
    }
    if (!$order) {
        return preg_replace('#\[\[DTW_KMAIL_[A-Z]+\]\]#', '', $html);
    }
    $html = preg_replace('#<p[^>]*>\s*\[\[DTW_KMAIL_WEG\]\][^<]*</p>#', '', $html);
    $html = preg_replace('#<p[^>]*>\s*\[\[DTW_KMAIL_OPENING\]\]\s*</p>#', dtw_kmail_opening($order), $html, 1);
    $html = preg_replace('#<p[^>]*>\s*\[\[DTW_KMAIL_AFSLUITING\]\]\s*</p>#', dtw_kmail_afsluiting(), $html, 1);
    $html = str_replace('[[DTW_KMAIL_AFSLUITING]]', dtw_kmail_afsluiting(), $html);
    return str_replace(array('[[DTW_KMAIL_WEG]]', '[[DTW_KMAIL_OPENING]]'), '', $html);
}

/* De order onthouden die bij de mail hoort, zodat woocommerce_mail_content hem kent. */
$GLOBALS['dtw_kmail_order'] = null;
add_action('woocommerce_email_order_details', function ($order, $admin = false, $plain = false, $email = null) {
    if ($email && isset($email->id) && $email->id === 'customer_completed_order') {
        $GLOBALS['dtw_kmail_order'] = $order;
    }
}, 1, 4);
add_filter('woocommerce_mail_content', function ($html) {
    $html = dtw_kmail_vul_in($html, $GLOBALS['dtw_kmail_order']);
    $GLOBALS['dtw_kmail_order'] = null;
    return $html;
}, 20);

/* ---------- voettekst van alle mails (voorstel Sanne 24-12) ---------- */
add_filter('woocommerce_email_footer_text', function () {
    return 'De Tuinierwinkel · WhatsApp 06-40501317 (elke dag 9-22) · info@detuinierwinkel.nl';
}, 20);
