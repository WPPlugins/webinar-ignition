<?php
/**
 * WI Agent — der Übergabe-Schlüssel (Stück 4, 2026-11-21).
 *
 * Warum ein Schlüssel und keine lange Adresse: die letzte Antwort einer Support-Sitzung soll im
 * Studio landen, ohne dass der Satz in einer URL steht, die in Verläufen, Logs und Lesezeichen
 * hängen bleibt. Deshalb:
 *
 *   - Ein zufälliger Schlüssel (16 Bytes, 32 Hex-Zeichen) trägt den Text.
 *   - Der Wert liegt in einem Transient JE SCHLÜSSEL, nicht je Benutzer. Ein zweiter Auftrag
 *     überschreibt den ersten sonst, und der Host landet im falschen Gespräch.
 *   - 30 Minuten Leben, einmal einlösbar, an den Benutzer gebunden.
 *   - Der Text ist auf 4.000 Zeichen gekappt: eine Zusammenfassung, kein Verlauf.
 *
 * Ein zweiter Aufruf findet nichts. Das ist die gewollte Antwort, nicht ein Fehler: die
 * Oberfläche sagt dann "Der Übergabestand ist abgelaufen" statt ein leeres Studio zu öffnen.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_AGENT_TASK_TTL' ) ) {
	// 30 Minuten: lang genug für einen Klick, kurz genug, dass ein vergessener Schlüssel
	// nichts mehr trägt.
	define( 'WI_AGENT_TASK_TTL', 30 * MINUTE_IN_SECONDS );
}

if ( ! defined( 'WI_AGENT_TASK_TEXT_MAX' ) ) {
	define( 'WI_AGENT_TASK_TEXT_MAX', 4000 );
}

if ( ! function_exists( 'wi_agent_task_text_clip' ) ) {
	/**
	 * Den Text auf die Grenze kappen. mb_substr, wenn mbstring da ist; sonst substr. Schneidet
	 * nie mitten in einem UTF-8-Zeichen, wenn mbstring vorhanden ist.
	 *
	 * @param string $text  Rohtext.
	 * @param int    $limit Zeichen.
	 * @return string
	 */
	function wi_agent_task_text_clip( $text, $limit = WI_AGENT_TASK_TEXT_MAX ) {
		$text  = trim( (string) $text );
		$limit = (int) $limit;
		if ( $limit < 1 ) {
			return '';
		}
		if ( function_exists( 'mb_substr' ) && function_exists( 'mb_strlen' ) ) {
			if ( mb_strlen( $text, 'UTF-8' ) > $limit ) {
				return (string) mb_substr( $text, 0, $limit, 'UTF-8' );
			}
			return $text;
		}
		return ( substr( $text, 0, $limit ) );
	}
}

if ( ! function_exists( 'wi_agent_task_key_is_valid' ) ) {
	/**
	 * Nur unser eigenes Format darf einen Transient-Namen bilden. Alles andere wird abgewiesen,
	 * bevor es die Datenbank berührt.
	 *
	 * @param string $key Schlüssel.
	 * @return bool
	 */
	function wi_agent_task_key_is_valid( $key ) {
		return is_string( $key ) && 1 === preg_match( '/^[a-f0-9]{32}$/', $key );
	}
}

if ( ! function_exists( 'wi_agent_task_create' ) ) {
	/**
	 * Einen Auftrag ablegen und den Schlüssel zurückgeben.
	 *
	 * Leerer Text ergibt einen leeren Schlüssel: es gibt nichts zu übergeben, und ein leerer
	 * Studio-Start wäre schlimmer als kein Knopf.
	 *
	 * @param string $text        Die letzte Antwort oder Zusammenfassung.
	 * @param int    $campaign_id Kampagne, zu der der Auftrag gehört (0 = keine).
	 * @param int    $user_id     Besitzer des Schlüssels.
	 * @return string 32 Hex-Zeichen oder ''.
	 */
	function wi_agent_task_create( $text, $campaign_id = 0, $user_id = 0, $facts = array(), $rating = 0 ) {
		$text = wi_agent_task_text_clip( $text );
		if ( '' === $text ) {
			return '';
		}
		try {
			$key = bin2hex( random_bytes( 16 ) );
		} catch ( Exception $wi_task_random_error ) {
			// Kein Zufall, kein Schlüssel. Lieber ein ehrliches Nein als ein ratbarer Name.
			return '';
		}
		$value = array(
			'text'     => $text,
			'campaign' => absint( $campaign_id ),
			'user'     => absint( $user_id ),
			'created'  => time(),
		);
		// DASSELBE BUENDEL WIE DER LINK-WEG (Tobias 2026-11-28, Fluss Schritt 10): der Mini
		// traegt denselben Inhalt wie Prompter und MCP, nur als 30-Minuten-Auftrag statt als
		// 7-Tage-Schluessel. Fehlt der Bauer, bleibt der alte Auftrag intakt (nur ohne bundle).
		if ( function_exists( 'wi_flow_handoff_bundle' ) ) {
			$bundle = wi_flow_handoff_bundle( is_array( $facts ) ? $facts : array(), $text, (int) $rating );
			if ( is_array( $bundle ) ) {
				$bundle['format']     = 'wi-handoff/1';
				$bundle['carrier']    = 'task';
				$bundle['expires_in'] = WI_AGENT_TASK_TTL;
				$value['bundle']      = $bundle;
			}
		}
		set_transient( 'wi_agent_task_' . $key, $value, WI_AGENT_TASK_TTL );
		return $key;
	}
}

if ( ! function_exists( 'wi_agent_task_take' ) ) {
	/**
	 * Den Auftrag einlösen. Genau einmal.
	 *
	 * Reihenfolge ist Absicht: erst lesen, dann den Besitzer prüfen, dann löschen, dann
	 * zurückgeben. Ein fremder Benutzer mit dem Schlüssel zerstört den Auftrag NICHT (er wird
	 * nicht gelöscht), er bekommt nur ein Nein.
	 *
	 * @param string $key     Schlüssel.
	 * @param int    $user_id Der angemeldete Benutzer.
	 * @return array{ok:bool,text?:string,campaign?:int,bundle?:array,format?:string,carrier?:string,reason?:string}
	 */
	function wi_agent_task_take( $key, $user_id = 0 ) {
		$key     = strtolower( trim( (string) $key ) );
		$user_id = absint( $user_id );
		if ( ! wi_agent_task_key_is_valid( $key ) ) {
			return array( 'ok' => false, 'reason' => 'invalid' );
		}
		$name  = 'wi_agent_task_' . $key;
		$value = get_transient( $name );
		if ( ! is_array( $value ) || empty( $value['text'] ) ) {
			// Unbekannt und abgelaufen sind hier derselbe Zustand: es gibt nichts mehr zu holen.
			return array( 'ok' => false, 'reason' => 'expired' );
		}
		if ( $user_id < 1 || (int) $value['user'] !== $user_id ) {
			return array( 'ok' => false, 'reason' => 'user_mismatch' );
		}
		delete_transient( $name );
		$out = array(
			'ok'       => true,
			'text'     => (string) $value['text'],
			'campaign' => isset( $value['campaign'] ) ? (int) $value['campaign'] : 0,
		);
		// Die Form ist dieselbe wie beim Link-Weg (Fluss Schritt 10). Der Studio-Empfaenger
		// liest `bundle.facts`; fehlt sie (alte Auftraege), bleibt der Text der einzige Inhalt.
		if ( isset( $value['bundle'] ) && is_array( $value['bundle'] ) ) {
			$out['bundle']  = $value['bundle'];
			$out['format']  = 'wi-handoff/1';
			$out['carrier'] = 'task';
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_agent_task_rest_permission' ) ) {
	/**
	 * Rechte und Nonce für die eine Route. manage_options wie jede Agent-Route, dazu die
	 * ausdrückliche Nonce-Prüfung: der Schlüssel ist kurzlebig, aber er ist trotzdem ein
	 * Geheimnis und darf nicht über eine seitenfremde Anfrage eingelöst werden.
	 *
	 * @return bool|WP_Error
	 */
	function wi_agent_task_rest_permission() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'wi_agent_task_forbidden',
				__( 'You are not allowed to take this hand-over.', 'webinar-ignition' ),
				array( 'status' => 403 )
			);
		}
		$nonce = '';
		if ( isset( $_SERVER['HTTP_X_WP_NONCE'] ) ) {
			$nonce = sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_X_WP_NONCE'] ) );
		}
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error(
				'wi_agent_task_nonce',
				__( 'The security check for this hand-over failed.', 'webinar-ignition' ),
				array( 'status' => 403 )
			);
		}
		return true;
	}
}

if ( ! function_exists( 'wi_agent_task_rest_take' ) ) {
	/**
	 * POST wi/v1/agent/task-take  { key }
	 *
	 * Der Benutzer kommt aus der Sitzung, nie aus dem Aufruf: ein Schlüssel lässt sich nicht an
	 * einen fremden Benutzer weiterreichen.
	 *
	 * @param WP_REST_Request $request Anfrage.
	 * @return WP_REST_Response
	 */
	function wi_agent_task_rest_take( $request ) {
		$key  = (string) $request->get_param( 'key' );
		$user = (int) get_current_user_id();
		$out  = wi_agent_task_take( $key, $user );
		if ( empty( $out['ok'] ) ) {
			$reason = isset( $out['reason'] ) ? (string) $out['reason'] : 'expired';
			$status = ( 'invalid' === $reason ) ? 400 : ( ( 'user_mismatch' === $reason ) ? 403 : 410 );
			return new WP_REST_Response(
				array(
					'ok'     => false,
					'reason' => $reason,
					// Dieselbe Kennung als "code": der Client (api() in assets/wi-agent-admin.js)
					// liest bei einem Fehlerstatus nur code/message. So erreicht der Grund
					// (invalid | expired | user_mismatch) die Oberflaeche, statt ueberall
					// "expired" zu heissen.
					'code'   => $reason,
				),
				$status
			);
		}
		return new WP_REST_Response(
			array(
				'ok'       => true,
				'text'     => (string) $out['text'],
				'campaign' => (int) $out['campaign'],
			),
			200
		);
	}
}

if ( ! function_exists( 'wi_agent_task_register_routes' ) ) {
	/**
	 * Die eine Route. Eigener Haken, damit diese Datei auch ohne den übrigen Agenten lädt.
	 *
	 * @return void
	 */
	function wi_agent_task_register_routes() {
		register_rest_route(
			'wi/v1',
			'/agent/task-take',
			array(
				'methods'             => 'POST',
				'callback'            => 'wi_agent_task_rest_take',
				'permission_callback' => 'wi_agent_task_rest_permission',
				'args'                => array(
					'key' => array(
						'required' => true,
						'type'     => 'string',
					),
				),
			)
		);
	}
}
add_action( 'rest_api_init', 'wi_agent_task_register_routes' );
