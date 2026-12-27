<?php
/**
 * Plugin Name: DTW Cookiebanner (mu)
 * Description: Eigen, lichte cookiebanner (opdracht MM 16-12-2026 09:50, besluit Ilias). Weigeren en accepteren zijn even groot en staan naast elkaar. Zonder toestemming laadt de Meta-pixel niet (de wachtrij van fbq blijft lokaal, fbevents.js wordt niet opgehaald) en wachten Google Analytics en Google Ads in de Pixel Manager (expliciete toestemming + Google Consent Mode v2, hier afgedwongen via een filter op de instellingen). Ook de servermeting naar Meta (Conversions API van Facebook for WooCommerce en Meta pixel for WordPress) en de _fbp/_fbc-cookies die die plugins vanaf de server zetten, wachten op een ja. Google krijgt zonder ja alleen pings zonder cookies (Consent Mode). De noodzakelijke cookies van de winkel blijven werken. Keuze in cookie dtw_cookiekeuze (ja/nee, 12 maanden); opnieuw kiezen via de link "Cookie-instellingen" onderaan elke pagina. Op productie pas met het bestand dtw-cookiebanner.flag in mu-plugins.
 * Author: Daan (web-dev-agent)
 * Version: 0.4.5
 *
 * Uitzetten: dit bestand of de flag verwijderen. De instellingen van de Pixel Manager zelf zijn niet aangeraakt.
 * Testsite: ?dtw_fbtest=1 zet een nep-pixel (id 000000000000001) op de pagina om het tegenhouden van Meta te testen.
 * Testsite: ?dtw_cbtest=capi toont of serverevents en _fbp-cookies worden tegengehouden (met en zonder cookie dtw_cookiekeuze=ja).
 */

defined('ABSPATH') || exit;

function dtw_cb_aan() {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    return strpos($host, 'staging.') === 0 || file_exists(WPMU_PLUGIN_DIR . '/dtw-cookiebanner.flag');
}

function dtw_cb_testsite() {
    return strpos((string) wp_parse_url(home_url(), PHP_URL_HOST), 'staging.') === 0;
}

/**
 * Consent Mode v2 in de geavanceerde stand (opdracht MM 20-12 en 23-12): Google-tags laden altijd, maar zonder ja staan
 * alle Google-toestemmingen op "denied". Google krijgt dan alleen pings zonder cookies en zonder identificatie, en modelleert de rest.
 * Testsite: altijd aan. Productie: pas met het bestand dtw-consent-geavanceerd.flag in mu-plugins (zonder flag: basisstand zoals sinds 17-12).
 * Meta verandert niet: zonder ja geen pixel, geen serverevents en geen _fbp/_fbc.
 */
function dtw_cb_geavanceerd() {
    return dtw_cb_testsite() || file_exists(WPMU_PLUGIN_DIR . '/dtw-consent-geavanceerd.flag');
}

/**
 * FunnelKit-herkomstcookies (wffn_flt, wffn_timezone, wffn_is_mobile, wffn_browser, wffn_fbclid, wffn_gclid, wffn_referrer, wffn_fl_url)
 * uit: het script wfco-utm-tracking niet laden en bestaande cookies wissen. Het bronnenrapport van FunnelKit was leeg (nov-dec),
 * dus er gaat niets verloren. Voorstel 27-12; testsite altijd, productie pas met dtw-funnelkit-stil.flag.
 */
function dtw_cb_fk_uit() {
    return dtw_cb_testsite() || file_exists(WPMU_PLUGIN_DIR . '/dtw-funnelkit-stil.flag');
}
function dtw_cb_fk_script_weg() {
    if (is_admin() || !dtw_cb_fk_uit()) { return; }
    wp_dequeue_script('wfco-utm-tracking');
}
add_action('wp_enqueue_scripts', 'dtw_cb_fk_script_weg', 999);
add_action('wp_print_footer_scripts', 'dtw_cb_fk_script_weg', 1);

/** Heeft de bezoeker op Accepteren geklikt? Gelezen uit de cookie van de banner, dus ook bij AJAX-verzoeken. */
function dtw_cb_toestemming() {
    return isset($_COOKIE['dtw_cookiekeuze']) && $_COOKIE['dtw_cookiekeuze'] === 'ja';
}

/** Meta pixel for WordPress (official-facebook-pixel): serverevents alleen na een ja. */
add_filter('before_conversions_api_event_sent', function ($events) {
    if (!dtw_cb_aan() || dtw_cb_toestemming()) {
        return $events;
    }
    return array();
}, 99);

/**
 * Facebook for WooCommerce stuurt serverevents via wp_safe_remote_request naar graph.facebook.com/vXX/{pixel}/events.
 * Zonder ja houden we alleen dat ene adres tegen en geven we een leeg, geslaagd antwoord terug (geen foutmeldingen in het log).
 * De productcatalogus en andere verzoeken naar Meta gaan gewoon door.
 */
add_filter('pre_http_request', function ($pre, $args, $url) {
    if ($pre !== false || !dtw_cb_aan() || dtw_cb_toestemming()) {
        return $pre;
    }
    if (!preg_match('#^https://graph\.facebook\.com/(?:v[0-9.]+/)?[0-9]+/events(?:[/?]|$)#', (string) $url)) {
        return $pre;
    }
    return array(
        'headers'  => array(),
        'body'     => '{"events_received":0,"dtw":"tegengehouden zonder toestemming"}',
        'response' => array('code' => 200, 'message' => 'OK'),
        'cookies'  => array(),
        'filename' => null,
    );
}, 10, 3);

/**
 * Facebook for WooCommerce zet met zijn Parameter Builder vanaf de server de cookies _fbp en _fbc (ook bij wc-ajax).
 * Zonder ja halen we die twee Set-Cookie-regels weg vlak voordat de headers de deur uit gaan; alle andere cookies blijven staan.
 */
function dtw_cb_schrap_fb_cookies() {
    if (!dtw_cb_aan() || dtw_cb_toestemming() || headers_sent()) {
        return;
    }
    $alle = headers_list();
    $weg  = false;
    $rest = array();
    foreach ($alle as $h) {
        if (stripos($h, 'set-cookie:') === 0) {
            $waarde = ltrim(substr($h, 11));
            if (strpos($waarde, '_fbp=') === 0 || strpos($waarde, '_fbc=') === 0) {
                $weg = true;
                continue;
            }
            $rest[] = $h;
        }
    }
    if (!$weg) {
        return;
    }
    header_remove('Set-Cookie');
    foreach ($rest as $h) {
        header($h, false);
    }
}
if (function_exists('header_register_callback')) {
    header_register_callback('dtw_cb_schrap_fb_cookies');
}

/** Bronvermelding van WooCommerce (order attribution, sbjs_-cookies) standaard uit; de banner zet hem na een ja aan in de browser. */
add_filter('wc_order_attribution_allow_tracking', function ($mag) {
    return dtw_cb_aan() ? false : $mag;
}, 99);

/**
 * TrackBee schrijft bij elke bestelling _tb_user_data_consent en _tb_personalization_consent = GRANTED, ook bij weigeraars.
 * Bij het afrekenen leggen we de keuze van de banner vast (_dtw_cookiekeuze, ja/nee). Bij "nee" zetten we die twee velden op DENIED,
 * bij elke opslag van de bestelling en na het afrekenen, zodat ook een latere schrijfactie van TrackBee wordt rechtgezet.
 */
function dtw_cb_keuze_bij_bestelling($order) {
    if (dtw_cb_aan() && $order instanceof WC_Order) {
        $order->update_meta_data('_dtw_cookiekeuze', dtw_cb_toestemming() ? 'ja' : 'nee');
    }
}
add_action('woocommerce_checkout_create_order', 'dtw_cb_keuze_bij_bestelling', 5);
add_action('woocommerce_store_api_checkout_update_order_from_request', 'dtw_cb_keuze_bij_bestelling', 5);

function dtw_cb_tb_weiger($order) {
    if (!$order instanceof WC_Order || $order->get_meta('_dtw_cookiekeuze') !== 'nee') {
        return false;
    }
    $gewijzigd = false;
    foreach (array('_tb_user_data_consent', '_tb_personalization_consent') as $sleutel) {
        $waarde = (string) $order->get_meta($sleutel);
        if ($waarde !== '' && $waarde !== 'DENIED') {
            $order->update_meta_data($sleutel, 'DENIED');
            $gewijzigd = true;
        }
    }
    return $gewijzigd;
}
add_action('woocommerce_before_order_object_save', function ($order) {
    if (dtw_cb_aan()) {
        dtw_cb_tb_weiger($order);
    }
}, 99);
function dtw_cb_tb_weiger_na($order_id) {
    if (!dtw_cb_aan()) {
        return;
    }
    $order = wc_get_order(is_object($order_id) ? $order_id->get_id() : $order_id);
    if (!$order) {
        return;
    }
    /* Keuze nog niet vastgelegd (bv. een afrekenpagina die de haak van WooCommerce overslaat): nu doen, maar alleen in een verzoek van de klant zelf. */
    $zelf = (!is_admin() || wp_doing_ajax()) && !(defined('REST_REQUEST') && REST_REQUEST) && !wp_doing_cron();
    if ($order->get_meta('_dtw_cookiekeuze') === '' && $zelf) {
        $order->update_meta_data('_dtw_cookiekeuze', dtw_cb_toestemming() ? 'ja' : 'nee');
        $order->save_meta_data();
    }
    if (dtw_cb_tb_weiger($order)) {
        $order->save_meta_data();
    }
}
add_action('woocommerce_checkout_order_processed', 'dtw_cb_tb_weiger_na', 999);
add_action('woocommerce_store_api_checkout_order_processed', 'dtw_cb_tb_weiger_na', 999);
add_action('woocommerce_thankyou', 'dtw_cb_tb_weiger_na', 999);
add_action('woocommerce_payment_complete', 'dtw_cb_tb_weiger_na', 999);
add_action('woocommerce_new_order', 'dtw_cb_tb_weiger_na', 999);

/** Pixel Manager: expliciete toestemming en Google Consent Mode v2 aan, zolang de banner aan staat. */
add_filter('option_wgact_plugin_options', function ($opties) {
    if (!is_array($opties) || !dtw_cb_aan()) {
        return $opties;
    }
    $opties['shop']['cookie_consent_mgmt']['explicit_consent'] = dtw_cb_geavanceerd() ? '0' : '1';
    $opties['google']['consent_mode']['active']                = '1';
    if (!isset($opties['google']['consent_mode']['regions']) || !is_array($opties['google']['consent_mode']['regions'])) {
        $opties['google']['consent_mode']['regions'] = array();
    }
    return $opties;
}, 99);

/**
 * TrackBee (en de Parameter Builder van Meta, zie hieronder) zet in de browser meteen marketingcookies (_fbp, _ttp, _tb_*). Het script wacht daarom ook op een ja:
 * het krijgt type text/plain en data-dtw-src; de banner zet het na toestemming alsnog neer. De serverkant van TrackBee blijft werken.
 */
add_filter('script_loader_tag', function ($tag, $handle, $src) {
    if (!dtw_cb_aan() || is_admin()) {
        return $tag;
    }
    if ($handle === 'trackbee-script') {
        return '<script type="text/plain" data-dtw-wacht="marketing" id="trackbee-script-js" data-dtw-src="' . esc_url($src) . '"></script>' . "\n";
    }
    /* Facebook for WooCommerce: clientParamBuilder van Meta (S3) zet in de browser _fbp en _fbc. Ook wachten op een ja. */
    if ($handle === 'facebook-capi-param-builder') {
        return '<script type="text/plain" data-dtw-wacht="marketing" data-dtw-na="pb" id="facebook-capi-param-builder-js" data-dtw-src="' . esc_url($src) . '"></script>' . "\n";
    }
    return $tag;
}, 99, 3);

/** Zo vroeg mogelijk in de kop: keuze lezen en, zonder ja, een lege fbq-wachtrij neerzetten zodat de Meta-pixel niet laadt. */
add_action('wp_head', function () {
    if (!dtw_cb_aan() || is_admin()) {
        return;
    }
    ?>
<script id="dtw-cookie-kern" data-cfasync="false">
(function(w,d){
  var m=d.cookie.match(/(?:^|;\s*)dtw_cookiekeuze=(ja|nee)/);
  var k=m?m[1]:null;
  w.dtwCookie={keuze:k,marketing:k==='ja',fbWacht:false};
<?php if (dtw_cb_fk_uit()) : ?>
  /* FunnelKit-herkomstcookies wissen (script staat uit). */
  (function(){var h=location.hostname.replace(/^www\./,'');['flt','timezone','is_mobile','browser','fbclid','gclid','referrer','fl_url'].forEach(function(n){if(d.cookie.indexOf('wffn_'+n+'=')>-1){['', '; domain=.'+h, '; domain='+h].forEach(function(dm){d.cookie='wffn_'+n+'=; Max-Age=0; path=/'+dm;});}});})();
<?php endif; ?>
<?php if (dtw_cb_geavanceerd()) : ?>
  /* Consent Mode v2, geavanceerd: dit staat vóór elke Google-tag. Zonder ja alles op denied. */
  w.dataLayer=w.dataLayer||[];
  w.gtag=w.gtag||function(){w.dataLayer.push(arguments);};
  var st=(k==='ja')?'granted':'denied';
  w.gtag('consent','default',{ad_storage:st,analytics_storage:st,ad_user_data:st,ad_personalization:st,functionality_storage:'granted',security_storage:'granted',wait_for_update:500});
  if(k!=='ja'){w.gtag('set','url_passthrough',true);} /* ads_data_redaction niet forceren: besluit Ilias 27-12 'nee' */
  /* De Pixel Manager staat zonder expliciete stand standaard op 'alles mag'. Zet zijn opgeslagen keuze vóór hij laadt gelijk aan onze banner. */
  try{
    var ja=(k==='ja'),pk='_pmw_persistent_data',pd=JSON.parse(w.localStorage.getItem(pk)||'{}')||{};
    pd.pmw_cookie_consent={statistics:ja,marketing:ja,preferences:ja,necessary:true};
    w.localStorage.setItem(pk,JSON.stringify(pd));
  }catch(e){}
<?php endif; ?>
  if(k!=='ja'&&!w.fbq){
    var n=w.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};
    if(!w._fbq)w._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];
    w.dtwCookie.fbWacht=true;
  }
})(window,document);
</script>
<style id="dtw-cookie-css">
#dtw-cookie{display:none;position:fixed;left:16px;right:16px;bottom:16px;z-index:2147483000;max-width:560px;margin:0 auto;background:#F4EFE2;color:#1F3D2B;border:1px solid #C9D6BF;border-radius:14px;box-shadow:0 10px 40px rgba(20,40,28,.28);padding:18px 18px 16px;font-size:14px;line-height:1.5}
#dtw-cookie.open{display:block}
#dtw-cookie .dtw-c-titel{font-weight:700;font-size:16px;margin:0 0 6px}
#dtw-cookie p{margin:0 0 14px;color:#1F3D2B}
#dtw-cookie a{color:#1F3D2B;text-decoration:underline}
#dtw-cookie .dtw-c-knoppen{display:flex;gap:10px}
#dtw-cookie button{flex:1 1 0;min-height:46px;margin:0;border-radius:999px;border:2px solid #1F3D2B;background:#1F3D2B;color:#F4EFE2;font-size:15px;font-weight:600;letter-spacing:0;text-transform:none;cursor:pointer;line-height:1.2;padding:10px 12px}
#dtw-cookie button:focus-visible{outline:3px solid #D9A441;outline-offset:2px}
.dtw-cookie-link{display:inline-block;margin:6px 0;font-size:13px;opacity:.85;text-decoration:underline;cursor:pointer}
@media (max-width:549px){#dtw-cookie{left:8px;right:8px;bottom:8px;padding:12px 12px 10px;font-size:13.5px;line-height:1.45;border-radius:12px}#dtw-cookie .dtw-c-titel{font-size:15px;margin:0 0 3px}#dtw-cookie p{margin:0 0 10px}#dtw-cookie .dtw-c-knoppen{gap:8px}#dtw-cookie button{min-height:44px;font-size:15px;padding:8px 10px}}
</style>
    <?php
    if (dtw_cb_testsite() && isset($_GET['dtw_fbtest'])) {
        // Nep-pixel volgens het standaardfragment van Meta, alleen op de testsite, om het tegenhouden te testen.
        echo "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','000000000000001');fbq('track','PageView');</script>\n";
    }
}, -1000);

/** Alleen testsite: ?dtw_cbtest=capi laat zien wat er met serverevents en _fbp-cookies gebeurt. */
add_action('template_redirect', function () {
    if (!dtw_cb_testsite() || !isset($_GET['dtw_cbtest']) || $_GET['dtw_cbtest'] !== 'capi') {
        return;
    }
    setcookie('_fbp', 'fb.1.1.dtwtest', time() + 600, '/');
    setcookie('dtw_test_ander', '1', time() + 600, '/');
    $r = wp_safe_remote_post('https://graph.facebook.com/v21.0/000000000000001/events', array('body' => '{}', 'timeout' => 8));
    $uit = array(
        'toestemming'           => dtw_cb_toestemming(),
        'events_http_code'      => is_wp_error($r) ? 'fout: ' . $r->get_error_message() : wp_remote_retrieve_response_code($r),
        'events_body'           => is_wp_error($r) ? '' : substr(wp_remote_retrieve_body($r), 0, 160),
        'officieel_filter_over' => count((array) apply_filters('before_conversions_api_event_sent', array('nep-event'))),
    );
    nocache_headers();
    header('Content-Type: text/plain; charset=utf-8');
    echo wp_json_encode($uit);
    exit;
});

/** Anonieme teller van de banner: per dag hoe vaak getoond, Accepteren en Weigeren. Geen cookies, geen IP, geen identificatie. */
add_action('rest_api_init', function () {
    if (!dtw_cb_aan()) {
        return;
    }
    register_rest_route('dtw/v1', '/cookieteller', array(
        'methods'             => 'POST',
        'permission_callback' => '__return_true',
        'callback'            => function (WP_REST_Request $req) {
            $k = (string) $req->get_param('k');
            if (!in_array($k, array('getoond', 'ja', 'nee'), true)) {
                return new WP_REST_Response(null, 204);
            }
            $dag = wp_date('Y-m-d');
            $t = get_option('dtw_cookieteller', array());
            $t = is_array($t) ? $t : array();
            if (!isset($t[$dag])) {
                $t[$dag] = array('getoond' => 0, 'ja' => 0, 'nee' => 0);
            }
            $t[$dag][$k]++;
            krsort($t);
            update_option('dtw_cookieteller', array_slice($t, 0, 180, true), false);
            $r = new WP_REST_Response(null, 204);
            $r->header('Cache-Control', 'no-store');
            return $r;
        },
    ));
    register_rest_route('dtw/v1', '/cookieteller-stand', array(
        'methods'             => 'GET',
        'permission_callback' => function () { return current_user_can('manage_woocommerce'); },
        'callback'            => function () {
            $t = (array) get_option('dtw_cookieteller', array());
            $uit = array();
            foreach ($t as $dag => $r) {
                $keuzes = (int) $r['ja'] + (int) $r['nee'];
                $uit[] = array('dag' => $dag, 'getoond' => (int) $r['getoond'], 'ja' => (int) $r['ja'], 'nee' => (int) $r['nee'],
                               'pct_ja_van_keuzes' => $keuzes ? round(100 * $r['ja'] / $keuzes, 1) : null);
            }
            return array('geavanceerd' => dtw_cb_geavanceerd(), 'dagen' => $uit);
        },
    ));
});

/** De banner zelf, onderaan de pagina. */
add_action('wp_footer', function () {
    if (!dtw_cb_aan() || is_admin()) {
        return;
    }
    $privacy = esc_url(home_url('/privacybeleid/#cookies'));
    ?>
<div id="dtw-cookie" role="dialog" aria-modal="false" aria-labelledby="dtw-c-titel" aria-describedby="dtw-c-tekst">
  <p class="dtw-c-titel" id="dtw-c-titel">Mogen we meten met cookies?</p>
  <p id="dtw-c-tekst">Met je toestemming plaatsen Google, Meta en TrackBee cookies. Zo zien we wat werkt op onze site en verbeteren we onze advertenties. Zonder toestemming komen die cookies er niet, en krijgt alleen Google meldingen zonder cookies over je bezoek. De winkel werkt gewoon. <a href="<?php echo $privacy; ?>">Meer weten</a></p>
  <div class="dtw-c-knoppen">
    <button type="button" data-dtw-keuze="nee">Weigeren</button>
    <button type="button" data-dtw-keuze="ja">Accepteren</button>
  </div>
</div>
<script id="dtw-cookie-js" data-cfasync="false">
(function(w,d){
  var C=w.dtwCookie||{};
  var el=d.getElementById('dtw-cookie');
  if(!el)return;
  function pmwZet(ja){
    var n=0;
    (function poging(){
      var api=w.pmw&&w.pmw.consent&&w.pmw.consent.api;
      if(api){try{ja?api.acceptAll():api.revokeAll();}catch(e){}return;}
      if(n++<60)setTimeout(poging,250);
    })();
  }
  function wis(naam){
    var h=location.hostname.replace(/^www\./,'');
    ['', '; domain=.'+h, '; domain='+h].forEach(function(dm){d.cookie=naam+'=; Max-Age=0; path=/'+dm;});
  }
  function laadMeta(){
    if(C.fbWacht&&!C.fbGeladen){
      C.fbGeladen=true;
      var t=d.createElement('script');t.async=true;t.src='https://connect.facebook.net/en_US/fbevents.js';
      (d.head||d.body).appendChild(t);
    }
    /* Tegengehouden scripts (TrackBee, Parameter Builder van Meta) alsnog neerzetten. */
    Array.prototype.forEach.call(d.querySelectorAll('script[data-dtw-wacht][data-dtw-src]'),function(s){
      var t=d.createElement('script');t.src=s.getAttribute('data-dtw-src');t.async=false;
      if(s.getAttribute('data-dtw-na')==='pb'){t.onload=function(){try{if(w.clientParamBuilder)w.clientParamBuilder.processAndCollectAllParams(w.location.href);}catch(e){}};}
      s.removeAttribute('data-dtw-src');s.parentNode.insertBefore(t,s.nextSibling);
    });
  }
  /* Anonieme teller (geen cookies, geen IP, geen id): alleen 'getoond', 'ja' of 'nee' per dag. */
  function tel(k){
    try{
      if(navigator.webdriver)return;
      var u='<?php echo esc_url_raw(rest_url('dtw/v1/cookieteller')); ?>',b=new URLSearchParams();b.append('k',k);
      if(navigator.sendBeacon){navigator.sendBeacon(u,b);}else{fetch(u,{method:'POST',body:b,keepalive:true,credentials:'omit'});}
    }catch(e){}
  }
  /* Bronvermelding van WooCommerce (sbjs_-cookies): pas na een ja (Sanne OPEN 7, 24-12). */
  /* WooCommerce 9.8 werkt de verborgen velden niet bij als de meting pas na het laden aangaat (eigen eigenschap 'values'
     op het element verdringt de setter). Daarom zelf vullen: na de ja, na het bijwerken van de kassa en vlak voor het versturen. */
  function wcVul(){
    var a=w.wc_order_attribution;
    if(!a||!a.getAttributionData||!a.params||!a.params.allowTracking)return;
    var data=a.getAttributionData();
    Array.prototype.forEach.call(d.querySelectorAll('wc-order-attribution-inputs'),function(el){
      try{if(Object.prototype.hasOwnProperty.call(el,'values')){delete el.values;}el.values=data;}catch(e){}
    });
  }
  function wcBron(ja){
    var n=0;
    (function poging(){
      var a=w.wc_order_attribution;
      if(a&&a.setOrderTracking){try{a.setOrderTracking(!!ja);if(ja)wcVul();}catch(e){}return;}
      if(n++<60)setTimeout(poging,250);
    })();
  }
  d.addEventListener('submit',function(e){if(C.marketing&&e.target&&e.target.matches&&e.target.matches('form.checkout'))wcVul();},true);
  if(w.jQuery){w.jQuery(d.body).on('updated_checkout',function(){if(C.marketing)wcVul();});}
  function kies(k){
    tel(k);
    var oud=C.keuze;
    d.cookie='dtw_cookiekeuze='+k+'; Max-Age=31536000; path=/; SameSite=Lax'+(location.protocol==='https:'?'; Secure':'');
    C.keuze=k;C.marketing=(k==='ja');
    el.classList.remove('open');
    pmwZet(k==='ja');
    if(k==='ja'){laadMeta();wcBron(true);}
    else if(oud==='ja'){
      wcBron(false);
      ['_fbp','_fbc','_gcl_au','_ga','_gid','sbjs_migrations','sbjs_current_add','sbjs_first_add','sbjs_current','sbjs_first','sbjs_udata','sbjs_session'].forEach(wis);
      d.cookie.split(';').forEach(function(c){var nm=c.split('=')[0].trim();if(nm.indexOf('_ga_')===0)wis(nm);});
      setTimeout(function(){location.reload();},150);
    }
  }
  el.addEventListener('click',function(e){
    var b=e.target.closest?e.target.closest('[data-dtw-keuze]'):null;
    if(b)kies(b.getAttribute('data-dtw-keuze'));
  });
  function open(){el.classList.add('open');}
  d.addEventListener('click',function(e){
    var a=e.target.closest?e.target.closest('a[href$="#cookie-instellingen"],.dtw-cookie-link'):null;
    if(a){e.preventDefault();open();}
  });
  /* Link "Cookie-instellingen" onderaan de pagina. */
  var voet=d.querySelector('.absolute-footer .footer-primary')||d.querySelector('.absolute-footer')||d.querySelector('#footer')||d.querySelector('footer');
  if(voet){var l=d.createElement('a');l.href='#cookie-instellingen';l.className='dtw-cookie-link';l.textContent='Cookie-instellingen';var wrap=d.createElement('div');wrap.appendChild(l);voet.appendChild(wrap);}
  if(!C.keuze){open();tel('getoond');}
  else{
    if(C.marketing){laadMeta();wcBron(true);}
    /* Keuze bekend: de Pixel Manager gelijk laten lopen als zijn eigen opslag leeg is. */
    var n=0;(function sync(){
      var p=w.pmw&&w.pmw.consent;
      if(p&&p.settings&&p.api){try{if(!p.settings.get().visitorHasChosen){C.marketing?p.api.acceptAll():p.api.revokeAll();}}catch(e){}return;}
      if(n++<60)setTimeout(sync,250);
    })();
  }
})(window,document);
</script>
    <?php
}, 5);
