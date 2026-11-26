<?php
/**
 * Spracheingabe: ein Modul, eine Ursache, ein Satz (Plan ~/.opencode/plan/spracheingabe.md, S3).
 *
 * Die Zuordnung Ursache zu Satz entscheidet assets/wi-voice-input.js (wiVoice.guide()): die
 * Reihenfolge der Zeilen steht in §5a des Plans, die erste zutreffende gewinnt. Hier stehen
 * nur die sieben Saetze und ihre Handgriffe aus §0, englisch als Quelle, als uebersetzbare
 * Texte an EINER Stelle. Kein deutscher Satz im Code.
 *
 * Der Teleprompter fuehrt seine eigene Textdomain 'wi-prompter' und holt diese sieben Paare
 * in wi_prompter_strings() herueber. Weil sie hier unter 'webinar-ignition' stehen, laedt
 * wi_prompter_apply_ui_locale() diese Domain in der gewaehlten Oberflaechensprache mit; ohne
 * das kaeme der Satz in der Site-Sprache an (gemessen 26.11.2026). Ein Umzug der Domain ist
 * ein eigener Schritt.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_voice_input_hint_strings' ) ) {
	/**
	 * Grund und Handgriff je Ursache. Schluessel = die ids aus wiVoice.cause().
	 *
	 * @return array<string,array{reason:string,action:string}>
	 */
	function wi_voice_input_hint_strings() {
		return array(
			'insecure'    => array(
				'reason' => __( 'The page is not served over HTTPS, so the microphone is blocked.', 'webinar-ignition' ),
				'action' => __( 'Open the page with https.', 'webinar-ignition' ),
			),
			'no-device'   => array(
				'reason' => __( 'No microphone is plugged in, or the computer finds none.', 'webinar-ignition' ),
				'action' => __( 'Plug in a microphone and reload the page.', 'webinar-ignition' ),
			),
			'denied'      => array(
				'reason' => __( 'The browser is not allowed to use your microphone.', 'webinar-ignition' ),
				'action' => __( 'Allow the microphone in the site settings.', 'webinar-ignition' ),
			),
			'record-only' => array(
				'reason' => __( 'Live dictation does not work in this browser, recording does.', 'webinar-ignition' ),
				'action' => __( 'Record instead, the text comes afterwards.', 'webinar-ignition' ),
			),
			'none'        => array(
				'reason' => __( 'This browser can neither listen live nor record your voice.', 'webinar-ignition' ),
				'action' => __( 'Use a different browser for dictation.', 'webinar-ignition' ),
			),
			'brave'       => array(
				'reason' => __( 'Your browser supports speech, but the service behind it is blocked.', 'webinar-ignition' ),
				'action' => __( 'Open the page in another browser.', 'webinar-ignition' ),
			),
			'no-service'  => array(
				'reason' => __( 'The speech service is not answering right now.', 'webinar-ignition' ),
				'action' => __( 'Wait a moment and start the dictation again.', 'webinar-ignition' ),
			),
		);
	}
}

if ( ! function_exists( 'wi_voice_input_sentence' ) ) {
	/**
	 * Grund und Handgriff als ein Satz, fuer Meldungen ausserhalb der Menues (S4).
	 *
	 * Dieselbe Zusammenfuegung wie voice.hint() im Modul: alle Flaechen sprechen eine Form.
	 * Die Teile sind die uebersetzbaren msgids oben, darum bleibt die eine Quelle bestehen
	 * und Loco sieht die beiden Saetze genau einmal.
	 *
	 * @param string $cause Eine id aus wiVoice.cause().
	 * @return string Satz, oder '' bei unbekannter Ursache.
	 */
	function wi_voice_input_sentence( $cause ) {
		$hints = wi_voice_input_hint_strings();
		if ( empty( $hints[ $cause ] ) ) {
			return '';
		}
		$reason = isset( $hints[ $cause ]['reason'] ) ? (string) $hints[ $cause ]['reason'] : '';
		$action = isset( $hints[ $cause ]['action'] ) ? (string) $hints[ $cause ]['action'] : '';
		if ( '' !== $reason && '' !== $action ) {
			return $reason . ' ' . $action;
		}
		return '' !== $reason ? $reason : $action;
	}
}

if ( ! function_exists( 'wi_voice_input_action_line' ) ) {
	/**
	 * Die Handlungszeile aus §0 des Plans, fuer den Raum-Hinweis (S4).
	 *
	 * Sie gehoert nicht zu einer der sieben Ursachen: sie sagt, was der Host mit dem Hinweis
	 * tun kann, wenn Live-Erkennung hier nicht geht.
	 *
	 * @return string
	 */
	function wi_voice_input_action_line() {
		return __( 'Switch to a browser with live recognition, or record your dictation.', 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_voice_input_enqueue' ) ) {
	/**
	 * Das eine Modul fuer alle Flaechen anmelden und laden.
	 *
	 * Idempotent, damit jede Flaeche es ohne Absprache laden kann. Der Handle ist die
	 * Abhaengigkeit der Flaeche, damit das Modul vor ihrem Skript laeuft.
	 *
	 * @return string Skript-Handle.
	 */
	function wi_voice_input_enqueue() {
		$handle = 'wi-voice-input';
		if ( ! wp_script_is( $handle, 'registered' ) ) {
			$version = function_exists( 'wi_fingerprint_asset_version' )
				? wi_fingerprint_asset_version( 'assets/wi-voice-input.js' )
				: ( defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1' );
			wp_register_script(
				$handle,
				WEBINARIGNITION_URL . 'assets/wi-voice-input.js',
				array(),
				$version,
				true
			);
		}
		wp_enqueue_script( $handle );
		return $handle;
	}
}
