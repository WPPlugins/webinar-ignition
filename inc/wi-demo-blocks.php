<?php
/**
 * Der Demo-Kauf in der Block-Kasse — Merker, Hinweis, Zahlarten-Schnitt.
 *
 * Gemessen 2026-10-17 (Cloudways, Raum 9403): die Kasse der Seite ist der Checkout-BLOCK. Dort
 * baut der Browser die Bestellung zusammen; PHP ist nicht die letzte Instanz. Inhalte kommen über
 * Slot-Fills (laut WooCommerce-Doku ausdrücklich „experimental", eigenes ES-Modul) oder über
 * `registerCheckoutFilters`. Deshalb setzt dieser Schritt das, was unabhängig davon gilt:
 *
 *   - Route `wi_demo_toggle` (login-frei, Nonce, nur in einer Demo-Kampagne): der Knopf im Raum und
 *     der Knopf in der Kasse sprechen dieselbe Wahrheit — eine Wahrheit, zwei Türen,
 *   - ein Hinweis im Warenkorb und über der Kasse, solange der Demo-Zustand steht,
 *   - im Demo-Zustand bleiben die Zahlarten gesperrt (`woocommerce_available_payment_gateways`):
 *     ein Klick kann keine echte Zahlung auslösen, solange die Demo läuft.
 *
 * Was NICHT hier ist und im nächsten Schritt kommt: der Demo-Knopf IN der Block-Kasse. Das ist ein
 * eigenes ES-Modul gegen die Slot-API von WooCommerce; ein PHP-Shortcut dafür existiert nicht
 * („Available slot fills", developer.woocommerce.com, heute abgerufen).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_demo_toggle_ajax' ) ) {
	/**
	 * Demo an/aus (AJAX, login-frei, Nonce, nur in einer Demo-Kampagne).
	 *
	 * @return void
	 */
	function wi_demo_toggle_ajax() {
		check_ajax_referer( 'webinarignition_ajax_nonce', 'nonce' );
		if ( ! function_exists( 'wi_demo_is_active_for_request' ) || ! wi_demo_is_active_for_request() ) {
			wp_send_json_error( array( 'message' => 'demo_not_available' ), 403 );
		}
		$on = isset( $_POST['on'] ) ? ( '1' === (string) wp_unslash( $_POST['on'] ) ) : true; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce oben geprüft.
		wi_demo_intent_set( $on );
		wi_demo_session_set( $on );
		wp_send_json_success( array( 'active' => $on ) );
	}
}
add_action( 'wp_ajax_wi_demo_toggle', 'wi_demo_toggle_ajax' );
add_action( 'wp_ajax_nopriv_wi_demo_toggle', 'wi_demo_toggle_ajax' );

if ( ! function_exists( 'wi_demo_shop_notice' ) ) {
	/**
	 * Der Hinweis im Warenkorb und über der Kasse.
	 *
	 * Im Block-Warenkorb ist `wc_add_notice` nur „partially supported" (WooCommerce-Doku, heute) —
	 * es erscheint beim Aufbau der Seite. Für einen Hinweis ist das der richtige Moment.
	 *
	 * @return void
	 */
	function wi_demo_shop_notice() {
		if ( ! function_exists( 'WC' ) || ! is_object( WC() ) ) {
			return;
		}
		if ( ! function_exists( 'wi_demo_session_is_on' ) || ! wi_demo_session_is_on() ) {
			return;
		}
		$off = remove_query_arg( 'wi_demo' );
		$off = add_query_arg( 'wi_demo', '0', $off );
		$msg = esc_html__( 'Demo-Kauf: keine Zahlung, keine E-Mail, kein Umsatz.', 'webinar-ignition' )
			. ' <a href="' . esc_url( $off ) . '">' . esc_html__( 'Demo beenden', 'webinar-ignition' ) . '</a>';
		if ( function_exists( 'wc_print_notice' ) ) {
			wc_print_notice( wp_kses_post( $msg ), 'notice' );
		}
	}
}
add_action( 'woocommerce_before_cart', 'wi_demo_shop_notice', 5 );
add_action( 'woocommerce_before_checkout_form', 'wi_demo_shop_notice', 5 );

if ( ! function_exists( 'wi_demo_payment_allowed' ) ) {
	/**
	 * Während des Demo-Laufs ist keine Zahlart wählbar.
	 *
	 * Eine leere Liste heisst in WooCommerce: es gibt nichts zu zahlen — die Kasse kann keine echte
	 * Zahlung beginnen. Die Demo-Zeile fügt sich erst mit dem Slot-Fill wieder hinzu.
	 *
	 * @param array $gateways Zahlarten.
	 * @return array Leer, solange der Demo-Merker steht.
	 */
	function wi_demo_payment_allowed( $gateways ) {
		if ( ! is_array( $gateways ) || ! function_exists( 'wi_demo_session_is_on' ) || ! wi_demo_session_is_on() ) {
			return $gateways;
		}
		// Prüfer-Fund 3 (2026-10-17): Die Sperre galt mit dem Sitzungs-Merker ALLEIN — nach einem
		// abgebrochenen Demo-Lauf war jede echte Kasse „ohne Zahlart". Sie gilt deshalb nur, solange
		// auf DIESER Seite ein Demo-Kauf überhaupt verkaufsfähig ist (Demo-Zeile vorhanden).
		if ( ! function_exists( 'wi_demo_is_active_for_request' ) || ! wi_demo_is_active_for_request() ) {
			return $gateways;
		}
		// Gemessen 2026-10-17: `array()` sperrt AUCH die Demo selbst — und WooCommerce baut den
		// Zahlarten-Block dann gar nicht mehr, der Demo-Knopf hätte keinen Platz. Die Sperre gilt
		// deshalb für alles AUSSER der Demo: eine echte Zahlart kann so nie angeklickt werden.
		return isset( $gateways['wi_demo'] ) ? array( 'wi_demo' => $gateways['wi_demo'] ) : array();
	}
}
add_filter( 'woocommerce_available_payment_gateways', 'wi_demo_payment_allowed', 20 );
