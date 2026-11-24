<?php
/**
 * Browser-Hinweis fuer den Gastgeber (Tobias 2026-11-10, Fassung 12.11.2026).
 *
 * Warum es das gibt: Ton beim Bildschirm-Teilen gibt es nur in Chromium, nur beim Teilen eines
 * Browser-Tabs und nur mit gesetztem Haekchen. Wer das erst im Webinar merkt, steht vor
 * Teilnehmern ohne Ton. Deshalb eine Zeile im Pre-Flight und derselbe Inhalt im Live-Raum.
 *
 * Aussehen (Tobias 12.11.2026, Variante A): vorne ein Abzeichen mit dem Browser-Namen, dann
 * genau ein Satz, rechts ein Knopf "Verstanden". Kein zweiter Satz, kein Link, keine Adresse.
 *
 * Merker je Konto und Browser (Plan §10 Punkt 4c): der Client bildet eine Kennung aus
 * Browser-Name und gemessenen Faehigkeiten. Der Server haelt die gesehenen Kennungen in einem
 * der acht vorhandenen Merker: im Pre-Flight `[kennung => zeit]`, im Raum
 * `[webinarId => [kennung => zeit]]`, je hoechstens 12. Beim Zeichnen schickt der Server die
 * Kennungen als data-Attribut mit, das Script vergleicht mit der eigenen. Wechselt der Host
 * Safari → Firefox → Chrome, ist jede Kennung neu, also erscheint der Satz je einmal.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_browser_hint_texts' ) ) {
	/**
	 * Englisch ist die Quelle; alles andere kommt ueber den Relay (inc/wi-language-relay.php).
	 *
	 * @return array
	 */
	function wi_browser_hint_texts() {
		return array(
			'lineShare'   => __( 'Screen sharing', 'webinar-ignition' ),
			'lineAudio'   => __( 'Audio while sharing', 'webinar-ignition' ),
			'lineFollow'  => __( 'Word tracking in the teleprompter', 'webinar-ignition' ),
			'lineSpeech'  => __( 'Live speech input', 'webinar-ignition' ),
			'leadNo'      => __( '%s can\'t:', 'webinar-ignition' ),
			'actionLine'  => wi_voice_input_action_line(),
			'lineHttps'   => __( 'The page is not served over HTTPS, so the microphone is blocked.', 'webinar-ignition' ),
			'dismiss'     => __( 'Got it', 'webinar-ignition' ),
		);
	}
}

if ( ! function_exists( 'wi_browser_hint_seen_key' ) ) {
	/**
	 * Meta-Schluessel der beiden Merker.
	 *
	 * @param string $context 'preflight' oder 'room'.
	 * @return string
	 */
	function wi_browser_hint_seen_key( $context ) {
		return ( 'room' === $context ) ? 'wi_browser_hint_room_seen' : 'wi_browser_hint_preflight_seen';
	}
}

if ( ! function_exists( 'wi_browser_hint_seen_map' ) ) {
	/**
	 * Welche Browser-Kennungen hat dieses Konto an diesem Ort schon gesehen?
	 *
	 * @param string $context    'preflight' oder 'room'.
	 * @param int    $webinar_id Kampagne (nur im Raum).
	 * @return array Kennung => Zeitstempel.
	 */
	function wi_browser_hint_seen_map( $context, $webinar_id = 0 ) {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			// Ohne Konto gibt es keinen Merker; der Client faellt auf localStorage zurueck.
			return array();
		}
		$raw = get_user_meta( $user_id, wi_browser_hint_seen_key( $context ), true );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		if ( 'room' === $context ) {
			$key = (string) (int) $webinar_id;
			$map = isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ? $raw[ $key ] : array();
			return $map;
		}
		return $raw;
	}
}

if ( ! function_exists( 'wi_browser_hint_clean_kennung' ) ) {
	/**
	 * Kennung aus dem Browser: Name, Faehigkeiten und ein kurzer Hash, getrennt durch "|".
	 * Hier nur pruefen, nicht bauen.
	 *
	 * @param string $kennung Rohwert aus dem Request.
	 * @return string Leer, wenn nichts Brauchbares ankommt.
	 */
	function wi_browser_hint_clean_kennung( $kennung ) {
		$kennung = preg_replace( '/[^A-Za-z0-9|:._-]/', '', (string) $kennung );
		return substr( (string) $kennung, 0, 80 );
	}
}

if ( ! function_exists( 'wi_browser_hint_remember' ) ) {
	/**
	 * Eine Kennung merken. Hoechstens 12 je Webinar, hoechstens 12 Webinare je Konto:
	 * der Merker soll nicht unbegrenzt wachsen.
	 *
	 * @param string $context    'preflight' oder 'room'.
	 * @param int    $webinar_id Kampagne (nur im Raum).
	 * @param string $kennung    Kennung aus dem Browser.
	 * @return void
	 */
	function wi_browser_hint_remember( $context, $webinar_id, $kennung ) {
		$user_id = get_current_user_id();
		$kennung = wi_browser_hint_clean_kennung( $kennung );
		if ( $user_id <= 0 || '' === $kennung ) {
			return;
		}
		$meta_key = wi_browser_hint_seen_key( $context );
		$raw      = get_user_meta( $user_id, $meta_key, true );
		$raw      = is_array( $raw ) ? $raw : array();

		if ( 'room' !== $context ) {
			$raw[ $kennung ] = time();
			// Neueste 12 behalten.
			arsort( $raw );
			$raw = array_slice( $raw, 0, 12, true );
			update_user_meta( $user_id, $meta_key, $raw );
			return;
		}

		$wid = (string) (int) $webinar_id;
		if ( '' === $wid || '0' === $wid ) {
			return;
		}
		$map = isset( $raw[ $wid ] ) && is_array( $raw[ $wid ] ) ? $raw[ $wid ] : array();
		$map[ $kennung ] = time();
		arsort( $map );
		$raw[ $wid ] = array_slice( $map, 0, 12, true );

		// Neueste 12 Webinare behalten.
		$latest = array();
		foreach ( $raw as $id => $entries ) {
			$times       = is_array( $entries ) ? array_values( $entries ) : array();
			$latest[ $id ] = $times ? max( $times ) : 0;
		}
		arsort( $latest );
		$raw = array_intersect_key( $raw, array_slice( $latest, 0, 12, true ) );

		update_user_meta( $user_id, $meta_key, $raw );
	}
}

if ( ! function_exists( 'wi_browser_hint_ajax_seen' ) ) {
	/**
	 * Der Client meldet, dass er den Satz gezeigt hat. Kein Redirect, der Raum bleibt offen.
	 *
	 * @return void
	 */
	function wi_browser_hint_ajax_seen() {
		check_ajax_referer( 'wi_browser_hint_seen', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'reason' => 'not_logged_in' ), 403 );
		}
		$context = isset( $_POST['context'] ) ? sanitize_key( (string) wp_unslash( $_POST['context'] ) ) : 'preflight';
		$context = ( 'room' === $context ) ? 'room' : 'preflight';
		$webinar = isset( $_POST['webinar'] ) ? (int) $_POST['webinar'] : 0;
		$kennung = isset( $_POST['kennung'] ) ? wi_browser_hint_clean_kennung( wp_unslash( $_POST['kennung'] ) ) : '';
		if ( '' === $kennung ) {
			wp_send_json_error( array( 'reason' => 'missing_kennung' ), 400 );
		}
		wi_browser_hint_remember( $context, $webinar, $kennung );
		wp_send_json_success( array( 'remembered' => true ) );
	}
}
add_action( 'wp_ajax_wi_browser_hint_seen', 'wi_browser_hint_ajax_seen' );

if ( ! function_exists( 'wi_browser_hint_assets' ) ) {
	/**
	 * CSS + JS bereitstellen, Texte und den Meldeweg mitgeben. Mehrfachaufruf ist harmlos.
	 *
	 * @return void
	 */
	function wi_browser_hint_assets() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		$ver       = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1';
		$ver_js    = $ver;
		$ver_css   = $ver;
		$ver_voice = $ver;
		// Die Dateien aendern sich auch durch chirurgische Patches auf Kundenseiten,
		// deshalb die Dateizeit als Version (dieselbe Ueberlegung wie im Raum-Hinweis).
		if ( defined( 'WEBINARIGNITION_PATH' ) ) {
			$path_js    = WEBINARIGNITION_PATH . 'assets/wi-browser-hint.js';
			$path_css   = WEBINARIGNITION_PATH . 'assets/wi-browser-hint.css';
			$path_voice = WEBINARIGNITION_PATH . 'assets/wi-voice-input.js';
			if ( is_readable( $path_js ) ) {
				$ver_js = (string) filemtime( $path_js );
			}
			if ( is_readable( $path_css ) ) {
				$ver_css = (string) filemtime( $path_css );
			}
			if ( is_readable( $path_voice ) ) {
				$ver_voice = (string) filemtime( $path_voice );
			}
		}

		wp_enqueue_style(
			'wi-browser-hint',
			WEBINARIGNITION_URL . 'assets/wi-browser-hint.css',
			array(),
			$ver_css
		);
		wp_enqueue_script(
			'wi-voice-input',
			WEBINARIGNITION_URL . 'assets/wi-voice-input.js',
			array(),
			$ver_voice,
			true
		);
		wp_enqueue_script(
			'wi-browser-hint',
			WEBINARIGNITION_URL . 'assets/wi-browser-hint.js',
			array( 'wi-voice-input' ),
			$ver_js,
			true
		);
		$data           = wi_browser_hint_texts();
		$data['ajaxUrl'] = admin_url( 'admin-ajax.php' );
		$data['nonce']   = wp_create_nonce( 'wi_browser_hint_seen' );
		wp_localize_script( 'wi-browser-hint', 'wiBrowserHintI18n', $data );
	}
}

if ( ! function_exists( 'wi_browser_hint_render' ) ) {
	/**
	 * Platzhalter ausgeben. Text und Sichtbarkeit entscheidet das Script, weil nur der Browser
	 * weiss, welche Kennung er hat.
	 *
	 * @param int $webinar_id Kampagne; im Pre-Flight nur zur Anzeige, der Merker zaehlt je Konto.
	 * @return void
	 */
	function wi_browser_hint_render( $webinar_id = 0 ) {
		if ( ! is_user_logged_in() ) {
			return;
		}
		wi_browser_hint_assets();
		$seen = array_keys( wi_browser_hint_seen_map( 'preflight' ) );
		printf(
			'<div class="wi-bh" data-wi-browser-hint="preflight" data-webinar="%1$d" data-wi-seen="%2$s" hidden>'
			. '<span class="wi-bh__badge"></span>'
			. '<p class="wi-bh__lead"></p>'
			. '<ul class="wi-bh__list"></ul>'
			. '<p class="wi-bh__action"></p>'
			. '<button type="button" class="wi-bh__ok"></button>'
			. '</div>',
			(int) $webinar_id,
			esc_attr( implode( ',', $seen ) )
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
