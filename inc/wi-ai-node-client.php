<?php
/**
 * WI AI Node relay client — POST /wi-ai/chat (keys on Node, not WP).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether AI calls should use the Node relay first.
 *
 * @return bool
 */
function wi_ai_node_relay_enabled() {
	$enabled = true;
	return (bool) apply_filters( 'wi_ai_node_relay_enabled', $enabled );
}

/**
 * Allow direct provider fallback when relay is down (default true for staging continuity).
 *
 * @return bool
 */
function wi_ai_node_relay_allow_direct_fallback() {
	return (bool) apply_filters( 'wi_ai_node_relay_allow_direct_fallback', false );
}

/**
 * Whether chat API calls should omit temperature (model default).
 *
 * @param string $task  Task key.
 * @param string $model Optional model id.
 * @return bool
 */
function wi_ai_chat_omit_temperature( $task, $model = '' ) {
	$task = sanitize_key( (string) $task );
	if ( in_array( $task, array( 'agent_structures', 'agent_plan' ), true ) ) {
		return true;
	}
	$model = strtolower( (string) $model );
	if ( '' === $model ) {
		return false;
	}
	if ( preg_match( '/^(o[0-9](?:-|$)|gpt-5)/', $model ) ) {
		return true;
	}
	if ( preg_match( '/claude-(?:sonnet|opus|haiku)-5/', $model ) ) {
		return true;
	}
	return false;
}

/**
 * Detect provider errors caused by unsupported temperature param.
 *
 * @param string $error Error message.
 * @return bool
 */
function wi_ai_chat_error_is_temperature_unsupported( $error ) {
	$error = strtolower( (string) $error );
	return false !== strpos( $error, 'temperature' );
}

/**
 * Base URL for WI AI relay only (separate Fly app; realtime stays on wi_node_get_base_url()).
 *
 * @return string No trailing slash.
 */
function wi_ai_node_relay_base_url() {
	$url = get_option( 'webinarignition_ai_node_relay_base_url', '' );
	if ( is_string( $url ) ) {
		$url = trim( $url );
	}
	if ( '' === $url ) {
		$url = 'https://relay.webinarignition.com';
	}
	$url = rtrim( esc_url_raw( $url ), '/' );
	return (string) apply_filters( 'wi_ai_node_relay_base_url', $url );
}

/**
 * Full URL for AI chat relay.
 *
 * @return string
 */
function wi_ai_node_chat_url() {
	$base = wi_ai_node_relay_base_url();
	$url  = $base . '/wi-ai/chat';
	return (string) apply_filters( 'wi_ai_node_chat_url', $url );
}

/**
 * Cached relay health (5 min transient).
 *
 * @return array{ok:bool,available:bool,anthropic?:bool,perplexity?:bool,error?:string}
 */
function wi_ai_node_relay_health() {
	$cached = get_transient( 'wi_ai_node_relay_health' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$url = wi_ai_node_chat_url();
	if ( '' === $url || false === strpos( $url, '://' ) ) {
		$out = array( 'ok' => false, 'available' => false, 'error' => 'no_url' );
		set_transient( 'wi_ai_node_relay_health', $out, 5 * MINUTE_IN_SECONDS );
		return $out;
	}

	$headers = function_exists( 'wi_node_json_headers' ) ? wi_node_json_headers() : array( 'Content-Type' => 'application/json' );

	// KEINE BEZAHLTE ANFRAGE, UM ERREICHBARKEIT ZU PRUEFEN (Tobias 2026-08-05).
	//
	// Hier stand bis eben ein echter POST auf /wi-ai/chat — task agent_plan, "ping", max_tokens 8,
	// autorisiert, bis zum Anbieter durch. Der Relay hebt max_tokens durch die Denk-Reserve auf
	// 8000 an, also war das eine vollwertige Modellanfrage. Alle fuenf Minuten, je aktiver Seite,
	// auf jeder Installation.
	//
	// Verwertet wurde davon genau ein Bit: HTTP 404. Das Urteil unten wird ausschliesslich aus
	// GET /health gebaut; die Antwort des Probes wurde nach der 404-Pruefung nie wieder gelesen.
	// Und 404 faellt weiterhin auf: ein /health, das es nicht gibt, landet unten in
	// 'http_404' mit available=false — beide Leser dieser Funktion (wi_ai_provider_paths_ready()
	// und wi_ai_resolve_credentials()) fragen ohnehin nur 'available' ab, nie den Fehlertext.
	//
	// /health ist ein statischer Handler ohne Anbieter-Aufruf: keine Kosten, keine Wartezeit,
	// und keine Ueberlast beim Anbieter kann ihn rot faerben.
	$health_url = preg_replace( '#/wi-ai/chat/?$#', '/health', $url );
	if ( $health_url === $url ) {
		$health_url = rtrim( $url, '/' );
		$health_url = preg_replace( '#/wi-ai/chat$#', '', $health_url ) . '/health';
	}
	$response = wp_remote_get(
		$health_url,
		array(
			'timeout' => 8,
			'headers' => $headers,
		)
	);
	if ( is_wp_error( $response ) ) {
		$out = array(
			'ok'        => false,
			'available' => false,
			'error'     => $response->get_error_message(),
		);
		set_transient( 'wi_ai_node_relay_health', $out, 5 * MINUTE_IN_SECONDS );
		return $out;
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	$raw  = wp_remote_retrieve_body( $response );
	$data = json_decode( $raw, true );
	$available = ( 200 === $code || 401 === $code || 502 === $code );
	$out = array(
		'ok'         => $available,
		'available'  => $available,
		'anthropic'  => ! empty( $data['anthropic'] ),
		'perplexity' => ! empty( $data['perplexity'] ),
		'service'    => isset( $data['service'] ) ? (string) $data['service'] : '',
	);
	if ( ! $available ) {
		$out['error'] = 'http_' . $code;
	}
	set_transient( 'wi_ai_node_relay_health', $out, 5 * MINUTE_IN_SECONDS );
	return $out;
}

/**
 * Server-side Anthropic key for relay fallback (env / filter only, never commit).
 *
 * @return string
 */
function wi_ai_server_anthropic_key() {
	$key = '';
	if ( defined( 'ANTHROPIC_API_KEY' ) && ANTHROPIC_API_KEY ) {
		$key = (string) ANTHROPIC_API_KEY;
	}
	if ( '' === $key ) {
		$env = getenv( 'ANTHROPIC_API_KEY' );
		if ( is_string( $env ) && '' !== $env ) {
			$key = $env;
		}
	}
	if ( '' === $key && function_exists( 'wi_ai_get_wp_connector_api_key' ) ) {
		$key = wi_ai_get_wp_connector_api_key( 'anthropic' );
	}
	return (string) apply_filters( 'wi_ai_server_anthropic_key', $key );
}

/**
 * POST chat to Node relay.
 *
 * @param array $messages OpenAI-style messages.
 * @param array $args     task, plan_slug, max_tokens, temperature, timeout, model, units_estimate.
 * @return array{ok:bool,content?:string,error?:string,raw?:string,provider?:string,model?:string,via?:string,quota?:array}
 */
function wi_ai_node_chat_request( $messages, $args = array() ) {
	if ( ! wi_ai_node_relay_enabled() ) {
		return array( 'ok' => false, 'error' => 'relay_disabled', 'via' => 'node' );
	}

	$task = isset( $args['task'] ) ? sanitize_key( (string) $args['task'] ) : 'webinar_content';
	$plan = isset( $args['plan_slug'] ) ? sanitize_key( (string) $args['plan_slug'] ) : wi_ai_freemius_plan_slug();

	$body = array(
		'task'       => $task,
		'plan_slug'  => $plan,
		'messages'   => array_values( (array) $messages ),
		'max_tokens' => isset( $args['max_tokens'] ) ? (int) $args['max_tokens'] : 2000,
	);
	// Schneller Chat (agent_chat): thinking:disabled schaltet das Reasoning ab und
	// spaart die ~14 s Denkzeit. Nur gesetzt, wenn der Aufrufer es ausdruecklich will.
	if ( isset( $args['thinking'] ) ) {
		$body['thinking'] = (string) $args['thinking'];
	}
	// Builder-Marker (2026-09-10): style_ref='builder' sagt dem Relay, dass dieser
	// webinar_content-Aufruf JSON erwartet und das JSON-Few-Shot angehaengt bekommt.
	// Nur gesetzt, wenn der Aufrufer es ausdruecklich angibt — der Prompter bleibt ohne.
	if ( ! empty( $args['style_ref'] ) ) {
		$body['style_ref'] = sanitize_key( (string) $args['style_ref'] );
	}
	$model_arg = ! empty( $args['model'] ) ? (string) $args['model'] : '';
	$omit_temp = wi_ai_chat_omit_temperature( $task, $model_arg );
	if ( ! $omit_temp && isset( $args['temperature'] ) ) {
		$body['temperature'] = (float) $args['temperature'];
	}
	if ( ! empty( $args['model'] ) ) {
		$body['model'] = (string) $args['model'];
	}
	// Kanal "minichat" (2026-10-24): der Frontend-Chat ist eine eigene Quelle, nicht "direkt".
	// Der Relay reicht den Wert durch und der MCP-Server zaehlt ihn als Kanal. Ohne diesen
	// Parameter landen alle Mini-Agent-Aufrufe unter src="" und damit als "direkt".
	if ( 'agent_chat' === $task ) {
		$body['wi_channel'] = 'minichat';
	}
	if ( function_exists( 'wi_node_get_site_key' ) ) {
		$body['site_key'] = wi_node_get_site_key();
	}
	// TAGESBUDGET JE SITZUNG (Tobias 2026-12-01): der Tagesdeckel im Relay haengt am
	// Menschen, nicht an der Installation. Der Schluessel reist mit jeder Anfrage.
	$body['quota_key'] = function_exists( 'wi_prompter_session_key' ) ? wi_prompter_session_key() : '';
	$body['site_url'] = untrailingslashit( (string) home_url() );
	if ( defined( 'WEBINARIGNITION_VERSION' ) ) {
		$body['plugin_version'] = (string) WEBINARIGNITION_VERSION;
	}
	if ( isset( $args['units_estimate'] ) ) {
		$body['units_estimate'] = max( 0, (int) $args['units_estimate'] );
	}
	// DER FLUSS (Phase 2a, Tobias 2026-10-06): der Relay rechnet die Position aus dem, was
	// jede Tuer bei jedem Zug ohnehin mitschickt. `facts`/`locale` reisen schon in den
	// messages; hier kommen die zwei Klick-Signale und die Strecken-Wahl dazu. Rein
	// additiv — ein Relay ohne Fluss kennt die Felder nicht und ignoriert sie.
	if ( isset( $args['flow_step'] ) && '' !== (string) $args['flow_step'] ) {
		$body['flow_step'] = sanitize_key( (string) $args['flow_step'] );
	}
	if ( isset( $args['flow_choice'] ) && '' !== (string) $args['flow_choice'] ) {
		// Chip-Label, kein Schluessel: bewusst nur gekappt, nicht sanitize_key — der
		// Relay vergleicht ihn mit seinem eigenen Chip-Wortlaut.
		$body['flow_choice'] = substr( sanitize_text_field( (string) $args['flow_choice'] ), 0, 120 );
	}
	if ( isset( $args['flow_facts'] ) && is_array( $args['flow_facts'] ) ) {
		$body['facts'] = $args['flow_facts'];
	}
	// Die letzte Host-Nachricht, ausdruecklich als eigenes Feld. Sie steht zwar auch als
	// letzte user-Message in `messages`, aber der Fluss liest sie direkt (getippte Wege wie
	// "zur webseite bitte", Bild 4) und die Sprach-Erkennung ebenso. Ohne dieses Feld sieht
	// der Relay den getippten Satz nie — Pruefer-Fund 1, gemessen.
	if ( isset( $args['flow_message'] ) && '' !== (string) $args['flow_message'] ) {
		$body['message'] = substr( (string) $args['flow_message'], 0, 2000 );
	}
	// Signale (Tobias 2026-10-06): was eine Tuer WEISS, aber nicht in den Fakten steht —
	// texts_ready, handoff_shown, connected, source_read. Ohne sie kann der Fluss `texte`
	// nie als erledigt sehen und bleibt dort stehen (Pruefer-Fund 2, gemessen).
	if ( isset( $args['flow_signals'] ) && is_array( $args['flow_signals'] ) ) {
		$signals = array();
		foreach ( $args['flow_signals'] as $sig_key => $sig_val ) {
			$sig_key = sanitize_key( (string) $sig_key );
			if ( '' === $sig_key ) { continue; }
			$signals[ $sig_key ] = is_bool( $sig_val ) ? $sig_val : ( '' !== (string) $sig_val );
		}
		if ( ! empty( $signals ) ) {
			$body['signals'] = $signals;
		}
	}
	if ( isset( $args['flow_strecke'] ) && '' !== (string) $args['flow_strecke'] ) {
		$body['strecke'] = sanitize_key( (string) $args['flow_strecke'] );
	}
	if ( isset( $args['flow_locale'] ) && '' !== (string) $args['flow_locale'] ) {
		$body['locale'] = sanitize_key( (string) $args['flow_locale'] );
	}
	// ZWEI SPRACHEN (Tobias 2026-11-23, Plan §1 Punkt 2): die Host-Oberflaechen-Sprache reist
	// als AUSDRUECKLICHE Wahl mit (`host_language`), damit der Relay sie in resolveSprache als
	// host_pick VOR der Erkennung aus der getippten Nachricht liest. Die Webinar-Sprache ebenso.
	// Rein additiv: ein aelterer Relay kennt die Felder nicht und ignoriert sie.
	if ( isset( $args['flow_host_language'] ) && '' !== (string) $args['flow_host_language'] ) {
		$body['host_language'] = sanitize_key( (string) $args['flow_host_language'] );
	}
	if ( isset( $args['flow_webinar_language'] ) && '' !== (string) $args['flow_webinar_language'] ) {
		$body['webinar_language'] = sanitize_key( (string) $args['flow_webinar_language'] );
	}
	// Die Sitzungs-Kennung: der Relay erinnert darunter die Position, damit eine Wahl
	// ueber den Zug hinaus gilt (Tobias 2026-10-06). Nur Hex, wie store.js erwartet.
	if ( isset( $args['flow_session'] ) && '' !== (string) $args['flow_session'] ) {
		$sid = preg_replace( '/[^a-f0-9]/i', '', (string) $args['flow_session'] );
		if ( strlen( (string) $sid ) >= 8 ) {
			$body['session_id'] = substr( (string) $sid, 0, 32 );
		}
	}
	$body['request_id'] = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'wi_ai_', true );

	$url = wi_ai_node_chat_url();
	$headers = function_exists( 'wi_node_json_headers' ) ? wi_node_json_headers() : array( 'Content-Type' => 'application/json' );
	// Token gate (additive/optional): empty array until the issuer URL option is set.
	if ( function_exists( 'wi_ai_relay_auth_headers' ) ) {
		$headers = array_merge( $headers, wi_ai_relay_auth_headers() );
	}
	$timeout = isset( $args['timeout'] ) ? (int) $args['timeout'] : 120;

	$response = wp_remote_post(
		$url,
		array(
			'headers' => $headers,
			'body'    => wp_json_encode( $body ),
			'timeout' => max( 15, $timeout ),
		)
	);

	if ( is_wp_error( $response ) ) {
		return array(
			'ok'    => false,
			'error' => $response->get_error_message(),
			'via'   => 'node',
		);
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$raw  = wp_remote_retrieve_body( $response );
	$data = json_decode( $raw, true );

	// Freies Kontingent einer nicht verbundenen Seite (Tobias 2026-11-09): der Relay lehnt
	// den dritten Zug ab, weil die zwei freien Antworten verbraucht sind. Das ist weder eine
	// Lizenz noch eine Kapazitaet, sondern der eine Moment, in dem die Verbinden-Karte
	// erscheint. Kein Token-Refresh und kein Retry: ein neuer Token aendert am Kontingent
	// nichts, und der Host soll genau eine ehrliche Antwort sehen.
	if ( is_array( $data ) && ! empty( $data['error'] ) && false !== strpos( (string) $data['error'], 'free_allowance_used' ) ) {
		if ( function_exists( 'wi_ai_relay_gate_note' ) ) {
			wi_ai_relay_gate_note( 'free_allowance_used' );
		}
		return array(
			'ok'      => false,
			'error'   => 'free_allowance_used',
			'message' => isset( $data['message'] ) ? (string) $data['message'] : '',
			'via'     => 'node',
			'raw'     => $raw,
		);
	}

	if ( 401 === $code && function_exists( 'wi_ai_relay_auth_enabled' ) && wi_ai_relay_auth_enabled() ) {
		// Expired/rotated token: invalidate cache, fetch fresh once, retry once.
		wi_ai_relay_token_invalidate();
		$headers = function_exists( 'wi_node_json_headers' ) ? wi_node_json_headers() : array( 'Content-Type' => 'application/json' );
		$headers = array_merge( $headers, wi_ai_relay_auth_headers( true ) );
		$retry   = wp_remote_post(
			$url,
			array(
				'headers' => $headers,
				'body'    => wp_json_encode( $body ),
				'timeout' => max( 15, $timeout ),
			)
		);
		if ( ! is_wp_error( $retry ) ) {
			$response = $retry;
			$code     = (int) wp_remote_retrieve_response_code( $response );
			$raw      = wp_remote_retrieve_body( $response );
			$data     = json_decode( $raw, true );
		}
		if ( 401 === $code ) {
			$err = is_array( $data ) && ! empty( $data['error'] ) ? (string) $data['error'] : 'relay_auth_required';
			// Ein echtes Nein des Relays (nicht nur ein abgelaufener Token): hier haengt die
			// Verbinden-Karte, nicht an der fehlenden Verbindung (Tobias 2026-11-09).
			if ( function_exists( 'wi_ai_relay_gate_note_from_error' ) ) {
				wi_ai_relay_gate_note_from_error( $err );
			}
			return array(
				'ok'    => false,
				'error' => $err,
				'via'   => 'node',
				'raw'   => $raw,
			);
		}
	}

	if ( 404 === $code ) {
		return array(
			'ok'    => false,
			'error' => 'relay_endpoint_missing',
			'via'   => 'node',
			'raw'   => $raw,
		);
	}

	if ( 429 === $code && is_array( $data ) ) {
		if ( ! empty( $data['quota'] ) && function_exists( 'wi_inclusive_tokens_apply_node_quota' ) ) {
			wi_inclusive_tokens_apply_node_quota( $data['quota'] );
		}
		// Der Relay antwortet mit 429 fuer ZWEI verschiedene Faelle: echtes Monats-Guthaben
		// ('quota_exceeded') und die rollende Minuten-Bremse ('rate_limited', mit freundlichem
		// 'message'). Vorher wurde JEDER 429 als quota_exceeded gemeldet — der Host las dann
		// faelschlich "monatliches AI-Kontingent aufgebraucht", obwohl er nur kurz zu schnell war.
		$is_rate = ( isset( $data['error'] ) && 'rate_limited' === (string) $data['error'] );
		return array(
			'ok'      => false,
			'error'   => $is_rate ? 'rate_limited' : 'quota_exceeded',
			'message' => isset( $data['message'] ) ? (string) $data['message'] : '',
			'via'     => 'node',
			'raw'     => $raw,
			'quota'   => isset( $data['quota'] ) ? $data['quota'] : array(),
		);
	}

	if ( ! is_array( $data ) || empty( $data['ok'] ) || empty( $data['content'] ) ) {
		$msg = is_array( $data ) && ! empty( $data['error'] ) ? (string) $data['error'] : 'relay_error_http_' . $code;
		$usage          = is_array( $data ) && ! empty( $data['usage'] ) && is_array( $data['usage'] ) ? $data['usage'] : array();
		$thinking_tok   = isset( $usage['output_tokens_details']['thinking_tokens'] ) ? (int) $usage['output_tokens_details']['thinking_tokens'] : 0;
		$empty_content  = is_array( $data ) && ! empty( $data['ok'] ) && '' === trim( (string) ( $data['content'] ?? '' ) );
		$can_empty_retry = empty( $args['_wi_empty_retry'] ) && $empty_content && ( $thinking_tok > 0 || $thinking_tok === (int) ( $usage['output_tokens'] ?? 0 ) );
		if ( $can_empty_retry ) {
			$retry_args               = $args;
			$retry_args['_wi_empty_retry'] = 1;
			$retry_body               = $body;
			$retry_body['max_tokens'] = max( 2400, (int) $body['max_tokens'] * 2 );
			$response = wp_remote_post(
				$url,
				array(
					'headers' => $headers,
					'body'    => wp_json_encode( $retry_body ),
					'timeout' => max( 15, $timeout ),
				)
			);
			if ( ! is_wp_error( $response ) ) {
				$code = (int) wp_remote_retrieve_response_code( $response );
				$raw  = wp_remote_retrieve_body( $response );
				$data = json_decode( $raw, true );
				if ( is_array( $data ) && ! empty( $data['ok'] ) && ! empty( $data['content'] ) ) {
					// Hinweis der 200-Antwort (update/connect/license) kurz merken, damit die
					// Oberflaeche den passenden Chip zeigt. Der content selbst geht unveraendert
					// als Agenten-Blase an den Host.
					if ( ! empty( $data['notice'] ) && function_exists( 'wi_ai_relay_notice_remember' ) ) {
						wi_ai_relay_notice_remember( $data );
					}
					// Der Bericht des Relays ueber das freie Kontingent (OPTIN-11), siehe unten.
					if ( function_exists( 'wi_ai_relay_free_answers_report' ) ) {
						wi_ai_relay_free_answers_report( $data );
					}
					if ( ! empty( $data['quota'] ) && function_exists( 'wi_inclusive_tokens_apply_node_quota' ) ) {
						wi_inclusive_tokens_apply_node_quota( $data['quota'] );
					}
					return array(
						'ok'       => true,
						'content'  => (string) $data['content'],
						'raw'      => $raw,
						'provider' => isset( $data['provider'] ) ? (string) $data['provider'] : '',
						'model'    => isset( $data['model'] ) ? (string) $data['model'] : '',
						'via'      => 'node',
						'quota'    => isset( $data['quota'] ) && is_array( $data['quota'] ) ? $data['quota'] : array(),
						// #P1d: usage durchreichen, damit der Turn-Log Prompt-Caching belegen kann
						// (cache_read_input_tokens). Ohne diese Zahl ist die Ersparnis eine Behauptung.
						'usage'    => isset( $data['usage'] ) && is_array( $data['usage'] ) ? $data['usage'] : array(),
						// finish_reason: ob das Modell wirklich fertig war (stop) oder am
						// max_tokens-Deckel abgeschnitten wurde (length). Ohne diese Marke
						// ginge ein abgeschnittener Text unerkannt als vollstaendige Antwort
						// durch — genau der Schaden, den wir hier beseitigen. Unbekannt/fehlend
						// zaehlt als other, nie als stop — stop ist nur belegt, wenn der Relay
						// es selbst sagt.
						'finish_reason' => isset( $data['finish_reason'] ) ? (string) $data['finish_reason'] : 'other',
						// DER FLUSS (Phase 2a, Tobias 2026-10-06): `flow` und `sprache` reisen
						// additiv im Relay-Umschlag. Ohne diese zwei Zeilen verwirft die
						// Weissliste sie still und der Browser entscheidet wieder selbst —
						// genau das Doppelgleis, das abgeschafft wird.
						'flow'     => isset( $data['flow'] ) && is_array( $data['flow'] ) ? $data['flow'] : array(),
						'sprache'  => isset( $data['sprache'] ) && is_array( $data['sprache'] ) ? $data['sprache'] : array(),
						// Der vom Relay gemeldete Hinweis (update/connect/license) reist bis zur
						// Oberflaeche: bisher wurde er nur gemerkt, jetzt kennt ihn der Aufrufer.
						'notice'   => isset( $data['notice'] ) ? sanitize_key( (string) $data['notice'] ) : '',
		'oberflaeche' => isset( $data['oberflaeche'] ) && is_array( $data['oberflaeche'] ) ? $data['oberflaeche'] : array(),
					);
				}
				$msg = is_array( $data ) && ! empty( $data['error'] ) ? (string) $data['error'] : 'relay_error_http_' . $code;
			}
		}
		if ( isset( $body['temperature'] ) && wi_ai_chat_error_is_temperature_unsupported( $msg ) ) {
			unset( $body['temperature'] );
			$response = wp_remote_post(
				$url,
				array(
					'headers' => $headers,
					'body'    => wp_json_encode( $body ),
					'timeout' => max( 15, $timeout ),
				)
			);
			if ( ! is_wp_error( $response ) ) {
				$code = (int) wp_remote_retrieve_response_code( $response );
				$raw  = wp_remote_retrieve_body( $response );
				$data = json_decode( $raw, true );
				if ( is_array( $data ) && ! empty( $data['ok'] ) && ! empty( $data['content'] ) ) {
					// Hinweis der 200-Antwort (update/connect/license) kurz merken, siehe oben.
					if ( ! empty( $data['notice'] ) && function_exists( 'wi_ai_relay_notice_remember' ) ) {
						wi_ai_relay_notice_remember( $data );
					}
					// Der Bericht des Relays ueber das freie Kontingent (OPTIN-11), siehe unten.
					if ( function_exists( 'wi_ai_relay_free_answers_report' ) ) {
						wi_ai_relay_free_answers_report( $data );
					}
					if ( ! empty( $data['quota'] ) && function_exists( 'wi_inclusive_tokens_apply_node_quota' ) ) {
						wi_inclusive_tokens_apply_node_quota( $data['quota'] );
					}
					return array(
						'ok'       => true,
						'content'  => (string) $data['content'],
						'raw'      => $raw,
						'provider' => isset( $data['provider'] ) ? (string) $data['provider'] : '',
						'model'    => isset( $data['model'] ) ? (string) $data['model'] : '',
						'via'      => 'node',
						'quota'    => isset( $data['quota'] ) && is_array( $data['quota'] ) ? $data['quota'] : array(),
						// #P1d: usage durchreichen, damit der Turn-Log Prompt-Caching belegen kann
						// (cache_read_input_tokens). Ohne diese Zahl ist die Ersparnis eine Behauptung.
						'usage'    => isset( $data['usage'] ) && is_array( $data['usage'] ) ? $data['usage'] : array(),
						// finish_reason: ob das Modell wirklich fertig war (stop) oder am
						// max_tokens-Deckel abgeschnitten wurde (length). Ohne diese Marke
						// ginge ein abgeschnittener Text unerkannt als vollstaendige Antwort
						// durch — genau der Schaden, den wir hier beseitigen. Unbekannt/fehlend
						// zaehlt als other, nie als stop — stop ist nur belegt, wenn der Relay
						// es selbst sagt.
						'finish_reason' => isset( $data['finish_reason'] ) ? (string) $data['finish_reason'] : 'other',
						// DER FLUSS (Phase 2a, Tobias 2026-10-06): additiv, siehe oben.
						'flow'     => isset( $data['flow'] ) && is_array( $data['flow'] ) ? $data['flow'] : array(),
						'sprache'  => isset( $data['sprache'] ) && is_array( $data['sprache'] ) ? $data['sprache'] : array(),
						// Siehe oben: der Relay-Hinweis reist additiv mit.
						'notice'   => isset( $data['notice'] ) ? sanitize_key( (string) $data['notice'] ) : '',
						'oberflaeche' => isset( $data['oberflaeche'] ) && is_array( $data['oberflaeche'] ) ? $data['oberflaeche'] : array(),
					);
				}
				$msg = is_array( $data ) && ! empty( $data['error'] ) ? (string) $data['error'] : 'relay_error_http_' . $code;
			}
		}
		// Auch ein Nein ausserhalb von 401 (z. B. site_not_activated mit anderem Status) merken,
		// damit die Verbinden-Karte am Fehler haengt und nicht an der fehlenden Verbindung.
		if ( function_exists( 'wi_ai_relay_gate_note_from_error' ) ) {
			wi_ai_relay_gate_note_from_error( $msg );
		}
		return array(
			'ok'    => false,
			'error' => $msg,
			'via'   => 'node',
			'raw'   => $raw,
		);
	}

	// Freies Kontingent (OPTIN-11, Tobias 2026-11-13): der Relay meldet in jeder Antwort, wie
	// viele freie Antworten der Seite bleiben. Der Stand wird gemerkt, damit die Zeile mit dem
	// Feld neben der richtigen Antwort stehen kann. Nur der Relay entscheidet, hier wird nur
	// sein Bericht abgelegt.
	if ( function_exists( 'wi_ai_relay_free_answers_report' ) ) {
		wi_ai_relay_free_answers_report( $data );
	}

	if ( ! empty( $data['quota'] ) && function_exists( 'wi_inclusive_tokens_apply_node_quota' ) ) {
		wi_inclusive_tokens_apply_node_quota( $data['quota'] );
	}

	// Hinweis der 200-Antwort (update/connect/license) kurz merken, damit die Oberflaeche
	// den passenden Chip zeigt. Der content geht unveraendert als Agenten-Blase an den Host.
	if ( ! empty( $data['notice'] ) && function_exists( 'wi_ai_relay_notice_remember' ) ) {
		wi_ai_relay_notice_remember( $data );
	}

	return array(
		'ok'       => true,
		'content'  => (string) $data['content'],
		'raw'      => $raw,
		'provider' => isset( $data['provider'] ) ? (string) $data['provider'] : '',
		'model'    => isset( $data['model'] ) ? (string) $data['model'] : '',
		'via'      => 'node',
		// Der Relay gibt den Kanal zurueck, den der Aufrufer geschickt hat (2026-10-24).
		'channel'  => isset( $data['channel'] ) ? sanitize_key( (string) $data['channel'] ) : '',
		'quota'    => isset( $data['quota'] ) && is_array( $data['quota'] ) ? $data['quota'] : array(),
		// #P1d: siehe oben — usage fuer den Caching-Nachweis durchreichen.
		'usage'    => isset( $data['usage'] ) && is_array( $data['usage'] ) ? $data['usage'] : array(),
		// finish_reason: siehe oben — ob das Modell fertig war oder am max_tokens-Deckel
		// abschnitt. Unbekannt/fehlend => other, nie stop.
		'finish_reason' => isset( $data['finish_reason'] ) ? (string) $data['finish_reason'] : 'other',
		// DER FLUSS (Phase 2a, Tobias 2026-10-06): additiv, siehe oben. Der dritte
		// Rueckgabeort dieser Funktion — ohne ihn verliert der Normalfall (kein
		// temperature-Fallback) den Fluss still.
		'flow'     => isset( $data['flow'] ) && is_array( $data['flow'] ) ? $data['flow'] : array(),
		'sprache'  => isset( $data['sprache'] ) && is_array( $data['sprache'] ) ? $data['sprache'] : array(),
		// Siehe oben: der Relay-Hinweis reist additiv mit.
		'notice'   => isset( $data['notice'] ) ? sanitize_key( (string) $data['notice'] ) : '',
		'oberflaeche' => isset( $data['oberflaeche'] ) && is_array( $data['oberflaeche'] ) ? $data['oberflaeche'] : array(),
	);
}

/**
 * Direct Anthropic call (fallback when relay unavailable).
 *
 * @param array  $messages Messages.
 * @param string $model    Model id.
 * @param array  $args     max_tokens, temperature, timeout.
 * @return array{ok:bool,content?:string,error?:string,raw?:string,via?:string}
 */
function wi_ai_anthropic_chat_direct( $messages, $model, $args = array() ) {
	$key = wi_ai_server_anthropic_key();
	if ( '' === $key ) {
		return array( 'ok' => false, 'error' => 'anthropic_key_missing', 'via' => 'direct' );
	}

	$system        = '';
	$anth_messages = array();
	foreach ( (array) $messages as $m ) {
		$role = isset( $m['role'] ) ? (string) $m['role'] : 'user';
		$text = isset( $m['content'] ) ? (string) $m['content'] : '';
		if ( 'system' === $role ) {
			$system .= ( '' === $system ? '' : "\n\n" ) . $text;
			continue;
		}
		if ( 'assistant' !== $role ) {
			$role = 'user';
		}
		$anth_messages[] = array(
			'role'    => $role,
			'content' => $text,
		);
	}
	if ( empty( $anth_messages ) ) {
		$anth_messages[] = array(
			'role'    => 'user',
			'content' => $system ? $system : 'Respond with valid JSON only.',
		);
		$system = '';
	}

	$body = array(
		'model'      => (string) $model,
		'max_tokens' => max( 1, isset( $args['max_tokens'] ) ? (int) $args['max_tokens'] : 2000 ),
		'messages'   => $anth_messages,
	);
	if ( '' !== $system ) {
		$body['system'] = $system;
	}
	if ( ! wi_ai_chat_omit_temperature( '', (string) $model ) && isset( $args['temperature'] ) ) {
		$body['temperature'] = (float) $args['temperature'];
	}

	$response = wp_remote_post(
		'https://api.anthropic.com/v1/messages',
		array(
			'headers' => array(
				'x-api-key'         => $key,
				'anthropic-version' => '2023-06-01',
				'Content-Type'      => 'application/json',
			),
			'body'    => wp_json_encode( $body ),
			'timeout' => isset( $args['timeout'] ) ? (int) $args['timeout'] : 120,
		)
	);

	if ( is_wp_error( $response ) ) {
		return array( 'ok' => false, 'error' => $response->get_error_message(), 'via' => 'direct' );
	}

	$raw  = wp_remote_retrieve_body( $response );
	$data = json_decode( $raw, true );
	if ( isset( $data['error'] ) ) {
		$msg = is_array( $data['error'] ) && isset( $data['error']['message'] ) ? $data['error']['message'] : 'Unknown error';
		return array( 'ok' => false, 'error' => $msg, 'raw' => $raw, 'via' => 'direct' );
	}

	$text = '';
	if ( isset( $data['content'] ) && is_array( $data['content'] ) ) {
		foreach ( $data['content'] as $block ) {
			if ( is_array( $block ) && isset( $block['type'], $block['text'] ) && 'text' === $block['type'] ) {
				$text .= (string) $block['text'];
			}
		}
	}
	if ( '' === $text ) {
		return array( 'ok' => false, 'error' => 'Invalid API response.', 'raw' => $raw, 'via' => 'direct' );
	}

	return array(
		'ok'      => true,
		'content' => $text,
		'raw'     => $raw,
		'model'   => $model,
		'via'     => 'direct',
	);
}

/**
 * Direct Perplexity call (fallback).
 *
 * @param array  $messages Messages.
 * @param string $model    sonar|sonar-pro.
 * @param array  $args     max_tokens, temperature, timeout.
 * @param string $api_key  Bearer key.
 * @return array{ok:bool,content?:string,error?:string,raw?:string,via?:string}
 */
function wi_ai_perplexity_chat_direct( $messages, $model, $args, $api_key ) {
	$api_key = (string) $api_key;
	if ( '' === $api_key ) {
		return array( 'ok' => false, 'error' => 'perplexity_key_missing', 'via' => 'direct' );
	}

	$response = wp_remote_post(
		'https://api.perplexity.ai/chat/completions',
		array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $api_key,
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode(
				array(
					'model'       => (string) $model,
					'messages'    => array_values( (array) $messages ),
					'temperature' => isset( $args['temperature'] ) ? (float) $args['temperature'] : 0.5,
					'max_tokens'  => max( 1, isset( $args['max_tokens'] ) ? (int) $args['max_tokens'] : 2000 ),
				)
			),
			'timeout' => isset( $args['timeout'] ) ? (int) $args['timeout'] : 120,
		)
	);

	if ( is_wp_error( $response ) ) {
		return array( 'ok' => false, 'error' => $response->get_error_message(), 'via' => 'direct' );
	}

	$raw  = wp_remote_retrieve_body( $response );
	$data = json_decode( $raw, true );
	if ( isset( $data['error'] ) ) {
		$msg = is_array( $data['error'] ) && isset( $data['error']['message'] ) ? $data['error']['message'] : 'Unknown error';
		return array( 'ok' => false, 'error' => $msg, 'raw' => $raw, 'via' => 'direct' );
	}
	if ( ! isset( $data['choices'][0]['message']['content'] ) ) {
	 return array( 'ok' => false, 'error' => 'Invalid API response.', 'raw' => $raw, 'via' => 'direct' );
	}

	return array(
		'ok'      => true,
		'content' => (string) $data['choices'][0]['message']['content'],
		'raw'     => $raw,
		'model'   => $model,
		'via'     => 'direct',
	);
}

/**
 * Stufe 7 (Bauplan 1.2/1.3): ein Zug des neuen Flusses.
 *
 * Anders als wi_ai_node_chat_request() braucht diese Antwort KEIN `content` — der Relay
 * liefert `say`, `flow`, `sprache` und `oberflaeche` als eigene Felder. Der Aufrufer bekommt
 * das geparste JSON und entscheidet selbst, was er davon zeigt.
 *
 * @param array $args door, locale, facts, signals, spaeter, verlauf, ereignis, session_id, rev.
 * @return array Geparste Relay-Antwort oder {ok:false, error}.
 */
function wi_ai_node_flow_turn( $args = array() ) {
	if ( ! wi_ai_node_relay_enabled() ) {
		return array( 'ok' => false, 'error' => 'relay_disabled' );
	}
	$a = is_array( $args ) ? $args : array();
	$door = isset( $a['door'] ) ? sanitize_key( (string) $a['door'] ) : 'prompter';
	if ( ! in_array( $door, array( 'prompter', 'studio', 'mini', 'mcp' ), true ) ) {
		$door = 'prompter';
	}
	$body = array(
		'task'      => 'flow_turn',
		'async'     => false,
		'door'      => $door,
		'locale'    => isset( $a['locale'] ) ? sanitize_key( (string) $a['locale'] ) : 'de',
		'facts'     => isset( $a['facts'] ) && is_array( $a['facts'] ) ? $a['facts'] : array(),
		'signals'   => isset( $a['signals'] ) && is_array( $a['signals'] ) ? $a['signals'] : array(),
		'spaeter'   => isset( $a['spaeter'] ) && is_array( $a['spaeter'] ) ? $a['spaeter'] : array(),
		'verlauf'   => isset( $a['verlauf'] ) && is_array( $a['verlauf'] ) ? $a['verlauf'] : array(),
		'ereignis'  => isset( $a['ereignis'] ) && is_array( $a['ereignis'] ) ? $a['ereignis'] : array( 'art' => 'laden' ),
		'site_url'  => untrailingslashit( (string) home_url() ),
		// STUFE 8, WEG A: der neue Weg traegt, was der Altweg trug. Referenz-Material und
		// Bilder reisen nur in DIESEM Zug; ein Bild steht nie im Verlauf. Die Zeitzone gehoert
		// zum Host, nicht zur Installation (dieselbe Regel wie beim alten Chat).
		'referenz'  => isset( $a['referenz'] ) ? (string) $a['referenz'] : '',
		'bilder'    => isset( $a['bilder'] ) && is_array( $a['bilder'] ) ? $a['bilder'] : array(),
		'tz'        => isset( $a['tz'] ) ? (string) $a['tz'] : '',
	);
	if ( function_exists( 'wi_node_get_site_key' ) ) {
		$body['site_key'] = (string) wi_node_get_site_key();
	}
	if ( function_exists( 'wi_prompter_session_key' ) ) {
		$body['quota_key'] = (string) wi_prompter_session_key();
	}
	if ( isset( $a['session_id'] ) && '' !== (string) $a['session_id'] ) {
		$sid = preg_replace( '/[^a-f0-9]/i', '', (string) $a['session_id'] );
		if ( strlen( (string) $sid ) >= 8 ) {
			$body['session_id'] = substr( (string) $sid, 0, 32 );
		}
	}
	if ( isset( $a['rev'] ) && is_numeric( $a['rev'] ) ) {
		$body['rev'] = (int) $a['rev'];
	}
	if ( defined( 'WEBINARIGNITION_VERSION' ) ) {
		$body['plugin_version'] = (string) WEBINARIGNITION_VERSION;
	}
	$url     = wi_ai_node_chat_url();
	$headers = function_exists( 'wi_node_json_headers' ) ? wi_node_json_headers() : array( 'Content-Type' => 'application/json' );
	if ( function_exists( 'wi_ai_relay_auth_headers' ) ) {
		$headers = array_merge( $headers, wi_ai_relay_auth_headers() );
	}
	$response = wp_remote_post(
		$url,
		array(
			'headers' => $headers,
			'body'    => wp_json_encode( $body ),
			'timeout' => isset( $a['timeout'] ) ? max( 15, (int) $a['timeout'] ) : 90,
		)
	);
	if ( is_wp_error( $response ) ) {
		return array( 'ok' => false, 'error' => $response->get_error_message(), 'via' => 'node' );
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	$raw  = wp_remote_retrieve_body( $response );
	$data = json_decode( $raw, true );
	if ( ! is_array( $data ) ) {
		return array( 'ok' => false, 'error' => 'relay_bad_json', 'code' => $code, 'via' => 'node' );
	}
	if ( 404 === $code && isset( $data['error'] ) && 'flow_turn_aus' === (string) $data['error'] ) {
		return array( 'ok' => false, 'error' => 'flow_turn_aus', 'code' => 404, 'via' => 'node' );
	}
	$data['code'] = $code;
	$data['via']  = 'node';
	return $data;
}

/**
 * Whether any AI path is ready (relay or direct keys).
 *
 * @return bool
 */
function wi_ai_provider_paths_ready() {
	if ( wi_ai_node_relay_enabled() ) {
		$health = wi_ai_node_relay_health();
		if ( ! empty( $health['available'] ) ) {
			return true;
		}
	}
	if ( function_exists( 'wi_ai_resolve_credentials' ) ) {
		$creds = wi_ai_resolve_credentials();
		if ( ! empty( $creds['ready'] ) && ! empty( $creds['key'] ) ) {
			return true;
		}
	}
	if ( '' !== wi_ai_server_anthropic_key() ) {
		return true;
	}
	return false;
}

