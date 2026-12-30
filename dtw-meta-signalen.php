<?php
/**
 * Plugin Name: DTW Meta-signalen (mu)
 * Description: Twee metingen voor Meta, via de browser (pixel) en via de server (Conversions API) met hetzelfde event-id, zodat Meta ze niet dubbel telt. (1) Contact bij een klik op een WhatsApp-knop: de offerteknop op de landings en de zwevende knop. (2) EchtBezoek op productpagina's en landings, na 60 seconden zichtbaar op de pagina en minstens 50% gescrold, één keer per paginabezoek. Het bestaande event "Click to Chat by HoliThemes" blijft ongemoeid. Op productie pas actief als het bestand dtw-meta-signalen.flag in mu-plugins staat.
 * Author: Daan (web-dev-agent)
 * Version: 0.1.6
 *
 * 0.1.6 (30-12-2026, ja Ilias): op de landings bij het laden ook ViewContent (Meta, productgroep = hoofdproduct, alleen na Accepteren)
 * en view_item (GA4, via gtag van de Pixel Manager, item_id = post-id hoofdproduct). Landings sturen /product/... door, dus daar vuurde geen van beide.
 *
 * Besluit eigenaar 28-11-2026 00:12 ("Ja nu bouwen"), opdracht marketing-manager 27-11 23:56.
 * Instellingen staan bovenaan (DTW_MS_*). Uitzetten: het bestand dtw-meta-signalen.flag verwijderen (productie), of dit bestand verwijderen of hernoemen.
 * Testen zonder de telling te raken: zet de optie dtw_meta_test_code op de testcode uit Gebeurtenisbeheer (Test events); dan gaan de server-events alleen daarheen.
 * Logboek van de laatste 40 server-events: GET /wp-json/dtw/v1/meta-log (alleen voor beheerders).
 */

defined('ABSPATH') || exit;

const DTW_MS_PIXEL       = '297242519876535';
const DTW_MS_SECONDEN    = 60;   // zichtbaar op de pagina
const DTW_MS_SCROLL      = 50;   // procent van de pagina gescrold
const DTW_MS_MAX_PER_IP  = 30;   // server-events per bezoeker per 10 minuten
const DTW_MS_EVENTS      = array('Contact', 'EchtBezoek', 'ViewContent');

/** Testsite: altijd aan. Productie: pas met het bestand dtw-meta-signalen.flag. */
function dtw_ms_aan() {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    if (strpos($host, 'staging.') === 0) {
        return true;
    }
    return file_exists(WPMU_PLUGIN_DIR . '/dtw-meta-signalen.flag');
}

/** Toegangscode voor de Conversions API: eigen constante, anders die van de Meta-plugins die al op de site staan. */
function dtw_ms_token() {
    if (defined('DTW_META_CAPI_TOKEN') && DTW_META_CAPI_TOKEN) {
        return (string) DTW_META_CAPI_TOKEN;
    }
    $t = get_option('wc_facebook_access_token');
    if (is_string($t) && $t !== '') {
        return $t;
    }
    $c = get_option('facebook_config');
    if (is_array($c) && !empty($c['access_token'])) {
        return (string) $c['access_token'];
    }
    return '';
}

function dtw_ms_is_bot($ua) {
    return $ua === '' || (bool) preg_match('/bot|crawl|spider|slurp|facebookexternalhit|meta-externalagent|headless|lighthouse|pingdom|curl|wget|python/i', $ua);
}

function dtw_ms_ip() {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
    $priv = !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    if ($priv && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $eerste = trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($eerste, FILTER_VALIDATE_IP)) {
            $ip = $eerste;
        }
    }
    return $ip;
}

function dtw_ms_log($regel) {
    $log = get_option('dtw_meta_log', array());
    if (!is_array($log)) {
        $log = array();
    }
    array_unshift($log, $regel);
    update_option('dtw_meta_log', array_slice($log, 0, 40), false);
}

/* Landing: het hoofdproduct uit de bestelknop (id="twb-cta" data-c="a2c=<id>..."), met naam, merk, categorie en vanaf-prijs. */
function dtw_ms_landing_product($post_id) {
    $c = (string) get_post_field('post_content', $post_id);
    if ($c === '' || !preg_match('/id="twb-cta"[^>]*?data-c="a2c=(\d+)/', $c, $m)) {
        return null;
    }
    $p = function_exists('wc_get_product') ? wc_get_product((int) $m[1]) : null;
    if (!$p || $p->get_status() !== 'publish') {
        return null;
    }
    $prijs = $p->is_type('variable') ? (float) $p->get_variation_price('min', true) : (float) wc_get_price_to_display($p);
    $merk  = wp_get_post_terms($p->get_id(), 'product_brand', array('fields' => 'names'));
    $merk  = (!is_wp_error($merk) && $merk) ? (string) $merk[0] : ((string) $p->get_meta('fb_brand') ?: 'Vitavia');
    $cat   = wp_get_post_terms($p->get_id(), 'product_cat', array('fields' => 'names'));
    return array(
        'id'    => (string) $p->get_id(),
        'naam'  => wp_strip_all_tags($p->get_name()),
        'merk'  => $merk,
        'cat'   => (!is_wp_error($cat) && $cat) ? (string) $cat[0] : '',
        'prijs' => round($prijs, 2),
    );
}

/* ---------- Browserkant ---------- */

add_action('wp_footer', function () {
    if (!dtw_ms_aan() || is_admin() || (function_exists('is_checkout') && (is_checkout() || is_cart()))) {
        return;
    }
    $soort = (function_exists('is_product') && is_product()) ? 'product' : (is_page() ? 'pagina' : 'overig');
    $cfg = array(
        'url'     => esc_url_raw(rest_url('dtw/v1/meta')),
        'soort'   => $soort,
        'sec'     => DTW_MS_SECONDEN,
        'scroll'  => DTW_MS_SCROLL,
        'product' => ($soort === 'product') ? (string) get_the_ID() : '',
        'ptype'   => ($soort === 'product' && function_exists('wc_get_product') && ($p = wc_get_product(get_the_ID())) && $p->is_type('variable')) ? 'product_group' : 'product',
        'test'    => strpos((string) wp_parse_url(home_url(), PHP_URL_HOST), 'staging.') === 0 && get_option('dtw_meta_test_code', '') !== '',
        'landing' => ($soort === 'pagina') ? dtw_ms_landing_product((int) get_the_ID()) : null,
    );
    ?>
<script id="dtw-meta-signalen" data-cfasync="false">
(function () {
  if (window.dtwMs) return;
  var C = window.dtwMs = <?php echo wp_json_encode($cfg); ?>;
  function id() { return 'dtw-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10); }
  function viaPixel(naam, data, eid, standaard, poging) {
    poging = poging || 0;
    if (typeof window.fbq === 'function') {
      try { window.fbq(standaard ? 'track' : 'trackCustom', naam, data, { eventID: eid }); } catch (e) {}
      return;
    }
    if (poging < 20) setTimeout(function () { viaPixel(naam, data, eid, standaard, poging + 1); }, 500);
  }
  function viaServer(naam, data, eid) {
    var body = JSON.stringify({ event: naam, id: eid, url: location.href, data: data });
    try {
      if (navigator.sendBeacon && navigator.sendBeacon(C.url, new Blob([body], { type: 'text/plain' }))) return;
    } catch (e) {}
    try { fetch(C.url, { method: 'POST', body: body, keepalive: true, headers: { 'Content-Type': 'text/plain' } }); } catch (e) {}
  }
  /* Toestemming: de site heeft (nog) geen eigen cookiebanner. We volgen de pixel: draait die (cookie _fbp of fbq aanwezig),
     dan mag het signaal mee. Komt er later een banner die de pixel tegenhoudt tot er toestemming is, dan gaat hier vanzelf niets meer heen.
     Op de testsite (geen pixel) alleen als er een testcode is gezet. */
  function mag() {
    /* Cookiebanner (dtw-cookiebanner, 17-12-2026): zonder ja gaat er niets heen, ook niet als er een oude _fbp-cookie staat. */
    if (window.dtwCookie && !window.dtwCookie.marketing) return false;
    if (typeof window.fbq === 'function' || /(?:^|;\s*)_fbp=/.test(document.cookie)) return true;
    return !!C.test;
  }
  /* Catalogus: een variant heet "product", het hoofdproduct van een variabel product "product_group".
     Gekozen variant bekend (landingknop of productformulier)? Dan die, anders het hoofdproduct. */
  function productInfo() {
    if (C.product) {
      var v = document.querySelector('form.variations_form input[name="variation_id"]');
      if (v && /^\d+$/.test(v.value) && v.value !== '0') return { id: v.value, type: 'product' };
      return { id: C.product, type: C.ptype || 'product' };
    }
    var el = document.querySelector('#twb-cta[data-c], [data-c*="a2c="], [data-c*="add-to-cart="], a[href*="add-to-cart="]');
    var s = el ? (el.getAttribute('data-c') || el.getAttribute('href') || '') : '';
    var vm = s.match(/variation_id=(\d+)/);
    if (vm && vm[1] !== '0') return { id: vm[1], type: 'product' };
    var m = s.match(/(?:add-to-cart|a2c)=(\d+)/);
    return m ? { id: m[1], type: 'product_group' } : null;
  }
  function meld(naam, data, standaard) {
    if (!mag()) return;
    var p = productInfo();
    if (p) { data.content_ids = [p.id]; data.content_type = p.type; }
    data.content_name = document.title;
    var eid = id();
    viaPixel(naam, data, eid, standaard);
    viaServer(naam, data, eid);
  }

  /* 1. Contact: klik op een WhatsApp-knop. Slot van 3 seconden: de cache speelt de eerste klik soms opnieuw af. */
  var laatst = 0;
  document.addEventListener('click', function (e) {
    var el = e.target && e.target.closest ? e.target : null;
    if (!el) return;
    var a = el.closest('a'), href = a ? (a.getAttribute('href') || '') : '';
    var zwevend = el.closest('.ht-ctc-chat, .ht_ctc_chat_style, #ht-ctc-chat');
    var waLink = /wa\.me\/|api\.whatsapp\.com|whatsapp:\/\//i.test(href);
    if (!waLink && !zwevend) return;
    var nu = Date.now();
    if (nu - laatst < 3000) return;
    laatst = nu;
    meld('Contact', { knop: zwevend && !waLink ? 'zwevend' : 'offerte' }, true);
  }, true);

  var isLanding = !!document.querySelector('[id^="twb-"]');

  /* 1b. Productbekijking op een landing (0.1.6): GA4 view_item en Meta ViewContent, één keer per paginabezoek. */
  if (isLanding && C.landing && C.landing.id) {
    var L = C.landing;
    (function ga4(poging) {
      if (typeof window.gtag === 'function') {
        try {
          window.gtag('event', 'view_item', { currency: 'EUR', value: L.prijs, items: [{ item_id: L.id, item_name: L.naam, item_brand: L.merk, item_category: L.cat, price: L.prijs, quantity: 1 }] });
        } catch (e) {}
        return;
      }
      if (poging < 20) setTimeout(function () { ga4(poging + 1); }, 500);
    })(0);
    /* Meta pas na Accepteren; wie later op Accepteren klikt (binnen 2 minuten) telt alsnog mee. */
    (function meta(poging) {
      if (mag()) {
        var d = { content_ids: [L.id], content_type: 'product_group', content_name: L.naam, value: L.prijs, currency: 'EUR' }, eid = id();
        viaPixel('ViewContent', d, eid, true);
        viaServer('ViewContent', d, eid);
        return;
      }
      if (poging < 120) setTimeout(function () { meta(poging + 1); }, 1000);
    })(0);
  }

  /* 2. EchtBezoek: productpagina of landing, 60 s zichtbaar en minstens 50% gescrold. */
  if (C.soort !== 'product' && !isLanding) return;
  var soort = C.soort === 'product' ? 'product' : 'landing';
  var tijd = 0, diepte = 0, klaar = false, start = document.visibilityState === 'visible' ? Date.now() : 0;
  function meet() {
    var h = Math.max(document.documentElement.scrollHeight - window.innerHeight, 1);
    var p = Math.min(100, Math.round(((window.scrollY || window.pageYOffset || 0) / h) * 100));
    if (p > diepte) diepte = p;
  }
  function tel() {
    if (start) { tijd += Date.now() - start; start = document.visibilityState === 'visible' ? Date.now() : 0; }
  }
  function check() {
    if (klaar) return;
    tel(); meet();
    if (tijd >= C.sec * 1000 && diepte >= C.scroll) {
      klaar = true;
      meld('EchtBezoek', { pagina: soort, seconden: Math.round(tijd / 1000), scroll_procent: diepte }, false);
    }
  }
  window.addEventListener('scroll', function () { meet(); }, { passive: true });
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible') { if (!start) start = Date.now(); } else { tel(); start = 0; }
  });
  var t = setInterval(function () { check(); if (klaar) clearInterval(t); }, 2000);
})();
</script>
    <?php
}, 99);

/* ---------- Serverkant ---------- */

add_action('rest_api_init', function () {
    register_rest_route('dtw/v1', '/meta', array(
        'methods'             => 'POST',
        'permission_callback' => '__return_true',
        'callback'            => 'dtw_ms_ontvang',
    ));
    register_rest_route('dtw/v1', '/meta-log', array(
        'methods'             => 'GET',
        'permission_callback' => function () { return current_user_can('manage_woocommerce'); },
        'callback'            => function () {
            return array(
                'aan'       => dtw_ms_aan(),
                'token'     => dtw_ms_token() !== '' ? 'aanwezig' : 'ontbreekt',
                'test_code' => (string) get_option('dtw_meta_test_code', ''),
                'log'       => get_option('dtw_meta_log', array()),
            );
        },
    ));
    /* Testcode zetten of wissen (alleen beheerders): POST {"code":"TEST12345"} of {"code":""}. */
    register_rest_route('dtw/v1', '/meta-test', array(
        'methods'             => 'POST',
        'permission_callback' => function () { return current_user_can('manage_options'); },
        'callback'            => function (WP_REST_Request $req) {
            $code = trim((string) $req->get_param('code'));
            if ($code !== '' && !preg_match('/^TEST[0-9]{2,10}$/', $code)) {
                return new WP_REST_Response(array('ok' => false, 'reden' => 'ongeldige code'), 400);
            }
            if ($code === '') {
                delete_option('dtw_meta_test_code');
            } else {
                update_option('dtw_meta_test_code', $code, false);
            }
            return array('ok' => true, 'test_code' => (string) get_option('dtw_meta_test_code', ''));
        },
    ));
});

function dtw_ms_ontvang(WP_REST_Request $req) {
    if (!dtw_ms_aan()) {
        return new WP_REST_Response(array('ok' => false, 'reden' => 'uit'), 200);
    }
    $in = json_decode((string) $req->get_body(), true);
    if (!is_array($in)) {
        return new WP_REST_Response(array('ok' => false, 'reden' => 'leeg'), 400);
    }
    $event = isset($in['event']) ? (string) $in['event'] : '';
    $eid   = isset($in['id']) ? (string) $in['id'] : '';
    $url   = isset($in['url']) ? esc_url_raw((string) $in['url']) : '';
    $data  = (isset($in['data']) && is_array($in['data'])) ? $in['data'] : array();
    if (!in_array($event, DTW_MS_EVENTS, true) || !preg_match('/^dtw-[a-z0-9-]{6,40}$/', $eid)) {
        return new WP_REST_Response(array('ok' => false, 'reden' => 'ongeldig'), 400);
    }
    $eigen = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    if ((string) wp_parse_url($url, PHP_URL_HOST) !== $eigen) {
        return new WP_REST_Response(array('ok' => false, 'reden' => 'andere site'), 400);
    }
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 400) : '';
    if (dtw_ms_is_bot($ua)) {
        return new WP_REST_Response(array('ok' => false, 'reden' => 'robot'), 200);
    }
    $ip  = dtw_ms_ip();
    $key = 'dtw_ms_' . md5($ip);
    $n   = (int) get_transient($key);
    if ($n >= DTW_MS_MAX_PER_IP) {
        return new WP_REST_Response(array('ok' => false, 'reden' => 'te vaak'), 429);
    }
    set_transient($key, $n + 1, 10 * MINUTE_IN_SECONDS);

    // Alleen platte, korte waarden doorgeven.
    $custom = array();
    foreach (array('content_name', 'content_type', 'knop', 'pagina', 'seconden', 'scroll_procent', 'value', 'currency') as $k) {
        if (isset($data[$k]) && is_scalar($data[$k])) {
            $custom[$k] = is_numeric($data[$k]) ? $data[$k] + 0 : substr(sanitize_text_field((string) $data[$k]), 0, 200);
        }
    }
    if (!empty($data['content_ids']) && is_array($data['content_ids'])) {
        $custom['content_ids'] = array_slice(array_map('strval', array_map('intval', $data['content_ids'])), 0, 5);
    }
    $user = array('client_ip_address' => $ip, 'client_user_agent' => $ua);
    foreach (array('_fbp' => 'fbp', '_fbc' => 'fbc') as $cookie => $veld) {
        if (!empty($_COOKIE[$cookie]) && preg_match('/^fb\.\d\.\d+\.[A-Za-z0-9_.-]+$/', (string) $_COOKIE[$cookie])) {
            $user[$veld] = (string) $_COOKIE[$cookie];
        }
    }
    $payload = array('data' => array(array(
        'event_name'       => $event,
        'event_time'       => time(),
        'event_id'         => $eid,
        'action_source'    => 'website',
        'event_source_url' => $url,
        'user_data'        => $user,
        'custom_data'      => $custom,
    )));
    $test = (string) get_option('dtw_meta_test_code', '');
    if ($test !== '') {
        $payload['test_event_code'] = $test;
    }
    // Toestemming aan de serverkant: alleen als de pixel bij deze bezoeker draait (cookie _fbp). Testsite met testcode uitgezonderd.
    $testsite = strpos($eigen, 'staging.') === 0;
    if (!isset($user['fbp']) && !($testsite && $test !== '')) {
        return new WP_REST_Response(array('ok' => false, 'reden' => 'geen pixel, geen toestemming'), 200);
    }

    $regel = array('tijd' => current_time('mysql'), 'event' => $event, 'id' => $eid, 'url' => $url, 'fbp' => isset($user['fbp']) ? 'ja' : 'nee', 'test' => $test !== '' ? 'ja' : 'nee',
                   'custom_data' => $custom);
    $token = dtw_ms_token();
    if ($token === '') {
        $regel['uitkomst'] = 'droog: geen toegangscode, niet verstuurd';
        dtw_ms_log($regel);
        return new WP_REST_Response(array('ok' => true, 'verstuurd' => false), 200);
    }
    $r = wp_remote_post('https://graph.facebook.com/' . DTW_MS_PIXEL . '/events?access_token=' . rawurlencode($token), array(
        'timeout' => 5,
        'headers' => array('Content-Type' => 'application/json'),
        'body'    => wp_json_encode($payload),
    ));
    if (is_wp_error($r)) {
        $regel['uitkomst'] = 'fout: ' . $r->get_error_message();
    } else {
        $regel['uitkomst'] = wp_remote_retrieve_response_code($r) . ' ' . substr((string) wp_remote_retrieve_body($r), 0, 200);
    }
    dtw_ms_log($regel);
    return new WP_REST_Response(array('ok' => true, 'verstuurd' => true), 200);
}
