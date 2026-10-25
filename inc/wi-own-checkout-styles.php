<?php
/**
 * Die eine Überschrift über dem Kauf-Kasten — auch auf der echten WI-Kasse.
 *
 * Gemessen 2026-10-17 (WI-Kasse): „Your order" stand ZWEIMAL übereinander. Die Vorlage setzt sie
 * (WooCommerce, templates/checkout/form-checkout.php), und inc/wi-woo-same-page.php druckt sie
 * zusätzlich IN den angehefteten Block. Das Ausblenden der Vorlage-Zeile stand nur in
 * webinar-modern.css — und das lädt die WI-Kasse nicht (kein Raum, keine Reg-Bausteine).
 *
 * Diese Datei bringt genau die drei Regeln mit, die die WI-Kasse braucht, und zwar NUR dort
 * (`wi_woo_same_page_ours_checkout()` + unsere Kasse): Ausblenden der Vorlage-Zeile, eine
 * Überschrift im Block, und der Hinweissatz unter dem Demo-Knopf auf eigener Zeile.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_own_checkout_styles' ) ) {
	/**
	 * Styles der WI-Kasse inline (winzig, kein eigenes Asset, kein Cache-Problem).
	 *
	 * @return void
	 */
	function wi_own_checkout_styles() {
		if ( ! function_exists( 'wi_own_checkout_is_this_page' ) || ! wi_own_checkout_is_this_page() ) {
			return;
		}
		$css = 'form.checkout #order_review_heading{display:none !important;}'
			. 'form.checkout #wi-woo-order-review-heading{display:block;margin:0 0 10px;font-size:1.15em;line-height:1.3;font-weight:700;}'
			. '.wi-demo-offer .wi-demo-offer-note{display:block;margin-top:6px;font-size:12px;line-height:1.4;opacity:.85;}'
			. '.wi-demo-offer{display:flex;flex-direction:column;align-items:flex-start;gap:2px;}';
		echo '<style id="wi-own-checkout-css">' . $css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fester Regelsatz.
	}
}
add_action( 'wp_head', 'wi_own_checkout_styles', 99 );
