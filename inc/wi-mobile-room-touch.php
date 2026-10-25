<?php
/**
 * Handy: der Kaufkasten im Raum muss mit dem Daumen bedienbar sein.
 *
 * Tobias 2026-10-20: „Handy-Leiter … Knöpfe waren < 44 px." Nachgemessen am 20.10. im Raum 9403
 * (390×844, echtes Chrome): die vier Stufen-Knöpfe sind 38 px hoch, der Kaufkasten ist 214 px breit,
 * die Kasse darin 305 px — sie läuft also seitlich aus dem Kasten heraus.
 *
 * Warum das hier steht und nicht in einer CSS-Datei: die Werte, die den Kasten eng machen (Breite 60 %,
 * Höhe 200 px), setzt das Front-End-Skript als INLINE-Stil auf das Element. Eine Regel in einer
 * Stylesheet-Datei verliert dagegen; `!important` im Fuß gewinnt gegen den Nicht-important-Teil
 * (Breite) und lässt den important-Teil (Höhe) bewusst in Ruhe — die Höhe ist die Design-Entscheidung
 * „Fenster über dem Video", die Breite ist auf dem Handy nur ein Fehler.
 *
 * Nur ≤ 600 px, nur im Raum (`wi_woo_same_page_is_room_page`), nur additiv: Desktop bleibt Pixel für
 * Pixel wie vorher.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_mobile_room_touch_print' ) ) {
	/**
	 * Gibt die Handy-Regeln im Fuß aus — nur in der Raum-Seite.
	 *
	 * @return void
	 */
	function wi_mobile_room_touch_print() {
		if ( ! function_exists( 'wi_woo_same_page_is_room_page' ) || ! wi_woo_same_page_is_room_page() ) {
			return;
		}
		?>
<style id="wi-mobile-room-touch">
@media (max-width: 600px) {
	/* Stufen-Knöpfe der Leiter: mindestens 44 px hoch (Apple HIG 44 pt / Material 48 dp). */
	.webinarVideoCTA .timedUnderArea a.add_to_cart_button,
	.webinarVideoCTA .timedUnderArea .single_add_to_cart_button,
	.webinarVideoCTA .timedUnderArea button.button,
	.webinarVideoCTA .timedUnderAreaOverlay a.add_to_cart_button,
	.webinarVideoCTA .timedUnderAreaOverlay button.button {
		min-height: 44px !important;
		display: inline-flex !important;
		align-items: center !important;
		justify-content: center !important;
		box-sizing: border-box !important;
		padding: 10px 14px !important;
		line-height: 1.2 !important;
	}

	/* Der Kaufkasten darf nicht breiter sein als das Handy — 60 % von 390 px waren 234 px.
	   Nur Prozent-Kästen: eine vom Host in Pixeln gewählte Breite bleibt unangetastet. */
	.webinarVideoCTA .timedUnderArea[data-wi-cta-width-unit="percent"],
	.webinarVideoCTA .timedUnderAreaOverlay[data-wi-cta-width-unit="percent"] {
		width: 94% !important;
		max-width: 94% !important;
	}

	.webinarVideoCTA .timedUnderArea,
	.webinarVideoCTA .timedUnderAreaOverlay {
		max-width: 94% !important;
	}

	/* Die Kasse im Kasten: keine seitliche Überbreite mehr. */
	.webinarVideoCTA .timedUnderArea #wi-same-page-checkout,
	.webinarVideoCTA .timedUnderAreaOverlay #wi-same-page-checkout {
		max-width: 100% !important;
		box-sizing: border-box !important;
	}
}
</style>
		<?php
	}
}
add_action( 'wp_footer', 'wi_mobile_room_touch_print', 98 );
