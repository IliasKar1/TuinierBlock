<?php
/**
 * Plugin Name: DTW Ida-bijverkoop (mu)
 * Description: Op de landings van de Ida 900 en 1300 gaan de gekozen accessoires echt mee in de winkelwagen. Raamopener: de uitvoering van de kas met raamopener (prijs van de winkel). Draadschappen: het losse product (artikel 260622) komt erbij. Op productie pas actief als het bestand dtw-ida-bijverkoop.flag in mu-plugins staat.
 * Author: Daan (web-dev-agent)
 * Version: 0.1.0
 *
 * Opdracht marketing-manager 30-11 18:51 (punt 1: bijverkoop Ida 900 en 1300 nalopen).
 * Uitzetten: het bestand dtw-ida-bijverkoop.flag verwijderen (productie), of dit bestand verwijderen of hernoemen.
 */

defined('ABSPATH') || exit;

const DTW_IB_LANDINGS = array('muurkas-ida-900' => 9573, 'muurkas-ida-1300' => 9989);
const DTW_IB_EXTRA_SKUS = array('260622'); // draadschappen voor Ida 900 en 1300, set van 2

function dtw_ib_aan() {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    if (strpos($host, 'staging.') === 0) {
        return true;
    }
    return file_exists(WPMU_PLUGIN_DIR . '/dtw-ida-bijverkoop.flag');
}

/** Na het toevoegen van de kas: losse accessoires uit ?dtw_extra=<artikel>,<artikel> erbij (alleen de toegestane artikelen). */
add_action('woocommerce_add_to_cart', function ($cart_item_key, $product_id) {
    static $bezig = false;
    if ($bezig || !dtw_ib_aan() || empty($_REQUEST['dtw_extra']) || !in_array((int) $product_id, array_values(DTW_IB_LANDINGS), true)) {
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

/** Op de twee landings: bij een klik op een bestelknop het adres aanpassen aan de aangevinkte accessoires. */
add_action('wp_footer', function () {
    if (!dtw_ib_aan() || !is_page(array_keys(DTW_IB_LANDINGS))) {
        return;
    }
    $slug = get_post_field('post_name', get_queried_object_id());
    $pid = DTW_IB_LANDINGS[$slug] ?? 0;
    $parent = $pid ? wc_get_product($pid) : null;
    if (!$parent || !$parent->is_type('variable')) {
        return;
    }
    // kaart: variant zonder extra's -> dezelfde variant met raamopener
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
    ?>
<script id="dtw-ida-bijverkoop">
(function () {
  var M = <?php echo wp_json_encode($kaart); ?>, R = {};
  for (var k in M) { R[M[k]] = k; }
  function zet(el) {
    var c = el.getAttribute('data-c');
    if (!c) return;
    c = c.replace(/&dtw_extra=[^&]*/g, '');
    var ro = document.querySelector('.twb-acc-cb[data-key="raamopener"]:checked');
    var sch = document.querySelector('.twb-acc-cb[data-key="draadschappen"]:checked');
    var vm = c.match(/variation_id=(\d+)/);
    if (vm) {
      var basis = R[vm[1]] || vm[1];
      var metRo = !!(ro && M[basis]);
      c = c.replace('variation_id=' + vm[1], 'variation_id=' + (metRo ? M[basis] : basis));
      c = c.replace(/attribute_pa_handig-voor-bij-uw-kweekkas=[^&]*/, 'attribute_pa_handig-voor-bij-uw-kweekkas=' + (metRo ? 'raamopener' : 'geen-extras'));
    }
    if (sch) c += '&dtw_extra=260622';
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