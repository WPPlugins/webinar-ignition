<?php
/**
 * Browser-Hinweis fuer den Gastgeber (Tobias 2026-11-10).
 *
 * Warum es das gibt: drei Dinge, die der Gastgeber live braucht, gibt es nur in Chrome und
 * Edge. Spracheingabe (Diktat) und der Wort-Mitlauf im Teleprompter brauchen die
 * Spracherkennung des Browsers, und Ton beim Bildschirm-Teilen gibt es nur, wenn ein
 * Browser-Tab geteilt wird. Safari und Firefox koennen keines der drei (gemessen 10.11.2026:
 * Fenster und ganzer Bildschirm tragen in keinem Browser Ton, auf dem Mac auch kein
 * Systemaudio). Wer das erst im Webinar merkt, steht vor 12 Teilnehmern ohne Ton.
 *
 * Zwei Orte, eine Messung: die Zeile im Pre-Flight (wp-admin, direkt unter der Pruefliste)
 * und der Kasten im Live-Raum (inc/wi-live-screen-share-hint.php). Beide lesen dieselbe
 * Erkennung aus assets/wi-browser-hint.js, damit sie sich nie widersprechen.
 *
 * Die Erkennung ist bewusst im Browser und nicht am Server: der User-Agent ist eingefroren
 * und sagt bei Chrome auf Android seit Chrome 110 immer "Android 10; K". Was der Browser
 * kann, weiss nur der Browser.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_browser_hint_texts' ) ) {
	/**
	 * Die vier Texte, je Ort zwei. Englisch ist die Quellsprache, alles andere kommt ueber
	 * den Relay (inc/wi-language-relay.php).
	 *
	 * @return array
	 */
	function wi_browser_hint_texts() {
		return array(
			'preflightGood' => __( 'You\'re in the right browser. Voice input, the teleprompter following your words and sound while sharing all work here. You can start.', 'webinar-ignition' ),
			'preflightBad'  => __( 'Three things you need live don\'t work in this browser: voice input, the teleprompter following your words, and sound while sharing. Chrome and Edge do all three. Run this check there before you go live.', 'webinar-ignition' ),
			/* translators: the button in Chrome's sharing dialog. In German Chrome it reads "Tab-Audio teilen", in German Edge "Tab-Audio teilen". */
			'roomOk'        => __( 'Sound while sharing: pick the tab you want to show, then tick the box for tab audio at the bottom left of the picker.', 'webinar-ignition' ),
			'roomNo'        => __( 'No sound comes through when you share in this browser. Open the room in Chrome or Edge and share the tab there.', 'webinar-ignition' ),
		);
	}
}

if ( ! function_exists( 'wi_browser_hint_assets' ) ) {
	/**
	 * CSS + JS bereitstellen, Texte mitgeben. Mehrfachaufruf ist harmlos.
	 *
	 * @return void
	 */
	function wi_browser_hint_assets() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		$ver     = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1';
		$ver_js  = $ver;
		$ver_css = $ver;
		// Die beiden Dateien aendern sich auch durch chirurgische Patches auf Kundenseiten,
		// deshalb die Dateizeit als Version (dieselbe Ueberlegung wie im Raum-Hinweis).
		if ( defined( 'WEBINARIGNITION_PATH' ) ) {
			$path_js  = WEBINARIGNITION_PATH . 'assets/wi-browser-hint.js';
			$path_css = WEBINARIGNITION_PATH . 'assets/wi-browser-hint.css';
			if ( is_readable( $path_js ) ) {
				$ver_js = (string) filemtime( $path_js );
			}
			if ( is_readable( $path_css ) ) {
				$ver_css = (string) filemtime( $path_css );
			}
		}

		wp_enqueue_style(
			'wi-browser-hint',
			WEBINARIGNITION_URL . 'assets/wi-browser-hint.css',
			array(),
			$ver_css
		);
		wp_enqueue_script(
			'wi-browser-hint',
			WEBINARIGNITION_URL . 'assets/wi-browser-hint.js',
			array(),
			$ver_js,
			true
		);
		wp_localize_script(
			'wi-browser-hint',
			'wiBrowserHintI18n',
			wi_browser_hint_texts()
		);
	}
}

if ( ! function_exists( 'wi_browser_hint_render' ) ) {
	/**
	 * Platzhalter ausgeben. Das Script waehlt Text und Farbe, weil nur der Browser weiss,
	 * welcher Browser er ist.
	 *
	 * @param string $context 'preflight' (wp-admin) oder 'room' (Live-Raum).
	 * @param int    $webinar_id Kampagne, fuer den Merker je Webinar im Raum.
	 * @return void
	 */
	function wi_browser_hint_render( $context = 'preflight', $webinar_id = 0 ) {
		$context = ( 'room' === $context ) ? 'room' : 'preflight';
		wi_browser_hint_assets();
		printf(
			'<div class="wi-bh wi-bh--%1$s" data-wi-browser-hint="%1$s" data-webinar="%2$d" hidden><span class="wi-bh__badge"></span><span class="wi-bh__text"></span></div>',
			esc_attr( $context ),
			(int) $webinar_id
		);
	}
}

if ( ! function_exists( 'wi_browser_hint_admin_assets' ) ) {
	/**
	 * Im wp-admin nur auf der Webinar-Seite laden, damit andere Seiten nichts dazubekommen.
	 *
	 * @return void
	 */
	function wi_browser_hint_admin_assets() {
		$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'webinarignition-dashboard' !== $page ) {
			return;
		}
		wi_browser_hint_assets();
	}
}
add_action( 'admin_enqueue_scripts', 'wi_browser_hint_admin_assets', 30 );
