<?php
/**
 * Fremde Zeilen aus WI-Warenkörben entfernen — der Korb gehört DEM Angebot dieser Kampagne.
 *
 * Gemessen 2026-10-17 (Host-Lauf): in der WI-Kasse stand neben „Stufe 1 — Start (gratis) 0,00 $"
 * auch „WI Bridge Test — Staging Offer 100,00 $" — ein Rest eines früheren Testkaufs im selben
 * Browser. Für einen DEMO-Kauf ist das doppelt falsch: der Teilnehmer sieht einen Preis, den er
 * nicht gewählt hat, und die Bestellung trägt ihn mit.
 *
 * Regel (eng, damit nichts Echtes verschwindet):
 *   - nur im DEMO-Zustand (Merker oder Absicht),
 *   - nur, wenn der Korb nachweislich das Angebot dieser Kampagne enthält,
 *   - entfernt wird alles, was NICHT zu den Produkten dieser Kampagne gehört; die Positionen der
 *     Kampagne bleiben stehen. Ein normaler Kunde (ohne Demo-Merker) merkt von dieser Datei nichts.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_demo_clean_foreign_rows' ) ) {
	/**
	 * Räumt fremde Positionen aus dem Demo-Korb.
	 *
	 * @return int Anzahl entfernter Positionen.
	 */
	function wi_demo_clean_foreign_rows() {
		if ( ! function_exists( 'WC' ) || ! is_object( WC() ) || ! is_object( WC()->cart ) ) {
			return 0;
		}
		if ( ! function_exists( 'wi_demo_session_is_on' ) || ! ( wi_demo_session_is_on() || wi_demo_intent_get() ) ) {
			return 0;
		}
		if ( ! function_exists( 'wi_woo_same_page_cart_looks_like_campaign_offer' ) || ! wi_woo_same_page_cart_looks_like_campaign_offer() ) {
			return 0; // kein Angebot dieser Kampagne im Korb: nichts entfernen.
		}
		// Prüfer-Fund 5 (2026-10-17): Die Haken unten feuern AUCH auf der Kundenseite (Korb/Kasse des
		// Shops). Dort hat niemand etwas zu räumen — der Korb des Teilnehmers ist SEIN Korb. Das
		// Aufräumen gilt deshalb nur auf der WI-Kasse und in unserem eigenen CTA-Render.
		$in_ours = ( function_exists( 'wi_woo_same_page_in_ours_cta' ) && wi_woo_same_page_in_ours_cta() )
			|| ( function_exists( 'wi_own_checkout_is_this_page' ) && wi_own_checkout_is_this_page() );
		if ( ! $in_ours ) {
			return 0;
		}
		$campaign = function_exists( 'wi_woo_same_page_campaign_for_request' ) ? wi_woo_same_page_campaign_for_request() : null;
		$wanted   = ( is_object( $campaign ) && ! empty( $campaign->wi_commerce_products ) && is_array( $campaign->wi_commerce_products ) )
			? array_map( 'absint', $campaign->wi_commerce_products )
			: array();
		if ( empty( $wanted ) ) {
			return 0;
		}
		$removed = 0;
		foreach ( WC()->cart->get_cart() as $key => $row ) {
			$pid = isset( $row['product_id'] ) ? absint( $row['product_id'] ) : 0;
			if ( $pid > 0 && in_array( $pid, $wanted, true ) ) {
				continue; // das Angebot selbst bleibt.
			}
			WC()->cart->remove_cart_item( $key );
			++$removed;
		}

		return $removed;
	}
}
add_action( 'woocommerce_checkout_before_order_review', 'wi_demo_clean_foreign_rows', 1 );
// Bewusst NICHT am Korb der Kundenseite (Prüfer-Fund 5).
