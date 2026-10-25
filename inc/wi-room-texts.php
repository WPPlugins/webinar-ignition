<?php
/**
 * Der Kaufkasten spricht Teilnehmer-Sprache — auch wenn WooCommerce keine Übersetzung mitbringt.
 *
 * Gemessen 2026-10-17/18 (WI-Kasse, echter Safari): das Fenster läuft deutsch („Kasse im Webinar",
 * „Zwischensumme", „Zahlungspflichtig bestellen"), aber über dem Kaufkasten stand „Your order".
 * Ursache: dieser Text kommt aus Woos eigener Sprachdatei, und die hängt an der BILDSCHIRM-Sprache
 * des angemeldeten Host-Benutzers (WooCommerce macht das bewusst so). Im Teilnehmer-Fenster gibt es
 * diesen Benutzer nicht — dann bleibt der Text englisch, obwohl der ganze Kaufweg deutsch ist.
 *
 * Die Zeile hier nimmt deshalb ZUERST unsere Fassung, dann Woos. Auf einer englischen Kampagne
 * liefert die Bedingung bereits den englischen Text — dort bleibt alles wie es war.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_room_heading_text' ) ) {
	/**
	 * Die eine Überschrift über unserem Kaufkasten.
	 *
	 * Filter `wi_participant_text` (Tobias-Wunsch „auch anderes mit übersetzen"): der Host kann
	 * jeden Teilnehmer-Text umstellen, ohne Code.
	 *
	 * @return string
	 */
	function wi_room_heading_text() {
		$own = __( 'Deine Bestellung', 'webinar-ignition' );
		$woo = __( 'Your order', 'woocommerce' );

		// Die KAMPAGNE entscheidet (webinar_lang), nicht die Bildschirm-Sprache des Besuchers:
		// gemessen 18.10.2026 — die Staging-Seite läuft en_US, die Kampagne ist de_DE; so stand
		// „Your order" in einem deutschen Kaufweg. Deutsch → unsere Fassung, sonst Woos.
		$german = wi_room_is_german_campaign();
		if ( ! $german && wi_woo_same_page_campaign_for_request_is_missing() ) {
			$german = wi_room_is_german();
		}
		$text = $german ? $own : $woo;

		return (string) apply_filters( 'wi_participant_text', $text, 'order_heading' );
	}
}

if ( ! function_exists( 'wi_room_is_german' ) ) {
	/**
	 * Läuft der Teilnehmer-Text gerade auf Deutsch?
	 *
	 * @return bool
	 */
	function wi_room_is_german() {
		$locale = function_exists( 'determine_locale' ) ? (string) determine_locale() : (string) get_locale();

		return 0 === strpos( strtolower( $locale ), 'de' );
	}
}

if ( ! function_exists( 'wi_woo_same_page_campaign_for_request_is_missing' ) ) {
	/**
	 * Gibt es in dieser Anfrage keine Kampagne? (Bestellbestätigung, Konto-Seite, Ajax-Antworten)
	 *
	 * @return bool
	 */
	function wi_woo_same_page_campaign_for_request_is_missing() {
		if ( ! function_exists( 'wi_woo_same_page_campaign_for_request' ) ) {
			return true;
		}
		$campaign = wi_woo_same_page_campaign_for_request();

		return ! ( is_object( $campaign ) && ! empty( $campaign->webinar_lang ) );
	}
}

if ( ! function_exists( 'wi_room_is_german_campaign' ) ) {
	/**
	 * Läuft die Kampagne dieser Anfrage auf Deutsch? (Quelle: webinar_lang der Kampagne)
	 *
	 * @return bool
	 */
	function wi_room_is_german_campaign() {
		if ( ! function_exists( 'wi_woo_same_page_campaign_for_request' ) ) {
			return false;
		}
		$campaign = wi_woo_same_page_campaign_for_request();
		if ( ! is_object( $campaign ) || empty( $campaign->webinar_lang ) ) {
			return false;
		}

		return 0 === strpos( strtolower( (string) $campaign->webinar_lang ), 'de' );
	}
}
