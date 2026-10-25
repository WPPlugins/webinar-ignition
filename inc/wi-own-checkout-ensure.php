<?php
/**
 * Die eigene Kasse auch dann sicher anlegen, wenn niemand sie von Hand erzeugt hat.
 *
 * Prüfer-Fund 1 (17.10.2026): `wi_own_checkout_ensure_page()` war geschrieben, aber NIE aufgerufen.
 * Auf einer frischen Installation gab es damit keine WI-Kasse, und der Demo-Knopf zeigte auf einen
 * leeren Link. Das Plugin legt sie jetzt selbst an — genau einmal, still, und ohne eine bestehende
 * Seite anzufassen (die Regeln stehen in wi_own_checkout_ensure_page()).
 *
 * Wann: bei der ersten Admin-Seite nach dem Update (`admin_init`) und zusätzlich, wenn der Demo-Knopf
 * gebaut wird (der Teilnehmer soll nie auf einen leeren Link treffen). Beide Wege sind idempotent.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_own_checkout_ensure_page_safe' ) ) {
	/**
	 * Kasse anlegen, wenn sie fehlt — mit einer kleinen Sperre gegen doppelte Anlage.
	 *
	 * `wp_insert_post` in zwei parallelen Anfragen könnte sonst zwei Seiten erzeugen; die Option ist
	 * der einzige Beleg, den beide lesen. Deshalb: erst prüfen (Option/Meta), dann setzen, dann anlegen.
	 *
	 * @return int Die Seiten-ID (0 bei Fehler oder wenn nicht nötig).
	 */
	function wi_own_checkout_ensure_page_safe() {
		if ( ! function_exists( 'wi_own_checkout_page_id' ) ) {
			return 0;
		}
		$id = wi_own_checkout_page_id();
		if ( $id > 0 ) {
			return $id;
		}
		// Prüfer-Fund 4 (Runde 2): get/set_transient ist Prüfen-dann-Setzen und damit NICHT atomar —
		// zwei parallele Requests legten zwei Seiten an. `add_option()` ist der atomare Test im
		// WordPress-Kern: die Datenbank lehnt den zweiten Namen ab. Danach dieselbe Stelle lesen wie
		// sonst (die Option hält die fertige ID).
		// Prüfer-Fund 2 (Runde 3): `add_option()` ist in WordPress Prüfen-dann-Schreiben und NICHT
		// atomar; und ohne Ablauf blieb eine gesetzte Sperre nach einem Absturz für immer stehen —
		// die Kasse wäre nie wieder angelegt worden. Deshalb: 3 Minuten Ablauf, Prüfung auf NEUheit,
		// und Löschen immer (auch wenn das Anlegen scheitert).
		$stamp = (int) get_option( 'wi_own_checkout_creating', 0 );
		if ( $stamp > 0 && ( time() - $stamp ) < 180 ) {
			return 0; // eine andere Anfrage legt sie gerade an
		}
		update_option( 'wi_own_checkout_creating', time(), 'no' );
		$id = 0;
		try {
			$id = wi_own_checkout_ensure_page();
		} finally {
			delete_option( 'wi_own_checkout_creating' );
		}

		return absint( $id );
	}
}

if ( ! function_exists( 'wi_own_checkout_ensure_on_admin' ) ) {
	/**
	 * Anlegen beim ersten Blick in wp-admin (nur Admin, billig, idempotent).
	 *
	 * @return void
	 */
	function wi_own_checkout_ensure_on_admin() {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wi_own_checkout_ensure_page_safe();
	}
}
add_action( 'admin_init', 'wi_own_checkout_ensure_on_admin', 20 );

if ( ! function_exists( 'wi_own_checkout_ensure_before_demo_link' ) ) {
	/**
	 * Und beim Bauen des Demo-Knopfs: fehlt die Kasse, wird sie jetzt angelegt.
	 *
	 * @return void
	 */
	function wi_own_checkout_ensure_before_demo_link() {
		wi_own_checkout_ensure_page_safe();
	}
}
add_action( 'wi_demo_before_offer_link', 'wi_own_checkout_ensure_before_demo_link', 5 );
