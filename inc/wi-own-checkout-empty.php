<?php
/**
 * Abhilfe, wenn die eigene Kasse ohne Inhalt geöffnet wird.
 *
 * Gemessen 2026-10-17: Wer `/wi-kasse/?wi_demo=1&wi_id=9403` DIREKT öffnet (ohne vorher das Angebot
 * in den Korb zu legen), sieht nur Kopf und Fuß. Das folgt WooCommerces eigener Regel — die Kasse des
 * KUNDEN löst genau diesen Fall mit einem Hinweis und einem Knopf zurück. Unsere Kasse tut es genauso,
 * und zwar NUR auf ihrer eigenen Seite.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_own_checkout_empty_cart_box' ) ) {
	/**
	 * Hinweis + Weg zurück, solange der Korb leer ist.
	 *
	 * @return string Fertiges HTML ('' = nichts zu sagen).
	 */
	function wi_own_checkout_empty_cart_box() {
		if ( ! function_exists( 'wi_own_checkout_is_this_page' ) || ! wi_own_checkout_is_this_page() ) {
			return '';
		}
		if ( ! function_exists( 'WC' ) || ! is_object( WC() ) || ! is_object( WC()->cart ) || ! WC()->cart->is_empty() ) {
			return '';
		}
		$back = '';
		$cid  = function_exists( 'wi_demo_campaign_id_for_request' ) ? absint( wi_demo_campaign_id_for_request() ) : 0;
		if ( $cid > 0 && class_exists( 'WebinarignitionManager' ) ) {
			$campaign = WebinarignitionManager::webinarignition_get_webinar_data( $cid );
			if ( is_object( $campaign ) && ! empty( $campaign->postID ) ) {
				$back = (string) get_permalink( (int) $campaign->postID );
			}
		}
		$html  = '<div class="woocommerce-info wi-own-checkout-empty" role="status">';
		$html .= esc_html__( 'Dein Warenkorb ist noch leer — das Angebot liegt noch nicht darin.', 'webinar-ignition' );
		if ( '' !== $back ) {
			$html .= ' <a href="' . esc_url( $back ) . '">' . esc_html__( 'Zurück ins Webinar', 'webinar-ignition' ) . '</a>';
		}
		$html .= '</div>';

		return $html;
	}
}

if ( ! function_exists( 'wi_own_checkout_empty_in_content' ) ) {
	/**
	 * Der Inhalt der WI-Kasse, mit Voranzeige bei leerem Korb.
	 *
	 * WooCommerce rendert `[woocommerce_checkout]` bei leerem Korb gar nicht — deshalb steht der Hinweis
	 * VOR dem Shortcode, nicht danach.
	 *
	 * @param string $content Seiteninhalt.
	 * @return string
	 */
	function wi_own_checkout_empty_in_content( $content ) {
		if ( ! function_exists( 'wi_own_checkout_is_this_page' ) || ! wi_own_checkout_is_this_page() ) {
			return $content;
		}
		$box = wi_own_checkout_empty_cart_box();

		return '' === $box ? $content : $box . $content;
	}
}
add_filter( 'the_content', 'wi_own_checkout_empty_in_content', 20 );
