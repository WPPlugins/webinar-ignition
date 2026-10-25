<?php
/**
 * Der Demo-Kauf in der KASSE — die Zahlarten-Zeile, wenn der Warenkorb nichts kostet.
 *
 * Gemessen 2026-10-17 (Room 9403, Stufe 1 = 0 $): `WC()->cart->needs_payment()` ist FALSE, und
 * WooCommerce druckt dann den GANZEN Zahlarten-Block nicht
 * (templates/checkout/payment.php: „if ( WC()->cart && WC()->cart->needs_payment() ) :").
 * Deshalb war die Liste in der WI-Kasse leer — obwohl die Demo-Zahlart verfügbar war. Das ist
 * WooCommerces eigene Regel (kostenlose Bestellung braucht keine Zahlart) und bleibt für echte
 * Kunden unangetastet.
 *
 * Für den DEMO-Kauf ist die Zeile trotzdem nötig: der Teilnehmer soll den Weg durchklicken
 * („Demo-Kauf starten" → Bestellung), und der Merker hängt an genau dieser Zeile. Deshalb wird sie
 * im Demo-Zustand VOR den Absende-Knopf gesetzt — ein `<li>` mit einem `<input>` desselben Namens
 * (`payment_method=wi_demo`), also dieselbe Schnittstelle, die die Kasse sonst von sich aus benutzt.
 *
 * Was das NICHT tut: es erfindet keine Zahlart (die Klasse in inc/wi-demo-purchase.php bleibt die
 * einzige Quelle), es bucht nichts, und es ändert für einen Kunden ohne Demo-Merker keinen einzigen
 * Bytes dieser Kasse.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_demo_zero_price_row' ) ) {
	/**
	 * Die Demo-Zeile im Kassenformular, wenn der Warenkorb 0 kostet und der Demo-Merker steht.
	 *
	 * @return void
	 */
	function wi_demo_zero_price_row() {
		if ( ! function_exists( 'WC' ) || ! is_object( WC() ) || ! is_object( WC()->cart ) ) {
			return;
		}
		if ( ! wi_demo_is_active_for_request() ) {
			return;
		}
		if ( ! ( wi_demo_session_is_on() || wi_demo_intent_get() ) ) {
			return;
		}
		if ( ! class_exists( 'WI_Demo_Gateway' ) ) {
			return;
		}
		// Ist die echte Liste da, hat WooCommerce die Zeile selbst gedruckt — dann nichts doppeln.
		if ( WC()->cart->needs_payment() ) {
			return;
		}
		$gateway = new WI_Demo_Gateway();
		if ( ! $gateway->is_available() ) {
			return;
		}
		?>
		<ul class="wc_payment_methods payment_methods methods wi-demo-zero-price" aria-label="<?php esc_attr_e( 'Payment methods', 'webinar-ignition' ); ?>">
			<li class="wc_payment_method payment_method_wi_demo" data-wi-demo-method="1">
				<input id="payment_method_wi_demo" type="radio" class="input-radio" name="payment_method" value="wi_demo" checked="checked" />
				<label for="payment_method_wi_demo"><?php echo esc_html( $gateway->get_title() ); ?></label>
				<div class="payment_box payment_method_wi_demo">
					<p><?php echo esc_html( $gateway->get_description() ); ?></p>
				</div>
			</li>
		</ul>
		<?php
	}
}
add_action( 'woocommerce_review_order_before_submit', 'wi_demo_zero_price_row', 5 );
