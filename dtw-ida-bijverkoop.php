<?php
/**
 * Plugin Name: DTW Bijverkoop landings (mu)
 * Description: Op alle landings gaan de aangevinkte accessoires echt mee in de winkelwagen, zodat de winkelwagen gelijk is aan het totaal op de pagina. Kaartjes met een artikelnummer (data-sku) komen als los product erbij; de raamopener van de Ida 900 en 1300 gaat via de uitvoering van de kas met raamopener. Op productie pas actief als het bestand dtw-ida-bijverkoop.flag in mu-plugins staat.
 * Author: Daan (web-dev-agent)
 * Version: 0.2.0
 *
 * 0.1.0 (30-11): alleen Ida 900 en 1300 (lijst marketing-manager, punt 1).
 * 0.2.0 (30-11): alle landings (besluit marketing-manager 30-11 19:23: de winkel is leidend, alles uit het totaal mee in de winkelwagen).
 * De bestandsnaam is gebleven (dtw-ida-bijverkoop.php) zodat er op de server geen tweede kopie achterblijft.
 * Uitzetten: het bestand dtw-ida-bijverkoop.flag verwijderen (productie), of dit bestand verwijderen of hernoemen.
 */

defined('ABSPATH') || exit;

/** Ida-landings waar de raamopener een uitvoering van de kas is. */
const DTW_IB_IDA = array('muurkas-ida-900' => 9573, 'muurkas-ida-1300' => 9989);
/** Losse accessoires die via een landing mee mogen (artikelnummers uit de winkel). */
const DTW_IB_EXTRA_SKUS = array(
    '260622',  // draadschappen Ida 900 en 1300, set van 2
    '360326',  // automatische raamopener Sesam Spiro
    '360325',  // automatische raamopener Ventomax, zwart
    '360327',  // automatische raamopener Univent
    '2603083', // regenpijpset Triton
    '2603043', // regenpijpset Venus, Apollo, Uranus, Diana
);

function dtw_ib_aan() {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    if (strpos($host, 'staging.') === 0) {
        return true;
    }
    return file_exists(WPMU_PLUGIN_DIR . '/dtw-ida-bijverkoop.flag');
}

/** Na het toevoegen van de kas: losse accessoires uit ?dtw_extra=<artikel>,<artikel> erbij (alleen de toegestane artikelen, elk één keer). */
add_action('woocommerce_add_to_cart', function ($cart_item_key, $product_id) {
    static $bezig = false;
    if ($bezig || !dtw_ib_aan() || empty($_REQUEST['dtw_extra'])) {
        return;
    }
    $hoofd = wc_get_product((int) $product_id);
    if (!$hoofd || !$hoofd->is_type('variable')) {
        return;
    }
    $bezig = true;
    $skus = array_unique(array_filter(array_map('trim', explode(',', sanitize_text_field(wp_unslash($_REQUEST['dtw_extra']))))));
    foreach ($skus as $sku) {
        if (!in_array($sku, DTW_IB_EXTRA_SKUS, true)) {
            continue;
        }
        $id = wc_get_product_id_by_sku($sku);
        $p = $id ? wc_get_product($id) : null;
        if ($p && $p->is_purchasable() && $p->is_in_stock()) {
            WC()->cart->add_to_cart($id, 1);
        }
    }
    $bezig = false;
}, 20, 2);

/** Ida 900/1300: variant zonder extra's -> dezelfde variant met raamopener. */
function dtw_ib_ida_kaart($pid) {
    $parent = $pid ? wc_get_product($pid) : null;
    if (!$parent || !$parent->is_type('variable')) {
        return array();
    }
    $groep = array();
    foreach ($parent->get_children() as $vid) {
        $v = wc_get_product($vid);
        if (!$v || $v->get_status() !== 'publish') {
            continue;
        }
        $at = $v->get_attributes();
        $extra = $at['pa_handig-voor-bij-uw-kweekkas'] ?? '';
        unset($at['pa_handig-voor-bij-uw-kweekkas']);
        ksort($at);
        $groep[wp_json_encode($at)][$extra] = $vid;
    }
    $kaart = array();
    foreach ($groep as $g) {
        if (isset($g['geen-extras'], $g['raamopener'])) {
            $kaart[(string) $g['geen-extras']] = (string) $g['raamopener'];
        }
    }
    return $kaart;
}

/** Op elke landing (pagina met accessoirekaartjes): bij een klik op een bestelknop het adres aanpassen aan de aangevinkte accessoires. */
add_action('wp_footer', function () {
    if (!dtw_ib_aan() || !is_page()) {
        return;
    }
    $post = get_post(get_queried_object_id());
    if (!$post || strpos((string) $post->post_content, 'twb-acc-cb') === false) {
        return;
    }
    $ida = DTW_IB_IDA;
    $kaart = array_key_exists($post->post_name, $ida) ? dtw_ib_ida_kaart($ida[$post->post_name]) : array();
    ?>
<script id="dtw-bijverkoop">
(function () {
  var M = <?php echo wp_json_encode((object) $kaart); ?>, R = {};
  for (var k in M) { R[M[k]] = k; }
  function zet(el) {
    var c = el.getAttribute('data-c');
    if (!c) return;
    c = c.replace(/&dtw_extra=[^&]*/g, '');
    var vm = c.match(/variation_id=(\d+)/);
    if (vm && (M[vm[1]] || R[vm[1]])) {
      var ro = document.querySelector('.twb-acc-cb[data-key="raamopener"]:not([data-sku]):checked');
      var basis = R[vm[1]] || vm[1];
      var metRo = !!(ro && M[basis]);
      c = c.replace('variation_id=' + vm[1], 'variation_id=' + (metRo ? M[basis] : basis));
      c = c.replace(/attribute_pa_handig-voor-bij-uw-kweekkas=[^&]*/, 'attribute_pa_handig-voor-bij-uw-kweekkas=' + (metRo ? 'raamopener' : 'geen-extras'));
    }
    var skus = [];
    document.querySelectorAll('.twb-acc-cb[data-sku]:checked').forEach(function (cb) { skus.push(cb.getAttribute('data-sku')); });
    if (skus.length) c += '&dtw_extra=' + skus.join(',');
    el.setAttribute('data-c', c);
  }
  document.addEventListener('click', function (e) {
    var el = e.target && e.target.closest ? e.target.closest('[data-c]') : null;
    if (el) zet(el);
  }, true);
})();
</script>
    <?php
}, 50);