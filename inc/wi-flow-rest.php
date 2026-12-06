<?php
/**
 * WI Flow REST — ein Paar Endpunkte fuer alle vier Tueren (Tobias 2026-11-28).
 *
 * Der Relay fuehrt den roten Faden laengst ohne Modell (`POST /wi-ai/flow`,
 * `GET /wi-ai/flow/resume`). Bis heute rief ihn kein Client: jede Tuer rechnete
 * ihre Position selbst, und vier Stellen konnten auseinanderlaufen.
 *
 * Diese Datei ist der EINE Weg dorthin. Sie rechnet nichts nach, sie reicht durch
 * und haengt die Kennung dieser Installation an. Kein Prompter-Code, keine
 * Flusslogik: die Quelle bleibt der Relay (`src/flow/`).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ob der Fluss ueberhaupt erreichbar ist.
 *
 * @return bool
 */
function wi_flow_enabled() {
	$enabled = (bool) apply_filters( 'wi_flow_enabled', true );
	return $enabled && function_exists( 'wi_ai_node_relay_base_url' );
}

/*
 * KEINE BREMSE IM FLUSS (Tobias 2026-12-01). Hier stand `wi_flow_rate_ok()`: 120 Anfragen
 * je Minute und Adresse, mit `MINUTE_IN_SECONDS` als Frist, die JEDE Anfrage erneuerte.
 * Im Dauerbetrieb lief der Zaehler damit voll, obwohl die Minute nie ablief, und der Fluss
 * antwortete 429. Der Fluss kostet kein Modell; die Kostenbremse sitzt im KI-Topf
 * (`wi_prompter_rate_limit_ok`, Tagesbudget in Cent je Seite), nicht hier.
 */

/**
 * Die Kennung dieser Installation, wie sie auch der Chat mitschickt.
 *
 * @return string
 */
function wi_flow_site_key() {
	if ( function_exists( 'wi_node_get_site_key' ) ) {
		return (string) wi_node_get_site_key();
	}
	return '';
}

/**
 * Kopfzeilen des Relay-Clients (Legacy-Key oder Token), nie selbst gebaut.
 *
 * @return array
 */
function wi_flow_relay_headers() {
	$headers = function_exists( 'wi_node_json_headers' ) ? wi_node_json_headers() : array( 'Content-Type' => 'application/json' );
	// Dieselbe Tuer wie der Chat (Tobias 2026-11-28): der Fluss ist keine zweite, offene
	// Schnittstelle. Ohne den kurzen Token antwortete der Relay mit dem Lizenz-Hinweis.
	if ( function_exists( 'wi_ai_relay_auth_headers' ) ) {
		$headers = array_merge( $headers, wi_ai_relay_auth_headers() );
	}
	return $headers;
}

/**
 * Eine Anfrage an den Relay, mit einem frischen Token nach einem 401.
 *
 * @param string     $method 'GET'|'POST'.
 * @param string     $url    Adresse.
 * @param array|null $body   Rumpf fuer POST.
 * @return array|WP_Error {code, raw, data}
 */
function wi_flow_http( $method, $url, $body = null ) {
	$args = array(
		'timeout' => 10,
		'headers' => wi_flow_relay_headers(),
	);
	if ( 'POST' === $method ) {
		$args['body'] = wp_json_encode( $body );
	}
	$response = 'POST' === $method ? wp_remote_post( $url, $args ) : wp_remote_get( $url, $args );
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	// Abgelaufener Token: einmal verwerfen, frisch holen, einmal wiederholen.
	if ( 401 === $code && function_exists( 'wi_ai_relay_token_invalidate' ) && function_exists( 'wi_ai_relay_auth_headers' ) ) {
		wi_ai_relay_token_invalidate();
		$args['headers'] = wi_flow_relay_headers();
		$response        = 'POST' === $method ? wp_remote_post( $url, $args ) : wp_remote_get( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
	}
	return array(
		'code' => $code,
		'raw'  => (string) wp_remote_retrieve_body( $response ),
	);
}

/**
 * Sitzungskennung auf die Form bringen, die der Relay erwartet (Hex, 8 bis 32).
 *
 * @param mixed $raw Rohwert.
 * @return string
 */
function wi_flow_session_id( $raw ) {
	$sid = preg_replace( '/[^a-f0-9]/i', '', (string) $raw );
	if ( strlen( (string) $sid ) < 8 ) {
		return '';
	}
	return substr( (string) $sid, 0, 32 );
}

/**
 * Rumpf fuer POST /wi-ai/flow aus den Feldern einer Tuer.
 *
 * Nur bekannte Felder reisen weiter; alles andere wird verworfen. `site_key` ist
 * Pflicht, damit der Relay die gespeicherte Position dieser Installation zuordnet.
 *
 * @param array $in Rohfelder.
 * @return array
 */
function wi_flow_build_body( $in ) {
	$in   = is_array( $in ) ? $in : array();
	$body = array(
		'site_key' => wi_flow_site_key(),
		'site_url' => untrailingslashit( (string) home_url() ),
		'door'     => sanitize_key( (string) ( isset( $in['door'] ) ? $in['door'] : 'prompter' ) ),
	);
	if ( defined( 'WEBINARIGNITION_VERSION' ) ) {
		$body['plugin_version'] = (string) WEBINARIGNITION_VERSION;
	}
	$sid = wi_flow_session_id( isset( $in['session_id'] ) ? $in['session_id'] : '' );
	if ( '' !== $sid ) {
		$body['session_id'] = $sid;
	}
	foreach ( array( 'flow_step', 'strecke' ) as $key ) {
		if ( ! empty( $in[ $key ] ) ) {
			$body[ $key ] = sanitize_key( (string) $in[ $key ] );
		}
	}
	// AUFGESCHOBEN (Tobias 2026-12-01): die Liste reist mit, damit der Relay sie kennt und
	// fortschreibt. Ohne sie faellt der Zeiger nach jedem Zug auf den aufgeschobenen Schritt.
	if ( isset( $in['spaeter'] ) && is_array( $in['spaeter'] ) ) {
		$auf = array();
		foreach ( $in['spaeter'] as $id ) {
			$sauber = sanitize_key( (string) $id );
			if ( '' !== $sauber ) { $auf[] = $sauber; }
		}
		$body['spaeter'] = array_slice( $auf, 0, 16 );
	}
	// Eine ausdrueckliche Positions-Wahl ("Jetzt beantworten") ist keine Chip-Wahl.
	if ( ! empty( $in['flow_gewaehlt'] ) ) {
		$body['flow_gewaehlt'] = true;
	}
	if ( ! empty( $in['flow_choice'] ) ) {
		// Chip-Label, kein Schluessel: nur kappen, nicht saeubern.
		$body['flow_choice'] = substr( sanitize_text_field( (string) $in['flow_choice'] ), 0, 120 );
	}
	if ( ! empty( $in['locale'] ) ) {
		$body['locale'] = sanitize_key( (string) $in['locale'] );
	}
	if ( ! empty( $in['message'] ) ) {
		$body['message'] = substr( sanitize_text_field( (string) $in['message'] ), 0, 2000 );
	}
	if ( isset( $in['facts'] ) && is_array( $in['facts'] ) ) {
		$body['facts'] = $in['facts'];
	}
	if ( isset( $in['signals'] ) && is_array( $in['signals'] ) ) {
		$signals = array();
		foreach ( $in['signals'] as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key ) {
				continue;
			}
			$signals[ $key ] = is_bool( $value ) ? $value : ( '' !== (string) $value );
		}
		if ( $signals ) {
			$body['signals'] = $signals;
		}
	}
	return $body;
}

/**
 * Eine Antwort des Relays auf die Felder begrenzen, die eine Tuer braucht.
 *
 * @param mixed $data Antwort.
 * @return array
 */
function wi_flow_trim_response( $data ) {
	if ( ! is_array( $data ) ) {
		return array( 'ok' => false, 'error' => 'unreadable_response' );
	}
	$out = array( 'ok' => ! empty( $data['ok'] ) );
	foreach ( array( 'flow', 'sprache', 'oberflaeche', 'position', 'error' ) as $key ) {
		if ( array_key_exists( $key, $data ) ) {
			$out[ $key ] = $data[ $key ];
		}
	}
	return $out;
}

/**
 * POST an den Fluss.
 *
 * @param array $body Rumpf aus wi_flow_build_body().
 * @return array|WP_Error
 */
function wi_flow_relay_post( $body ) {
	if ( ! wi_flow_enabled() ) {
		return new WP_Error( 'flow_disabled', 'Flow is not available.', array( 'status' => 503 ) );
	}
	$url      = wi_ai_node_relay_base_url() . '/wi-ai/flow';
	$response = wi_flow_http( 'POST', $url, $body );
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	if ( $response['code'] < 200 || $response['code'] >= 300 ) {
		return new WP_Error( 'flow_http_' . $response['code'], 'Flow relay answered ' . $response['code'], array( 'status' => 502 ) );
	}
	return wi_flow_trim_response( json_decode( $response['raw'], true ) );
}

/**
 * GET auf die Wiederaufnahme.
 *
 * @param array $query {session_id, door, locale}.
 * @return array|WP_Error
 */
function wi_flow_relay_resume( $query ) {
	if ( ! wi_flow_enabled() ) {
		return new WP_Error( 'flow_disabled', 'Flow is not available.', array( 'status' => 503 ) );
	}
	$query = is_array( $query ) ? $query : array();
	$sid   = wi_flow_session_id( isset( $query['session_id'] ) ? $query['session_id'] : '' );
	$args  = array(
		'site_key' => wi_flow_site_key(),
		'door'     => sanitize_key( (string) ( isset( $query['door'] ) ? $query['door'] : 'prompter' ) ),
	);
	if ( '' !== $sid ) {
		$args['session_id'] = $sid;
	}
	if ( ! empty( $query['locale'] ) ) {
		$args['locale'] = sanitize_key( (string) $query['locale'] );
	}
	$url      = add_query_arg( array_map( 'rawurlencode', $args ), wi_ai_node_relay_base_url() . '/wi-ai/flow/resume' );
	$response = wi_flow_http( 'GET', $url );
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	if ( $response['code'] < 200 || $response['code'] >= 300 ) {
		return new WP_Error( 'flow_http_' . $response['code'], 'Flow relay answered ' . $response['code'], array( 'status' => 502 ) );
	}
	return wi_flow_trim_response( json_decode( $response['raw'], true ) );
}

/**
 * REST: POST /wi/v1/flow
 *
 * @param WP_REST_Request $request Anfrage.
 * @return WP_REST_Response|WP_Error
 */
function wi_flow_rest_post( $request ) {
	$in = array();
	foreach ( array( 'session_id', 'door', 'flow_step', 'flow_choice', 'flow_gewaehlt', 'spaeter', 'locale', 'message', 'strecke' ) as $key ) {
		$in[ $key ] = $request->get_param( $key );
	}
	$in['facts']   = $request->get_param( 'facts' );
	$in['signals'] = $request->get_param( 'signals' );
	$result        = wi_flow_relay_post( wi_flow_build_body( $in ) );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	return rest_ensure_response( $result );
}

/**
 * REST: GET /wi/v1/flow/resume
 *
 * @param WP_REST_Request $request Anfrage.
 * @return WP_REST_Response|WP_Error
 */
function wi_flow_rest_resume( $request ) {
	$result = wi_flow_relay_resume(
		array(
			'session_id' => $request->get_param( 'session_id' ),
			'door'       => $request->get_param( 'door' ),
			'locale'     => $request->get_param( 'locale' ),
		)
	);
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	return rest_ensure_response( $result );
}

/**
 * Routen anmelden.
 *
 * @return void
 */
function wi_flow_rest_register_routes() {
	register_rest_route(
		'wi/v1',
		'/flow',
		array(
			'methods'             => 'POST',
			'callback'            => 'wi_flow_rest_post',
			'permission_callback' => '__return_true',
			'args'                => array(
				'session_id' => array( 'type' => 'string' ),
				'door'       => array( 'type' => 'string' ),
				'flow_step'  => array( 'type' => 'string' ),
				'flow_choice' => array( 'type' => 'string' ),
				'locale'     => array( 'type' => 'string' ),
				'message'    => array( 'type' => 'string' ),
				'strecke'    => array( 'type' => 'string' ),
			),
		)
	);
	register_rest_route(
		'wi/v1',
		'/flow/resume',
		array(
			'methods'             => 'GET',
			'callback'            => 'wi_flow_rest_resume',
			'permission_callback' => '__return_true',
			'args'                => array(
				'session_id' => array( 'type' => 'string' ),
				'door'       => array( 'type' => 'string' ),
				'locale'     => array( 'type' => 'string' ),
			),
		)
	);
}
add_action( 'rest_api_init', 'wi_flow_rest_register_routes' );
