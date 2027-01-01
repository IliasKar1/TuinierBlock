<?php
/**
 * Plugin Name: DTW opmaak doorlichting ronde 4 (mu)
 * Description: Lay-outpunten uit de site-doorlichting van 30-12 (BEVINDINGEN_lay-out.md, werklijst MM ronde 4), alleen CSS en een klein script.
 *   L2 hoofdfoto landings op mobiel vult het kader; L6 tikvlakken in de mobiele kop minstens 44 px; L7 geen lopende tekst onder 14 px op mobiel;
 *   L8 accessoirestap zonder pijlen als alle kaarten passen; L9 betaalrondjes eenduidig; L10 vaste koopbalk op productpagina's in de stijl van de landings;
 *   L13 geruststelling onder "Doorgaan naar afrekenen"; L19 kleinere WhatsApp-knop op mobiel, pas na scrollen; L20 donkerder oranje kickers;
 *   L25 gidskaarten 3 + 2; B21 tekstlinks in de huisstijl; B28 label "Aanbieding!" binnen de foto; B32 zoekicoon in de mobiele kop.
 * Testsite: altijd aan. Productie: pas met het bestand dtw-opmaak.flag in mu-plugins.
 * Author: Daan (web-dev-agent)
 * Version: 0.1.5
 */
defined('ABSPATH') || exit;

function dtw_op_aan() {
    $host = isset($_SERVER['HTTP_HOST']) ? strtolower($_SERVER['HTTP_HOST']) : (string) wp_parse_url(get_option('siteurl'), PHP_URL_HOST);
    return strpos($host, 'staging.') === 0 || file_exists(WPMU_PLUGIN_DIR . '/dtw-opmaak.flag');
}

function dtw_op_stijl() {
    if (!dtw_op_aan() || is_admin()) {
        return;
    }
    ?>
<style id="dtw-opmaak">
/* L20: kickers en het label "Voordeligste" donkerder oranje (contrast ca. 5:1) */
html body .twh .chapter, html body .twb-landing .chapter { color:#A24F2E !important; }
html body .twb-landing .twb-tint-badge { background:#A24F2E !important; }

/* B21: links in lopende tekst in de huisstijl in plaats van felgroen */
html body .twh-seo a, html body .twc-intro-lang a, html body .twb-landing p a:not(.twb-btn):not([class*="button"]), html body .twb-landing li a, .entry-content > p a, .entry-content > ul a, .faq-antwoord a {
  color:#1F3D2B !important; text-decoration:underline; text-underline-offset:2px; text-decoration-thickness:1px;
}
html body .twh-seo a:hover, html body .twc-intro-lang a:hover, html body .twb-landing p a:hover, html body .twb-landing li a:hover, .entry-content > p a:hover { color:#A24F2E !important; }

/* L8: accessoirestap zonder pijlen en hint als alle kaarten passen (klasse via script hieronder) */
html body .twb-landing .twb-carousel-wrap.dtw-past .twb-carousel-arrow { display:none !important; }
html body .twb-landing .twb-carousel-wrap.dtw-past .twb-bundle-carousel { justify-content:center; }
.dtw-past-hint { display:none !important; }

/* L9: betaalrondjes: leeg = niet gekozen, gevuld = gekozen */
#payment .wc_payment_method > input[type="radio"] {
  -webkit-appearance:none !important; appearance:none !important; width:18px !important; height:18px !important; min-width:18px;
  border:2px solid #1F3D2B !important; border-radius:50% !important; background:#fff !important; box-shadow:none !important;
  display:inline-block !important; vertical-align:middle; margin:0 8px 2px 0 !important; padding:0 !important; cursor:pointer; opacity:1 !important; position:static !important;
}
#payment .wc_payment_method > input[type="radio"]:checked { background:radial-gradient(circle, #1F3D2B 0 42%, #fff 47%) !important; }
#payment .wc_payment_method > input[type="radio"]::before, #payment .wc_payment_method > input[type="radio"]::after { display:none !important; }

/* L10: vaste koopbalk op productpagina's zoals op de landings */
.sticky-add-to-cart--active { z-index:60 !important; background:#1F3D2B !important; color:#F4EFE2 !important; box-shadow:0 -4px 18px rgba(31,61,43,0.18) !important; }
.sticky-add-to-cart--active .product-title-small, .sticky-add-to-cart--active .price, .sticky-add-to-cart--active .amount, .sticky-add-to-cart--active strong, .sticky-add-to-cart--active .stock { color:#F4EFE2 !important; }
html body .sticky-add-to-cart .single_add_to_cart_button.button { background:#C0633D !important; border-color:#C0633D !important; color:#fff !important; text-transform:none !important; letter-spacing:0 !important; border-radius:999px !important; font-weight:600; }
html body .sticky-add-to-cart .single_add_to_cart_button.button:hover { background:#A24F2E !important; }
body:has(.sticky-add-to-cart--active) .back-to-top { display:none !important; }

/* B28: label "Aanbieding!" binnen het fotokader */
.product-main .badge-container, .product-gallery .badge-container { left:12px !important; top:12px !important; margin:0 !important; }

/* L13: geruststelling in de winkelwagen */
.dtw-wagen-usp { font-size:14px; color:#3F6B4A; line-height:1.5; margin:12px 0 0; text-align:center; }

/* L25: gidskaarten op Hulp bij kiezen als 3 + 2, gecentreerd */
@media (min-width:850px) {
  div[style*="minmax(260px,1fr)"], div[style*="minmax(260px, 1fr)"] { display:flex !important; flex-wrap:wrap; justify-content:center; }
  div[style*="minmax(260px,1fr)"] > *, div[style*="minmax(260px, 1fr)"] > * { flex:0 1 calc(33.333% - 16px); }
}

@media (max-width:849px) {
  /* L6: tikvlakken in de kop minstens 44 x 44 (het icoon zelf blijft even groot) */
  .header-main .nav > li > a, .header-main .mobile-nav > li > a, .header-main .header-cart-link { min-width:44px; min-height:44px; display:inline-flex !important; align-items:center; justify-content:center; }
  /* L7: lopende informatie minstens 14 px; labels in hoofdletters minstens 12 px */
  .twb-hero-info p[style*="font-size:12px"], .twb-landing table td, .twb-landing table th, .twb-fund-price, .twb-carousel-hint, .dtw-kerst-lever,
  .product-main .yith-wcwl-add-to-wishlist a, .product-main .price-wrapper .price { font-size:14px !important; }
  html body .twb-landing .twb-swatch-label, html body .twb-landing .twb-glas-sub { font-size:13px !important; }
  html body .twb-landing .twb-bundle-total-l, html body .twb-landing .twb-tint-badge, html body .twb-landing .l, html body .twb-landing .twb-thumb-count, html body .twb-landing .twb-kalender-indicator, .product-main .product-cat, .box-text .category { font-size:12px !important; }
  /* L19: WhatsApp-knop kleiner en pas na wat scrollen */
  /* L6 aanvulling: de ronde iconen (menu, zoeken, verlanglijst) krijgen een onzichtbare rand van 6 px: tikvlak 44 px, icoon blijft 32 px */
  .header-main .header-button > a.icon { position:relative; }
  .header-main .header-button > a.icon::after { content:''; position:absolute; inset:-6px; border-radius:50%; }
  /* WhatsApp-knop boven de koopbalk als die in beeld is */
  body:has(.sticky-add-to-cart--active) .ht-ctc.ht-ctc-chat { bottom:96px !important; }
  .ht-ctc.ht-ctc-chat { transform:scale(0.8); transform-origin:bottom right; transition:opacity .25s; }
  body:not(.dtw-gescrold) .ht-ctc.ht-ctc-chat { opacity:0; pointer-events:none; }
}
@media (max-width:768px) {
  /* L2: hoofdfoto van de landings vult het kader (4:3 in plaats van een laag kader met beige banden) */
  html body .twb-landing .twb-gallery-main { height:auto !important; max-height:none !important; aspect-ratio:4/3 !important; }
  html body .twb-landing .twb-gallery-main img { object-fit:cover !important; }
}
</style>
    <?php
}
add_action('wp_head', 'dtw_op_stijl', 100);

function dtw_op_script() {
    if (!dtw_op_aan() || is_admin()) {
        return;
    }
    ?>
<script id="dtw-opmaak-js">
(function () {
  function carrousels() {
    document.querySelectorAll('.twb-carousel-wrap').forEach(function (w) {
      var c = w.querySelector('.twb-bundle-carousel');
      if (!c) { return; }
      var past = c.scrollWidth <= c.clientWidth + 4;
      w.classList.toggle('dtw-past', past);
      var hint = w.parentElement ? w.parentElement.querySelector('.twb-carousel-hint') : null;
      if (hint) { hint.classList.toggle('dtw-past-hint', past); }
    });
  }
  function scrol() {
    document.body.classList.toggle('dtw-gescrold', window.scrollY > 240);
  }
  document.addEventListener('DOMContentLoaded', function () { carrousels(); scrol(); });
  window.addEventListener('load', carrousels);
  window.addEventListener('resize', carrousels);
  window.addEventListener('scroll', scrol, { passive: true });
})();
</script>
    <?php
}
add_action('wp_footer', 'dtw_op_script', 100);

/* L13: onder de knop "Doorgaan naar afrekenen" dezelfde geruststelling als op de landings. */
function dtw_op_wagen_usp() {
    if (!dtw_op_aan()) {
        return;
    }
    echo '<p class="dtw-wagen-usp">Gratis bezorgd vanaf € 100 · 14 dagen retour<br>Betalen met iDEAL, Bancontact, overschrijving of na ontvangst<br>Vragen? WhatsApp 06-40501317</p>';
}
add_action('woocommerce_proceed_to_checkout', 'dtw_op_wagen_usp', 30);

/* B32: zoekicoon in de mobiele kop, links van hartje en winkelwagen. */
function dtw_op_mobiel_zoeken($elementen) {
    if (!dtw_op_aan() || is_admin()) {
        return $elementen;
    }
    $elementen = is_array($elementen) ? $elementen : array();
    if (!in_array('search', $elementen, true)) {
        array_unshift($elementen, 'search');
    }
    return $elementen;
}
add_filter('theme_mod_header_mobile_elements_right', 'dtw_op_mobiel_zoeken', 20);

/* L10: knoptekst "In winkelwagen" (ook in de vaste balk). */
function dtw_op_knoptekst($tekst) {
    return dtw_op_aan() ? 'In winkelwagen' : $tekst;
}
add_filter('woocommerce_product_single_add_to_cart_text', 'dtw_op_knoptekst', 20);
