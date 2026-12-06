<?php
/**
 * WebinarIgnition Agent REST + admin surface (P1 · #A1119).
 *
 * Exposes the Capability Kernel over the `wi/v1` REST namespace (App
 * Password friendly) and a minimal admin "Plan Preview" page. All routes and
 * the page require `manage_options`.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AI Agent surface — Beta, all installs (manage_options + learn consent on use).
 *
 * @return bool
 */
function wi_agent_is_enabled() {
	$enabled = true;
	if ( defined( 'WI_AGENT_FORCE_DISABLE' ) && WI_AGENT_FORCE_DISABLE ) {
		$enabled = false;
	}
	if ( defined( 'WI_AGENT_FORCE_ENABLE' ) && WI_AGENT_FORCE_ENABLE ) {
		$enabled = true;
	}
	/**
	 * Filter whether the AI Agent admin + REST surface is available.
	 *
	 * @param bool $enabled Default true (Beta).
	 */
	return (bool) apply_filters( 'wi_agent_is_enabled', $enabled );
}

/**
 * Admin menu label for the Agent (English source; Loco → e.g. KI-Agent (Beta)).
 *
 * @return string
 */
function wi_agent_menu_label() {
	return __( 'AI Agent (Beta)', 'webinar-ignition' );
}

/**
 * Shared permission callback for every agent route.
 *
 * @return bool|WP_Error
 */
function wi_agent_rest_permission() {
	if ( ! wi_agent_is_enabled() ) {
		return new WP_Error(
			'wi_agent_disabled',
			__( 'The AI Agent is not available on this site.', 'webinar-ignition' ),
			array( 'status' => 403 )
		);
	}
	return current_user_can( 'manage_options' );
}

/**
 * User meta key: unix timestamp when Agent learn/telemetry consent was accepted (#A1205).
 */
function wi_agent_learn_consent_meta_key() {
	return 'wi_agent_learn_consent_at';
}

/**
 * Option name of the ONE learning switch (P9, Tobias 2026-08-29).
 *
 * Eine Site, ein Schalter — im Zahnrad des Agenten, auf der Seite des Gastgebers.
 * Der MCP-Weg folgt ihm, das Frontend zeigt nur einen Hinweistext und KEINEN
 * zweiten Schalter. Zwei Schalter für dieselbe Sache sind zwei Wahrheiten.
 *
 * @return string
 */
function wi_agent_learn_switch_option() {
	return 'wi_agent_learning_enabled';
}

/**
 * Lernt der Assistent mit? (P9)
 *
 * STANDARD AN. Es ist der selbstlernende WebinarIgnition-Assistent — dass er aus
 * seinen eigenen Läufen besser wird, ist seine Art zu arbeiten, nicht ein Zusatz,
 * den man erst freischaltet. Wer es nicht will, macht EINEN Schalter aus.
 *
 * @return bool
 */
function wi_agent_learn_enabled() {
	$value = get_option( wi_agent_learn_switch_option(), '1' );

	/**
	 * Den Lern-Schalter überschreiben.
	 *
	 * @param bool $enabled Ob mitgelernt wird.
	 */
	return (bool) apply_filters( 'wi_agent_learn_enabled', ( '0' !== (string) $value ) );
}

/**
 * Den Lern-Schalter setzen (P9).
 *
 * @param bool $on An oder aus.
 * @return bool
 */
function wi_agent_learn_set_enabled( $on ) {
	return update_option( wi_agent_learn_switch_option(), $on ? '1' : '0', false );
}

/**
 * Whether the current user accepted Agent learning/telemetry (once).
 *
 * P9 (Tobias 2026-08-29): DIE EINWILLIGUNGS-SPERRE IST WEG.
 *
 * Sie stand vor der Tür des Assistenten und verlangte ein Häkchen, bevor der
 * Gastgeber überhaupt anfangen durfte — für ein Werkzeug, das ohnehin nur in
 * seinem eigenen wp-admin läuft und dessen Lernen keine Teilnehmerdaten anfasst
 * (dafür sorgt unverändert der Datenschutz-Wächter in wi-agent-privacy-gate.php
 * und wi_agent_learn_scrub_contact_data()). Ein Häkchen, das jeder setzt, um
 * weiterzukommen, ist keine Einwilligung — es ist eine Hürde mit Alibi.
 *
 * An ihre Stelle tritt EIN Schalter (wi_agent_learn_enabled()) plus ein
 * Hinweistext. Diese Funktion bleibt bestehen, damit kein Aufrufer bricht, und
 * meldet jetzt den Zustand des Schalters.
 *
 * @return bool
 */
function wi_agent_learn_consent_given() {
	return wi_agent_learn_enabled();
}

/**
 * Anonymized session id for funnel correlation (#A1237 P114).
 *
 * One id per conversation, not one per host forever (#A1304, 0z6): the id used to be minted once
 * and kept in user meta, so 126 of 216 learn entries carried the same id across several days and
 * three plugin versions. Drop-offs and repeats — two of the three error kinds this log exists for —
 * were then impossible to tell apart, and a topic jump inside "one" session looked like an agent
 * fault when it was really two conversations. A pause longer than the idle window starts a new id.
 * Still pseudonymous, still per user, no new field on the wire.
 *
 * @return string 16-char hex hash.
 */
function wi_agent_learn_session_id() {
	$uid = get_current_user_id();
	if ( $uid < 1 ) {
		return '';
	}
	$key      = 'wi_agent_learn_sid';
	$seen_key = 'wi_agent_learn_sid_seen';
	$sid      = get_user_meta( $uid, $key, true );
	$seen     = (int) get_user_meta( $uid, $seen_key, true );
	$now      = time();
	/**
	 * Idle gap after which the next agent request counts as a new conversation.
	 *
	 * @param int $seconds Default 30 minutes. 0 disables the rollover.
	 */
	$idle = (int) apply_filters( 'wi_agent_learn_session_idle_seconds', 30 * MINUTE_IN_SECONDS );
	if ( ! is_string( $sid ) || strlen( $sid ) < 8 || ( $seen > 0 && $idle > 0 && ( $now - $seen ) > $idle ) ) {
		$sid = wp_generate_password( 16, false, false );
		update_user_meta( $uid, $key, $sid );
		$seen = 0;
	}
	// One write per minute is enough to keep the window alive without a DB write per logged event.
	if ( $now - $seen >= MINUTE_IN_SECONDS ) {
		update_user_meta( $uid, $seen_key, $now );
	}
	return substr( hash( 'sha256', $sid . '|' . $uid ), 0, 16 );
}

/**
 * Option key of the rolling LOCAL turn log (#A1301). Host-authored agent traffic only:
 * chat turns + build/apply outcomes, so a real test session can be reconstructed even when
 * the relay ingest call fails. Never participant/lead data.
 */
function wi_agent_turn_log_option_key() {
	return 'wi_agent_turn_log';
}

/** How many entries the local rolling log keeps. */
function wi_agent_turn_log_max() {
	return (int) apply_filters( 'wi_agent_turn_log_max', 300 );
}

/**
 * Append one entry to the local rolling agent log. Fail-safe by contract: any problem is
 * swallowed so a chat turn is never broken or slowed by logging.
 *
 * @param string              $event Event slug (chat_turn|build_apply|...).
 * @param array<string,mixed> $data  Already-scrubbed payload.
 * @return void
 */
function wi_agent_turn_log_add( $event, $data = array() ) {
	try {
		$key = wi_agent_turn_log_option_key();
		$log = get_option( $key, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		$log[] = array(
			'ts'         => time(),
			'event'      => sanitize_key( (string) $event ),
			'user'       => get_current_user_id(),
			'session_id' => function_exists( 'wi_agent_learn_session_id' ) ? wi_agent_learn_session_id() : '',
			'version'    => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '',
			'data'       => is_array( $data ) ? $data : array(),
		);
		$max = wi_agent_turn_log_max();
		if ( count( $log ) > $max ) {
			$log = array_slice( $log, -$max );
		}
		update_option( $key, $log, false );
		// WI-Lern-Telemetrie (2026-09-06): nach jedem Eintrag pruefen, ob gerade ein nicht-gruener
		// Turn im Fenster liegt und ein Fehler-Buendel zum Relay gehoert. Fail-safe wie alles hier.
		if ( function_exists( 'wi_agent_learn_maybe_report_trouble' ) ) {
			wi_agent_learn_maybe_report_trouble();
		}
	} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
		// Logging must never surface.
	} catch ( Error $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
		// Logging must never surface.
	}
}

/**
 * Read the local rolling agent log back (newest last).
 *
 * @param int    $limit Max entries.
 * @param string $event Optional event filter.
 * @return array<int,array<string,mixed>>
 */
function wi_agent_turn_log_get( $limit = 20, $event = '' ) {
	$log = get_option( wi_agent_turn_log_option_key(), array() );
	if ( ! is_array( $log ) ) {
		return array();
	}
	if ( '' !== $event ) {
		$log = array_values(
			array_filter(
				$log,
				function ( $row ) use ( $event ) {
					return is_array( $row ) && isset( $row['event'] ) && $row['event'] === $event;
				}
			)
		);
	}
	$limit = max( 1, (int) $limit );
	return array_slice( $log, -$limit );
}

/**
 * WI-Lern-Telemetrie — Fehler-Buendel statt perfektem Themen-Cluster (THEMA-wi-telemetrie-agb,
 * 2026-09-06, Tobias: "draussen lernen — nur nicht-gruene Turns zum Relay").
 *
 * Wenn ein Chat-Turn NICHT gruen ist (Engine-Note claimed_change_without_action / prose_fallback
 * / ok:false, ein text_draft-Retry auf dasselbe Thema, oder der Gast macht eine Aenderung
 * rueckgaengig), werden die Meldungen der letzten ~2 Minuten als EIN Buendel in den vorhandenen
 * Relay-Lernfluss geschickt — dieselbe /v1/agent-learn-Tuer und dieselbe agent-learn.jsonl wie
 * wi_agent_learn_emit(). Kein neuer Kanal, kein neuer Loop.
 *
 * Bewusst einfach (Tobias): Zeitfenster statt Themen-Analyse, KEINE Personen-/Webinar-Zuordnung.
 * Es reisen nur Text (Messages/say), ts, Version und surface; jede Zeile laeuft durch
 * wi_agent_learn_scrub_contact_data(). Kategorie: text_changes/small_changes (Mini-Edit-Flows)
 * bzw. global (Engine-Noten, irgendwo kommt nichts weiter). Gruene Turns bleiben unveraendert
 * lokal — dieser Pfad beruehrt sie nie.
 */

/** Option key: wann/welches Signal zuletzt als Buendel gemeldet wurde (Rate-Floor + Dedupe). */
function wi_agent_learn_trouble_sent_option_key() {
	return 'wi_agent_learn_trouble_sent';
}

/** Option key: kurzer Aufschub, bis der finale Chat-Turn eines text_draft_retry da ist. */
function wi_agent_learn_trouble_pending_option_key() {
	return 'wi_agent_learn_trouble_pending';
}

/** Wie viele Sekunden zurueck die Meldungen zum Buendel gehoeren (~45 s bis ~2 min, Tobias). */
function wi_agent_learn_trouble_window_seconds() {
	return (int) apply_filters( 'wi_agent_learn_trouble_window_seconds', 120 );
}

/** Mindestabstand zwischen zwei Buendeln (Rate-Floor; verhindert Wellen auf ein Signal). */
function wi_agent_learn_trouble_rate_floor_seconds() {
	return (int) apply_filters( 'wi_agent_learn_trouble_rate_floor_seconds', 60 );
}

/**
 * Kategorie eines nicht-gruenen Turns, oder '' wenn der Turn gruen ist (nichts senden).
 *
 * @param mixed $row Eine Zeile des lokalen Rolling-Logs (wi_agent_turn_log_get/…).
 * @return string 'text_changes' | 'small_changes' | 'global' | '' (gruen).
 */
function wi_agent_turn_log_trouble_category( $row ) {
	if ( ! is_array( $row ) ) {
		return '';
	}
	$evt  = isset( $row['event'] ) ? (string) $row['event'] : '';
	$data = ( isset( $row['data'] ) && is_array( $row['data'] ) ) ? $row['data'] : array();

	if ( 'text_draft_retry' === $evt || 'chat_undo' === $evt ) {
		// Retry auf dasselbe Thema bzw. "User macht rueckgaengig" — beides Mini-Edit-Flows.
		return 'text_changes';
	}
	if ( 'chat_turn' !== $evt ) {
		// build_apply/relay_capacity/gentle_pause haben ihre eigenen bestehenden Lern-Kanaele.
		return '';
	}
	$note    = isset( $data['note'] ) ? (string) $data['note'] : '';
	$surface = isset( $data['surface'] ) ? (string) $data['surface'] : '';
	if ( false !== strpos( $note, 'prose_fallback' ) ) {
		return 'text_changes';
	}
	if ( false !== strpos( $note, 'claimed_change_without_action' ) ) {
		return ( 'frontend' === $surface ) ? 'small_changes' : 'global';
	}
	if ( false !== strpos( $note, 'claimed_build_without_action' ) ) {
		return 'global';
	}
	// Erst jetzt gilt: ein gruener Turn (ok:true, keine Engine-Note) bleibt lokal — kein Versand.
	if ( ! empty( $data['ok'] ) ) {
		return '';
	}
	// Ein harter Turn-Fehler (ok:false) — "hier kommt nichts weiter" ohne Struktur.
	return 'global';
}

/**
 * Eine Log-Zeile auf die drei Text-Felder reduzieren, die reisen duerfen.
 * Bewusst KEIN user/session_id/webinar_id/campaign — nur ts + evt + note + surface + Text.
 *
 * @param mixed $row Log-Zeile.
 * @return array|null Null, wenn nichts Sendenwertes drin ist.
 */
function wi_agent_learn_trouble_item_from_row( $row ) {
	if ( ! is_array( $row ) ) {
		return null;
	}
	$evt = isset( $row['event'] ) ? (string) $row['event'] : '';
	if ( '' === $evt ) {
		return null;
	}
	$item = array(
		'ts'  => isset( $row['ts'] ) ? (int) $row['ts'] : 0,
		'evt' => sanitize_key( substr( $evt, 0, 32 ) ),
	);
	$data = ( isset( $row['data'] ) && is_array( $row['data'] ) ) ? $row['data'] : array();

	$note = isset( $data['note'] ) ? (string) $data['note'] : '';
	if ( '' !== $note ) {
		$item['note'] = sanitize_key( substr( $note, 0, 64 ) );
	}
	$surface = isset( $data['surface'] ) ? (string) $data['surface'] : '';
	if ( '' === $surface && in_array( $evt, array( 'text_draft_retry', 'chat_undo' ), true ) ) {
		$surface = 'frontend'; // Beide kommen nur aus dem Mini-Chat.
	}
	if ( '' !== $surface ) {
		$item['surface'] = sanitize_key( substr( $surface, 0, 24 ) );
	}
	if ( function_exists( 'wi_agent_learn_scrub_contact_data' ) ) {
		$user = isset( $data['message'] ) ? wi_agent_learn_scrub_contact_data( (string) $data['message'], 300 ) : '';
		if ( '' !== $user ) {
			$item['user'] = $user;
		}
		$say = isset( $data['say'] ) ? wi_agent_learn_scrub_contact_data( (string) $data['say'], 300 ) : '';
		if ( '' !== $say ) {
			$item['say'] = $say;
		}
	}
	return $item;
}

/**
 * Der eine Sender fuer ein Fehler-Buendel. Dieselbe Tuer wie wi_agent_learn_emit():
 * wi_agent_learn_node_ingest_url() + wi_node_json_headers(), gleiche JSONL, gleiche Fehler-Toleranz.
 *
 * @param string $category text_changes|small_changes|global.
 * @param array  $signal_row Die ausloesende Log-Zeile (nur fuer surface/Version).
 * @param array  $messages   Bereits reduzierte + gescrubbte Zeilen (Text + ts + evt + note).
 * @return void
 */
function wi_agent_learn_send_trouble_bundle( $category, $signal_row, $messages ) {
	if ( ! in_array( $category, array( 'text_changes', 'small_changes', 'global' ), true ) ) {
		return;
	}
	if ( empty( $messages ) ) {
		return;
	}
	if ( ! function_exists( 'wi_node_json_headers' ) || ! function_exists( 'wi_agent_learn_node_ingest_url' ) ) {
		return;
	}
	if ( ! (bool) apply_filters( 'wi_agent_learn_node_enabled', true ) ) {
		return;
	}
	$url = wi_agent_learn_node_ingest_url();
	if ( '' === $url ) {
		return;
	}
	$site_key = function_exists( 'wi_node_get_site_key' ) ? (string) wi_node_get_site_key() : '';
	$signal   = is_array( $signal_row ) ? $signal_row : array();
	$sdata    = ( isset( $signal['data'] ) && is_array( $signal['data'] ) ) ? $signal['data'] : array();
	$payload  = array(
		'event'          => 'trouble_bundle',
		'site_hash'      => $site_key ? substr( hash( 'sha256', $site_key ), 0, 16 ) : '',
		'kernel_version' => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '',
		'ts'             => time(),
		'category'       => $category,
		'messages'       => array_values( array_slice( $messages, 0, 10 ) ),
	);
	// Site-Bindung fuer den Token-Pfad (F4-Nachkontrolle, 2026-09-12): der Relay prueft
	// claims.skey gegen body.site_key und weist einen blind request sonst mit site_mismatch
	// ab. Fuer den Lernspeicher sind beide Felder neutral (er kennt nur seine Positivliste).
	if ( '' !== $site_key ) {
		$payload['site_key'] = $site_key;
		$payload['quota_key'] = function_exists( 'wi_prompter_session_key' ) ? wi_prompter_session_key() : '';
	}
	$payload['site_url'] = untrailingslashit( (string) home_url() );
	$surface = isset( $sdata['surface'] ) ? (string) $sdata['surface'] : '';
	if ( '' === $surface && isset( $signal['event'] ) && in_array( (string) $signal['event'], array( 'text_draft_retry', 'chat_undo' ), true ) ) {
		$surface = 'frontend';
	}
	if ( '' !== $surface ) {
		$payload['surface'] = sanitize_key( substr( $surface, 0, 24 ) );
	}

	// Gleiche Hintergrund-Logik wie wi_agent_learn_emit(): im CLI/Cron blockend mit knapper Frist
	// (sonst endet der Prozess, bevor die Leitung geleert ist), im Browser nicht-blockend.
	$wi_in_background = ( defined( 'WP_CLI' ) && WP_CLI )
		|| ( defined( 'DOING_CRON' ) && DOING_CRON )
		|| did_action( 'action_scheduler_before_execute' );

	$headers = wi_node_json_headers();
	// AI-Relay braucht den Token (Prüfer-Befund F4, 2026-09-12): der geteilte Schluessel allein
	// reicht nach dem Key-Cutover nicht — ohne Token fiele das Lernbuch still weg.
	if ( function_exists( 'wi_ai_relay_auth_headers' ) ) {
		$headers = array_merge( $headers, wi_ai_relay_auth_headers() );
	}
	$args = array(
		'timeout'  => $wi_in_background ? 3 : 2,
		'blocking' => $wi_in_background,
		'headers'  => $headers,
		'body'     => wp_json_encode( $payload ),
	);

	$wi_res = wp_remote_post( $url, $args );

	// Kein stiller Rueckfall im Hintergrund: geht das Buendel dort verloren, wissen wir es.
	if ( $wi_in_background && function_exists( 'wi_degrade' ) ) {
		if ( is_wp_error( $wi_res ) ) {
			wi_degrade( 'agent_learn', 'trouble_bundle_send_failed', array( 'category' => $category ) );
		} elseif ( (int) wp_remote_retrieve_response_code( $wi_res ) >= 300 ) {
			wi_degrade(
				'agent_learn',
				'trouble_bundle_refused',
				array(
					'category' => $category,
					'code'     => (int) wp_remote_retrieve_response_code( $wi_res ),
				)
			);
		}
	}
}

/**
 * Nach jedem neuen Rolling-Log-Eintrag: liegt ein nicht-gruener Turn im Zeitfenster, der noch
 * nicht gemeldet wurde? Dann ein Buendel senden (Text + ts + Version + surface der letzten
 * ~2 Minuten). Fail-safe, blockiert nie; gruene Turns erzeugen nie ein Buendel.
 *
 * @return void
 */
function wi_agent_learn_maybe_report_trouble() {
	try {
		if ( function_exists( 'wi_agent_learn_enabled' ) && ! wi_agent_learn_enabled() ) {
			return;
		}
		if ( function_exists( 'wi_tracking_skip_agent_learn' ) && wi_tracking_skip_agent_learn() ) {
			return;
		}
		if ( ! function_exists( 'wi_agent_learn_node_ingest_url' ) ) {
			return;
		}
		if ( '' === wi_agent_learn_node_ingest_url() ) {
			return;
		}

		$log = get_option( wi_agent_turn_log_option_key(), array() );
		if ( ! is_array( $log ) || empty( $log ) ) {
			return;
		}

		$now    = time();
		$window = wi_agent_learn_trouble_window_seconds();

		// Das NEUESTE Signal nur innerhalb des Fensters (ein alter Fehler aus gestern darf nie
		// ein frisches Buendel ausloesen — sonst sendet jeder spaetere Turn die alte Welle).
		$signal_category = '';
		$signal_row      = null;
		$signal_index    = -1;
		for ( $i = count( $log ) - 1; $i >= 0; $i-- ) {
			if ( ! is_array( $log[ $i ] ) || ! isset( $log[ $i ]['ts'] ) ) {
				continue;
			}
			if ( $now - (int) $log[ $i ]['ts'] > $window ) {
				break; // Alles aeltere liegt ausserhalb des Zeitfensters.
			}
			$category = wi_agent_turn_log_trouble_category( $log[ $i ] );
			if ( '' !== $category ) {
				$signal_category = $category;
				$signal_row      = $log[ $i ];
				$signal_index    = $i;
				break;
			}
		}
		if ( '' === $signal_category || ! is_array( $signal_row ) ) {
			return;
		}

		$evt = isset( $signal_row['event'] ) ? (string) $signal_row['event'] : '';

		// text_draft_retry wird MITTEN im Lauf notiert; der finale Chat-Turn derselben Anfrage
		// folgt Sekunden spaeter. Erst dann senden (das Buendel zeigt auch das Ergebnis des
		// Retry: Draft angenommen / ehrliche Rueckfrage). Nur aufschieben, solange der Retry die
		// NEUESTE Zeile ist — ist schon etwas gefolgt (der finale Turn), wird sofort gesendet.
		// Ohne die Index-Bedingung wuerde jeder spaetere Turn den Retry erneut aufschieben und
		// ein nie gesendetes Buendel hinterlassen (gemessen im Staging-Test 2026-09-06).
		if ( 'text_draft_retry' === $evt && $signal_index === ( count( $log ) - 1 ) ) {
			update_option( wi_agent_learn_trouble_pending_option_key(), $now, false );
			return;
		}

		$pending = (int) get_option( wi_agent_learn_trouble_pending_option_key(), 0 );
		if ( $pending > 0 && ( $now - $pending ) > 30 ) {
			delete_option( wi_agent_learn_trouble_pending_option_key() );
			$pending = 0;
		}

		// Rate-Floor + Dedupe: dasselbe Signal nie zweimal, neue Signale erst nach Ablauf senden.
		$sent           = get_option( wi_agent_learn_trouble_sent_option_key(), array() );
		$sent           = is_array( $sent ) ? $sent : array();
		$last_sent_at   = isset( $sent['ts'] ) ? (int) $sent['ts'] : 0;
		$last_signal_ts = isset( $sent['signal_ts'] ) ? (int) $sent['signal_ts'] : 0;
		if ( ( $now - $last_sent_at ) < wi_agent_learn_trouble_rate_floor_seconds() ) {
			return;
		}
		if ( (int) $signal_row['ts'] <= $last_signal_ts ) {
			return;
		}

		// Meldungen des Fensters buendeln (neueste zuerst sammeln, dann chronologisch senden).
		$cutoff = (int) $signal_row['ts'] - $window;
		$items  = array();
		for ( $j = count( $log ) - 1; $j >= 0; $j-- ) {
			$r = $log[ $j ];
			if ( ! is_array( $r ) || ! isset( $r['ts'] ) ) {
				continue;
			}
			if ( (int) $r['ts'] < $cutoff ) {
				break;
			}
			$item = wi_agent_learn_trouble_item_from_row( $r );
			if ( null !== $item ) {
				$items[] = $item;
			}
			if ( count( $items ) >= 10 ) {
				break;
			}
		}
		if ( empty( $items ) ) {
			return;
		}

		wi_agent_learn_send_trouble_bundle( $signal_category, $signal_row, array_reverse( $items ) );

		update_option(
			wi_agent_learn_trouble_sent_option_key(),
			array(
				'ts'        => $now,
				'signal_ts' => (int) $signal_row['ts'],
			),
			false
		);
		if ( $pending > 0 ) {
			delete_option( wi_agent_learn_trouble_pending_option_key() );
		}
	} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
		// Telemetrie darf nie einen Turn brechen.
	} catch ( Error $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
		// Telemetrie darf nie einen Turn brechen.
	}
}

/**
 * Node ingest URL for anonymized learn events (#A1237 P114).
 *
 * E-003b correction (2026-07-29): E-003 swapped this to prefer wi_ai_node_relay_base_url()
 * on the premise that the realtime relay (nodejs-small-wildflower-8030.fly.dev) "has no
 * /v1/agent-learn route and answered 401 on every attempt". Both halves were re-measured and
 * neither holds: that app registers POST /v1/agent-learn (app.js), and the 401 came from its
 * requireApiKeyStrict middleware, i.e. a key mismatch — not a missing route. Probed live from
 * staging with wi_node_json_headers() (which does send X-WI-API-Key): it answers 200
 * {"success":true,"message":"learn event stored"} and its volume already held 262 rows,
 * including real chat turns from the same afternoon. "Never stored" was never true.
 *
 * Durability is what decides the order. This app mounts a Fly volume dedicated to exactly this
 * data (fly.toml [[mounts]] wi_agent_learn_data -> /data, 1GB, fra, added as #A1207). The AI
 * relay has no volume at all (verified with `fly volumes list`) and its own Dockerfile says its
 * data dir "resets on deploy" — so E-003 moved the learn log from a durable store onto a
 * deploy-volatile one, which defeats the point of collecting errors to evaluate later. The AI
 * relay stays the correct target for wi_ai_node_chat_request() (it owns the model calls); only
 * the learn log belongs on the volume. Same reasoning for
 * wi_agent_learn_fetch_digest_from_node() below — read where we write.
 *
 * @return string
 */
function wi_agent_learn_node_ingest_url() {
	// P10 (gemessen 29.08.2026): DAS LERNBUCH LIEGT AUF DEM KI-RELAY, NICHT AUF DEM
	// ECHTZEIT-SERVER. Hier wurde bisher zuerst wi_node_get_base_url() gefragt — das
	// ist der Socket.IO-Server fuer Live-Chat und CTA-Impulse
	// (nodejs-small-wildflower-8030.fly.dev). Der kennt `/v1/agent-learn` nicht und
	// antwortet mit 401. Da diese Adresse praktisch immer gesetzt ist, kam der zweite
	// Zweig — das richtige Relay (wi-node-ai-relay.fly.dev) — nie zum Zug.
	//
	// Das ist die Erklaerung fuer den Befund "Lernbuch vom Plugin: 0 von 1.044
	// Eintraegen". Es lag nicht an der Einwilligung und nicht am Schalter: die
	// Eintraege wurden gebaut, abgeschickt und an der falschen Tuer abgewiesen.
	//
	// Reihenfolge umgedreht. Der Echtzeit-Server bleibt als Ausweichweg stehen, damit
	// eine Installation ohne eigene Relay-Adresse nicht ploetzlich gar nichts sendet.
	$url = '';
	if ( function_exists( 'wi_ai_node_relay_base_url' ) ) {
		$base = rtrim( (string) wi_ai_node_relay_base_url(), '/' );
		if ( '' !== $base ) {
			$url = $base . '/v1/agent-learn';
		}
	}
	if ( '' === $url && function_exists( 'wi_node_get_base_url' ) ) {
		$base = rtrim( (string) wi_node_get_base_url(), '/' );
		if ( '' !== $base ) {
			$url = $base . '/v1/agent-learn';
		}
	}
	/**
	 * Filter Agent-learn Node URL.
	 *
	 * @param string $url Absolute URL.
	 */
	return (string) apply_filters( 'wi_agent_learn_node_url', $url );
}

/**
 * Feedback-Kanal B (Tobias 2026-09-03): leitet einen Verbesserungsvorschlag des Hosts AM SYSTEM
 * (Regeln/Ablauf) an den dedizierten Relay-Endpoint /v1/feedback weiter. Fire-and-forget: ein
 * Fehler darf den Chatzug nie blockieren. Read-only Richtung — der Host kann hier NICHTS am
 * Master-Prompt aendern, nur einen Vorschlag mit Kontext abgeben (Tobias prueft und entscheidet).
 *
 * Aufruf mit Default-kind 'prompt_rule' nur, wenn das Modell in diesem Zug facts.system_feedback
 * gesetzt hat — NIEMALS fuer Webinar-Inhalt. Fuer den Host-Knopf "das war nicht gut" wird kind 'ux'
 * gesetzt (eine markierte Antwort ist ein UX-Signal, kein Regel-Vorschlag).
 *
 * @param string $suggestion Der Vorschlag in den Worten des Hosts.
 * @param string $context    Kurzer Kontext (Rolle, Sprache, ggf. Session) fuer die Pruefung.
 * @param string $kind       optional: 'prompt_rule' (Default, System-/Regel-Feedback des Modells),
 *                           'ux' (ein Host markiert eine Agent-Antwort als nicht gut — NICHT
 *                           prompt_rule, sonst landete eine normale Chat-Antwort als
 *                           Regel-Vorschlag in der Learn-Pipeline, Prüfer-Fund 2026-10-03),
 *                           'copy' | 'technical' | 'other'. Der Relay-Store kennt diese Arten.
 * @return void
 */
function wi_agent_feedback_send( $suggestion, $context = '', $kind = 'prompt_rule' ) {
	$suggestion = trim( (string) $suggestion );
	if ( '' === $suggestion || mb_strlen( $suggestion ) < 3 ) {
		return;
	}
	if ( ! function_exists( 'wi_ai_node_relay_base_url' ) ) {
		return;
	}
	$base = rtrim( (string) wi_ai_node_relay_base_url(), '/' );
	if ( '' === $base || false === strpos( $base, '://' ) ) {
		return;
	}
	$url = $base . '/v1/feedback';
	// Auth-Basis zuerst, Token additiv darueber (F4-Nachkontrolle, 2026-09-12): der Aufruf
	// startete ohne wi_node_json_headers() und ging ohne jeden Auth-Header raus, sobald kein
	// Token da war. Und ohne Site-Bindung weist der Relay den gueltigen Token als blind
	// request mit site_mismatch ab.
	$headers = function_exists( 'wi_node_json_headers' ) ? wi_node_json_headers() : array( 'Content-Type' => 'application/json' );
	if ( function_exists( 'wi_ai_relay_auth_headers' ) ) {
		$headers = array_merge( $headers, wi_ai_relay_auth_headers() );
	}
	$payload = array(
		'kind'       => $kind,
		'message'    => mb_substr( $suggestion, 0, 4000 ),
		'context'    => mb_substr( $context, 0, 2000 ),
		'language'   => function_exists( 'wi_agent_chat_language' ) ? wi_agent_chat_language() : '',
		'session_id' => function_exists( 'wi_agent_learn_session_id' ) ? wi_agent_learn_session_id() : '',
		'site_url'   => untrailingslashit( (string) home_url() ),
	);
	$feedback_site_key = function_exists( 'wi_node_get_site_key' ) ? (string) wi_node_get_site_key() : '';
	if ( '' !== $feedback_site_key ) {
		$payload['site_key'] = $feedback_site_key;
		$payload['quota_key'] = function_exists( 'wi_prompter_session_key' ) ? wi_prompter_session_key() : '';
	}
	// Fire-and-forget mit kurzem Timeout: blockiert nie den Chatzug, schlaegt er fehl, ist nur
	// dieser eine Vorschlag verloren — kein Fehler fuer den Gastgeber.
	wp_remote_post(
		$url,
		array(
			'timeout' => 3,
			'blocking' => false,
			'headers' => $headers,
			'body'    => wp_json_encode( $payload ),
		)
	);
}

/**
 * Persist consent for the current user.
 *
 * @param bool $accept Accept flag.
 * @return bool
 */
function wi_agent_learn_consent_set( $accept ) {
	$uid = get_current_user_id();
	if ( $uid < 1 ) {
		return false;
	}
	$key = wi_agent_learn_consent_meta_key();
	if ( $accept ) {
		update_user_meta( $uid, $key, time() );
		wi_agent_consent_funnel_record_consent();
		return true;
	}
	delete_user_meta( $uid, $key );
	return true;
}

/**
 * Option key for the Agent consent funnel (#A1119 — how many distinct hosts open the Agent page
 * vs. how many of them ever accept the learning notice). Stored value is two plain counters plus
 * timestamps — never conversation content, never a lead/participant. That is why this may be
 * measured without the learn consent gate that protects prompt/plan text elsewhere in this file:
 * counting "did this host open the page" and "did this host ever consent" is not itself learning
 * content, it is anonymous-to-the-payload product usage telemetry local to this site's DB.
 *
 * @return string
 */
function wi_agent_consent_funnel_option_key() {
	return 'wi_agent_consent_funnel';
}

/**
 * Whether the Agent consent funnel counters are collected. Default on.
 *
 * @return bool
 */
function wi_agent_consent_funnel_enabled() {
	/**
	 * Filter whether the Agent consent-funnel counters (opened/consented hosts) are collected.
	 *
	 * @param bool $enabled Default true.
	 */
	return (bool) apply_filters( 'wi_agent_consent_funnel_enabled', true );
}

/** User meta key: marks a user already counted toward "opened the Agent page" (once, ever). */
function wi_agent_consent_funnel_opened_meta_key() {
	return 'wi_agent_page_opened_at';
}

/** User meta key: marks a user already counted toward "accepted the learning notice" (once, ever). */
function wi_agent_consent_funnel_consented_meta_key() {
	return 'wi_agent_consent_counted_at';
}

/**
 * Bump one funnel counter in the shared option. Internal helper only.
 *
 * @param string $counter_key 'opened_users' or 'consented_users'.
 * @return void
 */
function wi_agent_consent_funnel_bump( $counter_key ) {
	$option_key = wi_agent_consent_funnel_option_key();
	$data       = get_option( $option_key, array() );
	if ( ! is_array( $data ) ) {
		$data = array();
	}
	$data['opened_users']    = isset( $data['opened_users'] ) ? (int) $data['opened_users'] : 0;
	$data['consented_users'] = isset( $data['consented_users'] ) ? (int) $data['consented_users'] : 0;
	$data[ $counter_key ]    = $data[ $counter_key ] + 1;
	$now                     = time();
	$data['first_at']        = isset( $data['first_at'] ) && $data['first_at'] > 0 ? (int) $data['first_at'] : $now;
	$data['updated_at']      = $now;
	update_option( $option_key, $data, false );
}

/**
 * Record that the current user opened the Agent admin page — once per user, ever. Fail-safe by
 * contract (same pattern as wi_agent_turn_log_add()): any problem is swallowed so the page itself
 * must never break or slow down because of this counter.
 *
 * @return void
 */
function wi_agent_consent_funnel_record_open() {
	if ( ! wi_agent_consent_funnel_enabled() ) {
		return;
	}
	try {
		$uid = get_current_user_id();
		if ( $uid < 1 ) {
			return;
		}
		$meta_key = wi_agent_consent_funnel_opened_meta_key();
		if ( (int) get_user_meta( $uid, $meta_key, true ) > 0 ) {
			return; // Already counted — a returning host must never be counted twice.
		}
		update_user_meta( $uid, $meta_key, time() );
		wi_agent_consent_funnel_bump( 'opened_users' );

		// Backfill: a user who already accepted the learning notice before this counter existed
		// (or before this pageview) never re-ticks the checkbox, so wi_agent_consent_funnel_record_consent()
		// never runs for them — they would count as "opened" but never as "consented", dragging the
		// funnel percentage down even though they already agreed. Catch that here, at the exact
		// moment they show up in the opened-count, so opened_users and consented_users never drift
		// apart for pre-existing consenters. Someone who already carries the consented-meta is
		// skipped — no double counting.
		if ( wi_agent_learn_consent_given() ) {
			$consented_meta_key = wi_agent_consent_funnel_consented_meta_key();
			if ( (int) get_user_meta( $uid, $consented_meta_key, true ) < 1 ) {
				update_user_meta( $uid, $consented_meta_key, time() );
				wi_agent_consent_funnel_bump( 'consented_users' );
			}
		}
	} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
		// Counting must never surface.
	} catch ( Error $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
		// Counting must never surface.
	}
}

/**
 * Record that the current user accepted the learning notice — once per user, ever. A later
 * revocation (wi_agent_learn_consent_set( false )) does not decrement this: we measure "ever
 * consented", not the current toggle state. Fail-safe by contract, same pattern as above.
 *
 * @return void
 */
function wi_agent_consent_funnel_record_consent() {
	if ( ! wi_agent_consent_funnel_enabled() ) {
		return;
	}
	try {
		$uid = get_current_user_id();
		if ( $uid < 1 ) {
			return;
		}
		$meta_key = wi_agent_consent_funnel_consented_meta_key();
		if ( (int) get_user_meta( $uid, $meta_key, true ) > 0 ) {
			return; // Already counted — no double counting on repeated accepts.
		}
		update_user_meta( $uid, $meta_key, time() );
		wi_agent_consent_funnel_bump( 'consented_users' );
	} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
		// Counting must never surface.
	} catch ( Error $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
		// Counting must never surface.
	}
}

/**
 * Read the Agent consent funnel counters back (opened/consented distinct hosts + derived rate).
 * Pure counters, never conversation content — see wi_agent_consent_funnel_option_key() docblock
 * for why this does not require the learn consent gate.
 *
 * @return array<string,int|float>
 */
function wi_agent_consent_funnel_stats() {
	$data = get_option( wi_agent_consent_funnel_option_key(), array() );
	if ( ! is_array( $data ) ) {
		$data = array();
	}
	$opened    = isset( $data['opened_users'] ) ? (int) $data['opened_users'] : 0;
	$consented = isset( $data['consented_users'] ) ? (int) $data['consented_users'] : 0;
	return array(
		'opened_users'    => $opened,
		'consented_users' => $consented,
		'first_at'        => isset( $data['first_at'] ) ? (int) $data['first_at'] : 0,
		'updated_at'      => isset( $data['updated_at'] ) ? (int) $data['updated_at'] : 0,
		'rate'            => $opened > 0 ? round( $consented / $opened, 4 ) : 0.0,
	);
}

/**
 * Side-by-side STT compare (Web Speech + Whisper on one mic stream) breaks Web Speech in Chrome/Electron.
 *
 * @return bool
 */
function wi_agent_stt_compare_enabled() {
	return (bool) apply_filters( 'wi_agent_stt_compare_enabled', false );
}

/**
 * WP_Error when consent is missing (Agent is free WI AI; consent required) (#A1205).
 *
 * @return true|WP_Error
 */
function wi_agent_require_learn_consent() {
	// P9 (Tobias 2026-08-29): SPERRT NICHTS MEHR — weder hier noch im MCP-Adapter.
	//
	// Hier stand ein 403 mit dem Satz "Please accept the learning notice once to use
	// the FREE WebinarIgnition AI Agent". Zwei Dinge waren daran falsch:
	//   1. Es sperrte den Assistenten hinter einem Häkchen, obwohl er im eigenen
	//      wp-admin des Gastgebers läuft und sein Lernen keine Teilnehmerdaten
	//      anfasst (Datenschutz-Wächter unverändert in wi-agent-privacy-gate.php).
	//   2. "free" ist die falsche Beschriftung. Es ist der SELBSTLERNENDE
	//      WebinarIgnition-Assistent — das ist die Eigenschaft, um die es geht.
	//
	// Die Funktion bleibt bestehen, damit kein Aufrufer bricht. Ob mitgelernt wird,
	// entscheidet der eine Schalter (wi_agent_learn_enabled()); ob der Assistent
	// LÄUFT, entscheidet er nicht mehr.
	return true;
}

/**
 * Der Hinweistext, der an die Stelle der Sperre tritt (P9).
 *
 * Ein Satz, keine Einverständniserklärung. Er sagt, was passiert und wo der
 * Schalter sitzt — und er nennt das Ding beim Namen, unter dem es verkauft wird.
 * Nie „free": das beschreibt den Preis, nicht die Eigenschaft.
 *
 * @return string
 */
function wi_agent_learn_notice_text() {
	return _x(
		'This is the self-improving WebinarIgnition assistant: it learns from how builds go here so your next webinar is written better than your last. Never participant data — only how the writing itself performed. You can switch the learning off in the assistant settings at any time.',
		'admin_marketing',
		'webinar-ignition'
	);
}

/**
 * AR: shorten to a BYTE budget without ever splitting a character.
 *
 * Every cut on host text used to be a plain substr(). When the cut position fell inside a multibyte
 * character — ä/ö/ü/ß, a dash, an emoji — the result was no longer valid UTF-8, and the damage only
 * showed up one step later: any consumer with a /u pattern returns NULL on malformed input, so the
 * field was quietly replaced by nothing. That is how the longest answer of a real conversation
 * (14:20:26Z, duration 17s, the turn where the host asked for her finished text) reached the learn
 * store without its summary while all seven neighbouring turns kept theirs.
 *
 * mb_strcut is used on purpose instead of mb_substr: it counts BYTES, so every existing size
 * guarantee — payload limits, column widths, the 200/300/500/2000/8000 callers below — stays exactly
 * as it was. Only the corruption goes away. The fallback drops at most three bytes and never leaves
 * a partial sequence behind, for the rare host without mbstring.
 *
 * @param string $text    Text to shorten.
 * @param int    $max_len Max bytes (0 or less = no limit).
 * @return string Valid UTF-8, at most $max_len bytes.
 */
function wi_agent_safe_cut( $text, $max_len ) {
	$text = (string) $text;
	if ( $max_len <= 0 || strlen( $text ) <= $max_len ) {
		return $text;
	}
	if ( function_exists( 'mb_strcut' ) ) {
		return mb_strcut( $text, 0, $max_len, 'UTF-8' );
	}
	$text = substr( $text, 0, $max_len );
	while ( '' !== $text && ! preg_match( '//u', $text ) ) {
		$text = substr( $text, 0, -1 );
	}
	return $text;
}

/**
 * Remove contact data only (email, phone). Keeps full prompt text for plan training.
 *
 * @param string $text Raw intent or plan text.
 * @param int    $max_len Max chars (0 = no limit).
 * @param bool   $keep_line_breaks Keep newlines instead of flattening everything to one line.
 *                                 Off by default, because a chat summary reads better as one
 *                                 line. On for the debug.log excerpt, which is a stack trace.
 * @return string
 */
function wi_agent_learn_scrub_contact_data( $text, $max_len = 8000, $keep_line_breaks = false ) {
	$text = wp_strip_all_tags( (string) $text );
	$text = preg_replace( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $text );

	// #0z9: hosts paste credentials into the chat ("hier ist der token: eyJhbGciOi..."). Until now
	// only e-mail and phone were masked, so a live 100ms auth token was kept in the rolling log AND
	// sent to the learn store. Runs BEFORE the URL/date lift below on purpose: a JWT is a run of
	// dot-separated chunks, so the host-name branch would "protect" pieces of it and restore them
	// verbatim — and a token inside a link has to go the same way as one in plain text.
	$text = preg_replace( '/\beyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}/', '[token]', $text );
	$text = preg_replace( '/\b(?:sk|pk|rk)[-_][A-Za-z0-9_-]{16,}|\bghp_[A-Za-z0-9]{20,}|\bAIza[A-Za-z0-9_-]{20,}|\bxox[baprs]-[A-Za-z0-9-]{10,}/', '[token]', $text );
	$text = preg_replace(
		'/\b(token|api[-_ ]?key|access[-_ ]?key|secret|passwor[dt]|bearer)\b(\s*[:=]\s*|\s+)["\']?[A-Za-z0-9_\-.]{16,}["\']?/i',
		'$1 [token]',
		$text
	);

	// #0j4: the phone pattern below matches "a digit, seven of [0-9 ().-], a digit" — which is also
	// the shape of a staging host name (wordpress-1301098-5039235...) and of every date the host
	// says (07-29-2026, 11.08.2026). Both were being stamped out as [phone], and those two are
	// exactly what the learn store exists to check: did the agent understand the DATE, did it hand
	// out the right LINK. So: lift URLs and dates out first, mask, put them back. Order matters —
	// a merely stricter phone pattern cannot work, an eight-digit date beats any length rule.
	// The email line stays in front on purpose: an address inside a link is still an address.
	$wi_protected = array();
	$text         = preg_replace_callback(
		// Three shapes are lifted out: a full link, a date, and a bare host name without scheme
		// (hosts paste those constantly — "wordpress-1301098-5039235.cloudwaysapps.com/…" is the
		// exact case that got destroyed). The bare-host branch needs a real letters-only ending, so
		// prices ("1.997,00") and plain numbers ("Kampagne 229") are not caught by it.
		//
		// #A1409: #0j4 above set out to protect dates and shipped with two of them still unprotected,
		// because its date branch only knows the separators - . / — measured on staging, not assumed:
		// campaign 126 is really called "AI Smoke Live 202606261632" and reaches both the rolling log
		// and the learn store as "AI Smoke Live [phone]", and "Webinar 2026 08 15" becomes
		// "Webinar [phone]". A space is the one separator hosts type most. So two more branches, both
		// range-checked (month 1-12, day 1-31, hour 0-23, minute 0-59) rather than length-based, which
		// is what keeps a real phone number out of them: "030 12345678" and "+49 171 2345678" cannot
		// satisfy them and stay masked. Ordered BEFORE the loose separator-date branch so the compact
		// timestamp wins as a whole instead of being half-eaten.
		'#https?://\S+'
		. '|\b(?:19|20)\d{2}(?:0[1-9]|1[0-2])(?:0[1-9]|[12]\d|3[01])(?:[01]\d|2[0-3])[0-5]\d\b'
		. '|\b(?:19|20)\d{2}\s(?:0?[1-9]|1[0-2])\s(?:0?[1-9]|[12]\d|3[01])\b'
		. '|\b(?:0?[1-9]|[12]\d|3[01])\s(?:0?[1-9]|1[0-2])\s(?:19|20)\d{2}\b'
		. '|\b\d{1,4}[-./]\d{1,2}[-./]\d{2,4}\b'
		. '|\b[a-z0-9][a-z0-9-]*(?:\.[a-z0-9-]+)*\.[a-z]{2,24}\b(?:/\S*)?#i',
		function ( $m ) use ( &$wi_protected ) {
			$wi_protected[] = $m[0];
			return "\x00S" . ( count( $wi_protected ) - 1 ) . "\x00";
		},
		$text
	);

	// #E-009 (2026-07-29, measured): before the phone rule, because the phone shape swallows both of
	// these and mislabels them. A card number came out as "[phone]" and an IBAN as "DE[phone]" —
	// masked by accident, named wrong, and the country code leaked. An ID/passport number was not
	// touched at all. Verified with a Luhn / mod-97 check so a date or an order number is never
	// stamped out as a card. The gate in inc/wi-agent-privacy-gate.php asks the host BEFORE anything
	// is sent; this is the second line, for every other path into the learn store.
	if ( function_exists( 'wi_agent_privacy_luhn_ok' ) && function_exists( 'wi_agent_privacy_find_iban' ) ) {
		$text = preg_replace_callback(
			'/\b(?:\d[ -]?){12,18}\d\b/',
			function ( $m ) {
				$digits = preg_replace( '/\D/', '', $m[0] );
				return wi_agent_privacy_luhn_ok( $digits ) ? '[card]' : $m[0];
			},
			$text
		);
		$text = preg_replace_callback(
			'/\b[A-Z]{2}\d{2}(?:[ ]?[A-Z0-9]{2,4}){2,10}/i',
			function ( $m ) {
				$hit = wi_agent_privacy_find_iban( $m[0] );
				return ( null === $hit ) ? $m[0] : '[iban]' . substr( $m[0], strlen( $hit['raw'] ) );
			},
			$text
		);
		$text = preg_replace( '/\b((?:ausweis|personalausweis|ausweisnummer|passnummer|passport|reisepass|steuer-?id|steuernummer|sozialversicherung|social security|ssn|national insurance|id[-\s]?number))\b([^\p{L}\d]{0,12})[A-Z0-9][A-Z0-9\s-]{5,}/iu', '$1$2[id]', $text );
	}

	$text = preg_replace( '/\+?\d[\d\s().-]{7,}\d/', '[phone]', $text );

	foreach ( $wi_protected as $wi_i => $wi_original ) {
		$text = str_replace( "\x00S" . $wi_i . "\x00", $wi_original, $text );
	}

	// Every rule above ran over the WHOLE text in one pass, so a pattern that reaches across a line
	// break ("passwort:" at the end of one line, the value at the start of the next) was caught
	// exactly as before. Only this last, cosmetic step differs — which is why the switch sits here
	// and not in a second, line-by-line scrubber: that would be the regression.
	if ( $keep_line_breaks ) {
		$text = preg_replace( '/[^\S\n]+/', ' ', $text );          // Runs of spaces/tabs, newlines untouched.
		$text = preg_replace( '/[^\S\n]*\n[^\S\n]*/', "\n", $text ); // No trailing/leading blanks per line.
		$text = trim( preg_replace( '/\n{3,}/', "\n\n", $text ) );   // At most one blank line in a row.
	} else {
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
	}
	$text = wi_agent_safe_cut( $text, $max_len );
	return $text;
}

/**
 * Strip contact data from short telemetry summaries (#A1205 / 3C).
 *
 * @param string $text Raw intent or summary.
 * @return string
 */
function wi_agent_learn_redact_text( $text ) {
	return wi_agent_learn_scrub_contact_data( $text, 500 );
}

/**
 * Sanitize plan steps for Node learn (tools + descriptions; no contact data in strings).
 *
 * @param mixed $steps Plan steps from preview_plan.
 * @return array<int,array<string,mixed>>
 */
function wi_agent_learn_sanitize_plan_steps( $steps ) {
	if ( ! is_array( $steps ) ) {
		return array();
	}
	$out = array();
	foreach ( array_slice( $steps, 0, 40 ) as $step ) {
		if ( ! is_array( $step ) ) {
			continue;
		}
		$row = array();
		if ( ! empty( $step['tool'] ) ) {
			$row['tool'] = sanitize_key( (string) $step['tool'] );
		}
		if ( ! empty( $step['description'] ) ) {
			$row['description'] = wi_agent_learn_scrub_contact_data( (string) $step['description'], 2000 );
		}
		if ( ! empty( $step['args'] ) && is_array( $step['args'] ) ) {
			$row['arg_keys'] = array_values( array_map( 'sanitize_key', array_keys( $step['args'] ) ) );
		}
		if ( ! empty( $row ) ) {
			$out[] = $row;
		}
	}
	return $out;
}

/**
 * Facts allowed into an error report (E-003, Tobias 2026-07-29): "the facts, so we know
 * where things stood" — deliberately a NARROWER positive list than the full chat facts
 * allowlist (wi_agent_chat_facts_allowlist()). Free-text fields that could carry a name
 * (speaker, guest, notes, key_points) are left out on purpose; only structural webinar
 * metadata that describes the campaign, never a person, is kept.
 *
 * LERNBUCH-ZIEL (Tobias 2026-07-30, choice A): `goal` and `participant_goal` are in, even
 * though both are free-typed. They are short sentences a host writes about their own
 * WEBINAR ("20 new signups", "finally being visible at work") — not contact data, and no
 * more name-bearing than `topic` or `audience`, which have always been in this list and
 * run through the same scrubber. Reason they had to join: since #A1377 the goal steers all
 * four AI writing steps, so without them here every future question of the form "did the
 * agent really record the goal?" can only be answered with a guess. That happened on
 * 30.07.: the panel showed goal, participant_goal and background, the learn book showed
 * topic/audience/language, and it looked like "claimed but not done" when it was only this
 * list. Measuring beats guessing — the scrubber below still removes e-mail, phone, card,
 * IBAN and ID numbers from them, exactly as it does for topic and audience.
 *
 * LERNBUCH-OEFFENTLICH-PRIVAT (Tobias 2026-07-31): `reference_url` is in now. Tobias' own
 * test for this list: is it already public? A host's website is always online already, so
 * losing it here just because a chat mentioned it lost the one detail that made an error
 * report usable ("if the website is missing, it's over"). `speaker`/`guest` stay out on
 * purpose — unlike a website, either could name someone other than the host (a co-presenter,
 * a client) and that is exactly the line this list exists to hold.
 *
 * `testimonials` joins for the same reason as `reference_url`, same day: every quote in it
 * was read off a page that is already public (see wi_agent_chat_sanitize_testimonials() —
 * a quote without its exact source url is dropped before it ever reaches facts at all), so
 * it passes Tobias' own test above. It is JSON-encoded like any non-scalar fact and then run
 * through the same scrubber as everything else in this list.
 *
 * @return string[]
 */
function wi_agent_error_report_facts_keys() {
	// Phase 1 (2026-08-31): die Liste kommt aus wi_agent_fact_registry() (inc/wi-agent-facts.php)
	// — nur die Facts mit 'error' => true duerfen in einen Fehlerbericht (positive Liste gewinnt).
	return wi_agent_error_fact_names();
}

/**
 * Build the "right-hand panel" snapshot for an error report — same facts allowlist
 * pattern as the rest of this file (positive list wins), so a future field added to the
 * chat facts never reaches an error report by accident.
 *
 * @param array<string,mixed> $facts Current chat facts (before or after the failed turn).
 * @return array<string,string|int>
 */
function wi_agent_error_report_facts_snapshot( $facts ) {
	$out = array();
	if ( ! is_array( $facts ) ) {
		return $out;
	}
	foreach ( wi_agent_error_report_facts_keys() as $key ) {
		if ( ! isset( $facts[ $key ] ) || '' === $facts[ $key ] ) {
			continue;
		}
		$val = $facts[ $key ];
		if ( 'existing_webinar_id' === $key ) {
			$out[ $key ] = max( 0, (int) $val );
			continue;
		}
		$val = is_scalar( $val ) ? (string) $val : wp_json_encode( $val );
		$out[ $key ] = wi_agent_learn_scrub_contact_data( $val, 200 );
	}
	return $out;
}

/**
 * Current Freemius license plan slug/title for the acting site — product tier only,
 * never an account holder's name or e-mail. Reuses the same license-level lookup the
 * 100ms gate already trusts (inc/wi-100ms-license-gate.php); falls back to the raw
 * WebinarignitionLicense level when that helper is not loaded.
 *
 * @return string Sanitized plan key, e.g. 'free', 'ultimate_powerup_tier3a'. Empty if unknown.
 */
function wi_agent_error_report_license_plan() {
	if ( function_exists( 'wi_100ms_freemius_plan_slug' ) ) {
		$slug = (string) wi_100ms_freemius_plan_slug();
		if ( '' !== $slug ) {
			return sanitize_key( $slug );
		}
	}
	if ( class_exists( 'WebinarignitionLicense' ) ) {
		$level = WebinarignitionLicense::webinarignition_get_license_level();
		if ( is_object( $level ) && ! empty( $level->slug ) ) {
			return sanitize_key( (string) $level->slug );
		}
	}
	return 'free';
}

/**
 * Tail of the site's PHP debug.log, filtered to lines that mention this plugin, scrubbed
 * the same way chat text is (contact data out), and capped. Empty when WP_DEBUG_LOG is
 * off, the file is missing, or nothing plugin-related was logged recently — a report is
 * never blocked or slowed waiting on this being unavailable.
 *
 * @param int $window_seconds Only lines timestamped within this window are kept. Default 10 min.
 * @param int $max_chars      Hard cap on the returned excerpt.
 * @return string
 */
function wi_agent_error_report_php_log_excerpt( $window_seconds = 600, $max_chars = 2000 ) {
	// One failed build can emit two learn events (agent_invoke plus the apply funnel), and the
	// /agent/invoke route emits three. Reading and filtering the tail of debug.log once per emitter
	// would multiply the same disk work for byte-identical output, so the result is remembered for
	// the rest of the request, keyed on the arguments.
	static $wi_log_cache = array();
	$wi_cache_key        = (int) $window_seconds . ':' . (int) $max_chars;
	if ( array_key_exists( $wi_cache_key, $wi_log_cache ) ) {
		return $wi_log_cache[ $wi_cache_key ];
	}
	$wi_log_cache[ $wi_cache_key ] = '';
	if ( ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) {
		return '';
	}
	$path = defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR . '/debug.log' : '';
	if ( '' === $path || ! is_readable( $path ) ) {
		return '';
	}
	try {
		$size = filesize( $path );
		if ( false === $size || $size < 1 ) {
			return '';
		}
		// Only the last ~64 KB is ever read — this is a live-tail excerpt for one error, not a
		// log export. A huge debug.log costs one bounded seek + read, never a full parse.
		$chunk_size = min( $size, 65536 );
		$fh         = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			return '';
		}
		fseek( $fh, -1 * $chunk_size, SEEK_END );
		$chunk = fread( $fh, $chunk_size ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		if ( ! is_string( $chunk ) || '' === $chunk ) {
			return '';
		}
		$lines   = preg_split( '/\r\n|\r|\n/', $chunk );
		$cutoff  = time() - max( 0, (int) $window_seconds );
		$kept    = array();
		// Whether the entry currently being read is one of ours. A stack-trace line belongs to the
		// entry that opened above it, so this has to follow the LAST timestamped line, not "did we
		// keep anything at all so far": with the latter, one kept WI line adopted every foreign
		// trace that came after it in the file — measured on staging, an unrelated plugin's fatal
		// handed us its customer path, and the trace then read as if it belonged to the WI warning.
		$in_wi_entry = false;
		foreach ( $lines as $line ) {
			if ( '' === trim( (string) $line ) ) {
				continue;
			}
			// A new debug.log line starts with "[29-Jul-2026 12:34:56 UTC] ..."; a stack-trace
			// continuation line has no bracketed date and is kept only if its own entry was kept.
			if ( preg_match( '/^\[(\d{1,2}-[A-Za-z]{3}-\d{4} \d{2}:\d{2}:\d{2}) UTC\]/', $line, $m ) ) {
				$ts = strtotime( str_replace( '-', ' ', $m[1] ) . ' UTC' );
				if ( false === $ts || $ts < $cutoff ) {
					$in_wi_entry = false;
					continue;
				}
				if ( false === stripos( $line, 'webinarignition' ) && false === stripos( $line, 'wi-agent' ) && false === stripos( $line, 'wi_' ) ) {
					$in_wi_entry = false;
					continue;
				}
				$in_wi_entry = true;
			} elseif ( ! $in_wi_entry ) {
					continue; // Continuation line of an entry that is not ours — never adopt it.
			}
			$kept[] = $line;
		}
		if ( empty( $kept ) ) {
			return '';
		}
		// Keep the line breaks here: this excerpt exists so a human can read a stack trace, and a
		// trace pressed into one paragraph is the most tedious thing to hand someone. Measured
		// before the switch existed: 7 lines in, 1 line out. The scrubbing itself is unchanged.
		$text                          = wi_agent_learn_scrub_contact_data( implode( "\n", array_slice( $kept, -20 ) ), $max_chars, true );
		$wi_log_cache[ $wi_cache_key ] = $text;
		return $text;
	} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
		return '';
	} catch ( Error $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
		return '';
	}
}

/**
 * Recover the "right-hand panel" facts from a plan blob, for the build paths.
 *
 * E-003 continuation: the chat turn logger has the panel facts in hand and hands them over on an
 * error. The BUILD routes (/agent/apply, /agent/invoke, MCP) never receive those facts — the browser
 * posts a plan, not the panel — so a failed build recorded no context at all. Measured on the learn
 * store 2026-07-30: 9 real failures (5 apply_error, 4 invoke_error), none of them carrying
 * facts_snapshot, license_plan or php_log_excerpt. The plan's own step arguments use exactly the
 * key names of wi_agent_error_report_facts_keys(), so the same positive list and the same scrubber
 * apply — no new field kind travels because of this.
 *
 * First non-empty value wins: a plan that creates and then improves states its subject once.
 *
 * @param array<string,mixed> $plan Plan blob as posted to apply/invoke.
 * @return array<string,mixed> Raw facts, still to be passed through wi_agent_error_report_facts_snapshot().
 */
function wi_agent_error_report_facts_from_plan( $plan ) {
	$facts = array();
	if ( ! is_array( $plan ) || empty( $plan['steps'] ) || ! is_array( $plan['steps'] ) ) {
		return $facts;
	}
	$keys = wi_agent_error_report_facts_keys();
	// The panel and the tools do not spell every field the same way: the chat facts (and therefore
	// the error-report vocabulary) say 'audience'/'goal'/'offer', while wi_create_webinar's arguments
	// are 'target_audience'/'primary_goal'/'offer_description'. Measured on staging while proving this
	// change — without the alias the audience silently went missing from every real plan, which is
	// exactly the "who was this for" answer the report exists to give. Alias first, own name wins when
	// both are present. Phase 1 (2026-08-31): die Aliase kommen aus wi_agent_fact_arg_map() statt
	// einer handgepflegten Kopie, damit goal/offer nicht dieselbe Luecke wie audience bekommen.
	$aliases = array();
	if ( function_exists( 'wi_agent_fact_arg_map' ) ) {
		foreach ( wi_agent_fact_arg_map() as $fact => $arg ) {
			if ( in_array( $fact, $keys, true ) ) {
				$aliases[ $fact ] = array( $arg );
			}
		}
	}
	foreach ( $plan['steps'] as $step ) {
		if ( ! is_array( $step ) || empty( $step['args'] ) || ! is_array( $step['args'] ) ) {
			continue;
		}
		foreach ( $keys as $key ) {
			if ( isset( $facts[ $key ] ) && '' !== $facts[ $key ] ) {
				continue;
			}
			$candidates = array_merge( array( $key ), isset( $aliases[ $key ] ) ? $aliases[ $key ] : array() );
			foreach ( $candidates as $arg_key ) {
				if ( isset( $step['args'][ $arg_key ] ) && is_scalar( $step['args'][ $arg_key ] ) && '' !== $step['args'][ $arg_key ] ) {
					$facts[ $key ] = $step['args'][ $arg_key ];
					break;
				}
			}
		}
		if ( empty( $facts['existing_webinar_id'] ) ) {
			foreach ( array( 'id', 'webinar_id' ) as $id_key ) {
				// A step can carry the placeholder '$created' here, which apply_plan replaces with
				// the real id once the create step ran. Only a real number is a fact.
				if ( ! empty( $step['args'][ $id_key ] ) && is_numeric( $step['args'][ $id_key ] ) ) {
					$facts['existing_webinar_id'] = (int) $step['args'][ $id_key ];
					break;
				}
			}
		}
	}
	return $facts;
}

/**
 * Add the E-003 error context (panel facts, licence tier, debug.log excerpt) to a learn payload.
 *
 * Call only on the failure path: a healthy build must not pay for a debug.log read. Every value
 * still passes the same allow-list and scrubbing in wi_agent_learn_emit(); this only decides that
 * they are gathered at all.
 *
 * @param array<string,mixed> $extra Learn payload being built.
 * @param array<string,mixed> $facts Raw facts (panel facts, or wi_agent_error_report_facts_from_plan()).
 * @return array<string,mixed>
 */
function wi_agent_learn_attach_error_context( $extra, $facts = array() ) {
	if ( ! is_array( $extra ) ) {
		return array();
	}
	$snapshot = wi_agent_error_report_facts_snapshot( $facts );
	if ( ! empty( $snapshot ) ) {
		$extra['facts_snapshot'] = $snapshot;
	}
	$plan_slug = wi_agent_error_report_license_plan();
	if ( '' !== $plan_slug ) {
		$extra['license_plan'] = $plan_slug;
	}
	$log = wi_agent_error_report_php_log_excerpt();
	if ( '' !== $log ) {
		$extra['php_log_excerpt'] = $log;
	}
	return $extra;
}

/**
 * Fire-and-forget anonymized Agent learn event to Node (hybrid 2C: WP runs AI, Node stores learn) (#A1205).
 *
 * @param string               $event   Event name.
 * @param array<string,mixed>  $extra   Extra fields (tools, intent, etc.).
 */
/**
 * Entry-variant assignment for A/B testing the agent onboarding (#A1267).
 *
 * Several entry variants can run side by side; the winner is the one that most often
 * ends in a PUBLISHED webinar — not the one that feels nicest. Assignment is sticky per
 * user (stored in user meta) so the experience never changes under someone mid-build,
 * and every learn event carries the variant so the funnel can be compared later.
 *
 * Override for a single host while testing: ?wi_agent_variant=b
 *
 * @return string Variant key, e.g. 'a'.
 */
function wi_agent_entry_variant() {
	$variants = (array) apply_filters( 'wi_agent_entry_variants', array( 'a' ) );
	$variants = array_values( array_filter( array_map( 'sanitize_key', $variants ) ) );
	if ( empty( $variants ) ) {
		$variants = array( 'a' );
	}

	// Explicit override wins, for side-by-side testing by one person.
	$forced = isset( $_GET['wi_agent_variant'] ) ? sanitize_key( wp_unslash( $_GET['wi_agent_variant'] ) ) : '';
	if ( '' !== $forced && in_array( $forced, $variants, true ) ) {
		return $forced;
	}

	$uid = get_current_user_id();
	if ( $uid > 0 ) {
		$stored = (string) get_user_meta( $uid, 'wi_agent_entry_variant', true );
		if ( '' !== $stored && in_array( $stored, $variants, true ) ) {
			return $stored;
		}
	}

	// Deterministic pick so the same host keeps the same entry across devices.
	$seed  = (string) $uid . '|' . ( function_exists( 'wi_node_get_site_key' ) ? (string) wi_node_get_site_key() : home_url() );
	$idx   = hexdec( substr( hash( 'sha256', $seed ), 0, 8 ) ) % count( $variants );
	$pick  = $variants[ $idx ];
	if ( $uid > 0 ) {
		update_user_meta( $uid, 'wi_agent_entry_variant', $pick );
	}
	return $pick;
}

function wi_agent_learn_emit( $event, $extra = array() ) {
	// P9: der eine Schalter. Aus heisst aus — auch ueber MCP, weil beide Wege
	// dieselbe Funktion fragen.
	if ( ! wi_agent_learn_enabled() ) {
		return;
	}
	if ( function_exists( 'wi_tracking_skip_agent_learn' ) && wi_tracking_skip_agent_learn() ) {
		return;
	}
	if ( ! function_exists( 'wi_node_json_headers' ) ) {
		return;
	}
	/**
	 * Disable Node Agent-learn posts (local testing).
	 *
	 * @param bool $enabled Default true.
	 */
	if ( ! (bool) apply_filters( 'wi_agent_learn_node_enabled', true ) ) {
		return;
	}
	$url = wi_agent_learn_node_ingest_url();
	if ( '' === $url ) {
		return;
	}
	$site_key = function_exists( 'wi_node_get_site_key' ) ? (string) wi_node_get_site_key() : '';
	$payload  = array(
		'event'          => sanitize_key( (string) $event ),
		'site_hash'      => $site_key ? substr( hash( 'sha256', $site_key ), 0, 16 ) : '',
		'kernel_version' => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '',
		'ts'             => time(),
		'session_id'     => wi_agent_learn_session_id(),
		'entry_variant'  => wi_agent_entry_variant(),
		'actor'          => function_exists( 'wi_tracking_agent_learn_actor' ) ? wi_tracking_agent_learn_actor() : 'customer',
	);
	// Site-Bindung fuer den Token-Pfad (F4-Nachkontrolle, 2026-09-12): der Relay prueft
	// claims.skey gegen body.site_key und weist einen blind request sonst mit site_mismatch
	// ab. Fuer den Lernspeicher sind beide Felder neutral (er kennt nur seine Positivliste).
	if ( '' !== $site_key ) {
		$payload['site_key'] = $site_key;
		$payload['quota_key'] = function_exists( 'wi_prompter_session_key' ) ? wi_prompter_session_key() : '';
	}
	$payload['site_url'] = untrailingslashit( (string) home_url() );
	if ( isset( $extra['intent'] ) ) {
		$payload['prompt']          = wi_agent_learn_scrub_contact_data( $extra['intent'], 8000 );
		$payload['intent_redacted'] = wi_agent_learn_scrub_contact_data( $extra['intent'], 500 );
	}
	if ( isset( $extra['summary'] ) ) {
		// Z (Tobias 2026-07-30): the host's question travelled at 8000/2000 while the assistant's
		// ANSWER was capped here at 500 by wi_agent_learn_redact_text() and then cut to 200 by the
		// store — measured on the learn store: 13 of 17 real chat turns end at exactly 200
		// characters, mid-word, while prompts of 271 characters arrived whole. The four faults worth
		// finding (invented prices and addresses, "I have entered it" when nothing happened,
		// canned answers, promising features the licence lacks) all live in the ANSWER, which is
		// where the recording stopped. Scrubbed at 2000 now, the same as the question, so the two
		// halves of one turn are kept to the same length. The scrubber runs unchanged in FRONT of
		// this: e-mail addresses, phone numbers and credentials are still replaced. Not the shared
		// 500 helper — its other caller (inc/wi-agent-structures.php) stays as it was.
		$payload['summary'] = wi_agent_learn_scrub_contact_data( $extra['summary'], 2000 );
	}
	if ( isset( $extra['plan_steps'] ) ) {
		$payload['plan_steps'] = wi_agent_learn_sanitize_plan_steps( $extra['plan_steps'] );
	}
	if ( array_key_exists( 'plan_ok', $extra ) ) {
		$payload['plan_ok'] = (bool) $extra['plan_ok'];
	}
	if ( isset( $extra['tools'] ) && is_array( $extra['tools'] ) ) {
		$payload['tools'] = array_values( array_map( 'sanitize_key', $extra['tools'] ) );
	}
	// AE (Tobias 2026-07-30): chars_sent / units_estimate / units_charged join the same positive
	// list as counts, never text — how long the prompt was, what the step was expected to cost and
	// what the relay actually charged for it (inc/wi-ai-genrator/wi-ai-generator.php,
	// report_text_step()). Both learn stores had to learn them in the same change, because this
	// list is only the first of three gates and the last one is the one that writes.
	// E-172 (2026-08-13): quality_stage and protected_drop join the same positive list — the barometer
	// step (one of four fixed words) and the NAME of a hand-set field a model change was dropped for,
	// never its value. Measured before adding them: the relay store's sanitizeEvent() dropped both, so
	// filling them in wi-agent-chat.php alone would have written nothing and read as "the build failed".
	// Both gates and the relay had to learn them in the same change, for the reason named above this
	// line — this list is only the first of three, and the last one is the one that writes.
	foreach ( array( 'provider', 'outcome', 'duration_ms', 'load_ms', 'locale', 'error_code', 'funnel_stage', 'chars_returned', 'chars_sent', 'units_estimate', 'units_charged', 'quality_stage', 'protected_drop', 'browser', 'context', 'ability', 'method' ) as $stt_key ) {
		if ( ! isset( $extra[ $stt_key ] ) ) {
			continue;
		}
		if ( 'duration_ms' === $stt_key || 'load_ms' === $stt_key || 'chars_returned' === $stt_key || 'chars_sent' === $stt_key || 'units_estimate' === $stt_key || 'units_charged' === $stt_key ) {
			$payload[ $stt_key ] = max( 0, (int) $extra[ $stt_key ] );
		} elseif ( 'locale' === $stt_key ) {
			$payload['locale'] = sanitize_text_field( (string) $extra[ $stt_key ] );
		} elseif ( 'error_code' === $stt_key ) {
			// #A1342: a reason can arrive as a whole sentence ("A title is required to create a
			// webinar."). sanitize_key() strips the spaces and glues it into one unreadable word —
			// measured: "atitleisrequiredtocreateawebinar". sanitize_title() keeps the word
			// boundaries as dashes, which the store's allow-list ([a-z0-9_-]) also accepts, so the
			// reason stays legible. Machine codes such as create_failed pass through unchanged.
			// Capped at the 64 the store keeps, so what leaves here is exactly what can be read
			// back later — a longer value would be cut silently and the two would disagree.
			$payload['error_code'] = substr( sanitize_title( (string) $extra[ $stt_key ] ), 0, 64 );
			// E-003 continuation: 64 characters is enough to GROUP failures and not enough to read
			// one. Measured on the learn store 2026-07-30: the recorded
			// "no-capability-exists-yet-for-webinar_type-wi_create_webinar-only" is byte-for-byte the
			// first 64 of a 186-character slug, and the half that was cut is the half that says what
			// the tool does understand — the actionable part. So the sentence also travels once, in
			// its own field, as a sentence: same scrubber as every other free-text field, capped at
			// 500 (longest real reason measured is ~260). Only when there is more to read than the
			// slug already carries, so a machine code such as create_failed adds no second copy.
			$wi_raw_reason = trim( (string) $extra[ $stt_key ] );
			if ( '' !== $wi_raw_reason && ( strlen( $wi_raw_reason ) > 64 || false !== strpos( $wi_raw_reason, ' ' ) ) ) {
				$payload['error_detail'] = wi_agent_learn_scrub_contact_data( $wi_raw_reason, 500 );
			}
		} else {
			$payload[ $stt_key ] = sanitize_key( (string) $extra[ $stt_key ] );
		}
	}
	foreach ( array( 'campaign_id', 'created_id', 'clarifying_count' ) as $int_key ) {
		if ( ! isset( $extra[ $int_key ] ) ) {
			continue;
		}
		$payload[ $int_key ] = max( 0, (int) $extra[ $int_key ] );
	}
	// WI-INTERACTIVE (self-improvement loop): the host's rating of a generated output. `output_kind`
	// is an allow-listed tag; `quality_rating` is the 1-10 barometer clamped to an integer; the note is
	// free text but goes through the same contact-data scrubber as every other phrase and is capped at
	// 400 chars so the aggregated lessons stay short (the relay keeps only the most recent 12 per kind).
	if ( isset( $extra['quality_rating'] ) && is_numeric( $extra['quality_rating'] ) ) {
		$payload['quality_rating'] = max( 1, min( 10, (int) round( (float) $extra['quality_rating'] ) ) );
	}
	if ( isset( $extra['output_kind'] ) ) {
		$payload['output_kind'] = substr( preg_replace( '/[^a-z_\-]/i', '', (string) $extra['output_kind'] ), 0, 24 );
	}
	// P11: die Zahlen aus der Bau-Quittung reisen mit dem `webinar_built`-Ereignis.
	// Diese Funktion kopiert bewusst nur benannte Felder ins Paket (nichts rutscht
	// versehentlich durch), also muessen die neuen hier stehen. Nur Zahlen, nie Text.
	foreach ( array( 'seconds', 'degradings', 'truncated', 'texts_standard', 'texts_written' ) as $wi_num ) {
		if ( isset( $extra[ $wi_num ] ) && is_numeric( $extra[ $wi_num ] ) ) {
			$payload[ $wi_num ] = ( 'seconds' === $wi_num )
				? round( (float) $extra[ $wi_num ], 1 )
				: (int) $extra[ $wi_num ];
		}
	}
	if ( isset( $extra['quality_note'] ) && '' !== (string) $extra['quality_note'] ) {
		$payload['quality_note'] = mb_substr( wi_agent_learn_scrub_contact_data( (string) $extra['quality_note'], 500 ), 0, 400 );
	}
	// E-003 (Tobias 2026-07-29): on an error turn, hand over the right-hand-panel facts, the
	// license tier and a debug.log excerpt — same positive-list contract as every field above,
	// nothing here is ever the raw $extra value. wi_agent_error_report_facts_snapshot() already
	// restricts keys+scrubs values; license_plan is a product-tier slug; the log excerpt was
	// already scrubbed in wi_agent_error_report_php_log_excerpt().
	if ( isset( $extra['facts_snapshot'] ) && is_array( $extra['facts_snapshot'] ) && ! empty( $extra['facts_snapshot'] ) ) {
		$snapshot = array();
		foreach ( wi_agent_error_report_facts_keys() as $snap_key ) {
			if ( ! isset( $extra['facts_snapshot'][ $snap_key ] ) ) {
				continue;
			}
			$snap_val                = $extra['facts_snapshot'][ $snap_key ];
			$snapshot[ $snap_key ]    = is_int( $snap_val ) ? $snap_val : sanitize_text_field( (string) $snap_val );
		}
		if ( ! empty( $snapshot ) ) {
			$payload['facts_snapshot'] = $snapshot;
		}
	}
	if ( isset( $extra['license_plan'] ) && '' !== (string) $extra['license_plan'] ) {
		$payload['license_plan'] = sanitize_key( (string) $extra['license_plan'] );
	}
	if ( isset( $extra['php_log_excerpt'] ) && '' !== (string) $extra['php_log_excerpt'] ) {
		// AR: same character-safe cut as the scrubber. A PHP log line is the one field an error
		// report exists for; losing it to a split umlaut would hide exactly the case we want to read.
		$payload['php_log_excerpt'] = wi_agent_safe_cut( sanitize_textarea_field( (string) $extra['php_log_excerpt'] ), 2000 );
	}
	if ( isset( $extra['feature'] ) && '' !== (string) $extra['feature'] ) {
		$payload['feature'] = sanitize_title( (string) $extra['feature'] );
	} elseif ( ! empty( $payload['prompt'] ) ) {
		$auto = wi_agent_learn_extract_feature( $payload['prompt'] );
		if ( '' !== $auto ) {
			$payload['feature'] = $auto;
		}
	}
	// P10 (gemessen 29.08.2026): NICHT-BLOCKEND VERLIERT EINTRAEGE IM HINTERGRUNDLAUF.
	//
	// `blocking => false` schickt los und liest nichts — im Browser-Aufruf ist das
	// richtig, dort wartet ein Mensch. In einem CLI-/Cron-Lauf endet der Prozess aber,
	// bevor die Leitung geleert ist, und der Eintrag verschwindet ohne Spur. Am Server
	// gemessen: derselbe Aufruf blockend kommt an (`{"ok":true,"stored":true}`),
	// nicht-blockend aus WP-CLI kommt NICHT an.
	//
	// Und genau dort laufen die Baue: der Text-Nachlauf und das Einladungs-Paket haengen
	// im Action Scheduler. Die zweite Haelfte der Erklaerung fuer "0 von 1.044".
	//
	// Deshalb: im Hintergrund blockend mit knapper Frist (drei Sekunden am Ende eines
	// zweiminuetigen Baus faellt nicht auf), im Browser weiter nicht-blockend, damit
	// kein Gastgeber auf sein Gespraech wartet.
	$wi_in_background = ( defined( 'WP_CLI' ) && WP_CLI )
		|| ( defined( 'DOING_CRON' ) && DOING_CRON )
		|| did_action( 'action_scheduler_before_execute' );

	$headers = wi_node_json_headers();
	// AI-Relay braucht den Token (Prüfer-Befund F4, 2026-09-12): der geteilte Schluessel allein
	// reicht nach dem Key-Cutover nicht — ohne Token fiele das Lernbuch still weg.
	if ( function_exists( 'wi_ai_relay_auth_headers' ) ) {
		$headers = array_merge( $headers, wi_ai_relay_auth_headers() );
	}
	$args = array(
		'timeout'  => $wi_in_background ? 3 : 2,
		'blocking' => $wi_in_background,
		'headers'  => $headers,
		'body'     => wp_json_encode( $payload ),
	);

	$wi_res = wp_remote_post( $url, $args );

	// Kein stiller Rueckfall: geht der Eintrag im Hintergrund verloren, wissen wir es.
	// Im Browser gibt es nichts zu pruefen (nicht-blockend liefert keine Antwort).
	if ( $wi_in_background && function_exists( 'wi_degrade' ) ) {
		if ( is_wp_error( $wi_res ) ) {
			wi_degrade( 'agent_learn', 'send_failed', array( 'event' => (string) $event ) );
		} elseif ( (int) wp_remote_retrieve_response_code( $wi_res ) >= 300 ) {
			wi_degrade(
				'agent_learn',
				'refused',
				array(
					'event' => (string) $event,
					'code'  => (int) wp_remote_retrieve_response_code( $wi_res ),
				)
			);
		}
	}
}

/**
 * #A1343: one reading of "why did this fail", used by every learn emitter.
 *
 * A step that threw carries the technical sentence in debug_reason, while 'error' holds only the
 * friendly "say try that again" text that names nothing. Prefer the technical one; this value never
 * reaches a host or a participant, it only travels to the learn store.
 *
 * @param array<string,mixed> $result Kernel result envelope.
 * @return string Raw reason, '' when the call succeeded or nothing was supplied.
 */
function wi_agent_learn_reason_from_result( $result ) {
	if ( ! is_array( $result ) || ! empty( $result['ok'] ) ) {
		return '';
	}
	if ( ! empty( $result['debug_reason'] ) ) {
		return (string) $result['debug_reason'];
	}
	if ( ! empty( $result['error'] ) ) {
		return (string) $result['error'];
	}
	return '';
}

/**
 * E-095: did this call only ASK for the presenter's name instead of failing?
 *
 * #A1512 holds the create on purpose when no host name is known and hands the question back
 * through the conversation. That halt is the guard working, but it travelled to the learn store
 * as apply_error / invoke_error / mcp_invoke_error — so the better the guard worked, the more
 * broken the build figures looked. One reading for all three emitters.
 *
 * Not WI_Capability_Kernel::result_is_question(): that gate answers the wider "was this a
 * question at all" (it also honours the plan's own `question` flag) and is free to grow another
 * code later, while the marker written here names THIS one reason. The code the kernel returns
 * lives under 'code'; a plan carries it one level down, on the step that asked — the same walk
 * the reason lookup above does.
 *
 * @param array<string,mixed> $result Kernel result envelope.
 * @return bool
 */
function wi_agent_learn_held_for_host_name( $result ) {
	return wi_agent_learn_result_carries_code( $result, 'host_name_required' );
}

/**
 * Did this build stop to let the host read the generated texts? (Tobias 2026-08-13)
 *
 * Same reading as the presenter-name halt above and for the same reason: the build answers ok:false
 * with a sentence, and without this every host who is shown his invitation text before the webinar
 * is built would file as a failed build in exactly the figures that are supposed to show whether
 * the assistant works.
 *
 * @param array<string,mixed> $result Kernel result envelope.
 * @return bool
 */
function wi_agent_learn_held_for_texts_approval( $result ) {
	return wi_agent_learn_result_carries_code( $result, 'texts_approval_required' );
}

/**
 * #A-async: did this build come back "still writing the texts" instead of failing?
 *
 * build_pending is neither a failure nor a question the host must answer — the client polls
 * the same plan with data.build_key until the texts are done. Like the two halts above it must
 * not file as a failed build in the figures that show whether the assistant works.
 *
 * @param array<string,mixed> $result Kernel result envelope.
 * @return bool
 */
function wi_agent_learn_held_for_build_pending( $result ) {
	return wi_agent_learn_result_carries_code( $result, 'build_pending' );
}

/**
 * Does this result — or any step inside it — carry this machine code on a failed call?
 *
 * The walk both halts above need: the kernel returns the code at the top level, while a plan
 * carries it one level down on the step that asked.
 *
 * @param array<string,mixed> $result Kernel result envelope.
 * @param string              $code   Machine code to look for.
 * @return bool
 */
function wi_agent_learn_result_carries_code( $result, $code ) {
	if ( ! is_array( $result ) || ! empty( $result['ok'] ) ) {
		return false;
	}
	if ( isset( $result['code'] ) && $code === (string) $result['code'] ) {
		return true;
	}
	if ( empty( $result['data']['results'] ) || ! is_array( $result['data']['results'] ) ) {
		return false;
	}
	foreach ( $result['data']['results'] as $step_res ) {
		if ( ! is_array( $step_res ) ) {
			continue;
		}
		$step_out = ( isset( $step_res['result'] ) && is_array( $step_res['result'] ) ) ? $step_res['result'] : $step_res;
		if ( ! empty( $step_out['ok'] ) ) {
			continue;
		}
		if ( isset( $step_out['code'] ) && $code === (string) $step_out['code'] ) {
			return true;
		}
	}
	return false;
}

/**
 * U: did this build's create step REUSE the webinar a moment ago instead of creating one?
 *
 * maybe_reuse_recent_create() answers a resubmitted create step with the id it just built and
 * `reused => true`, so apply_plan() reports the same created_id twice. Its own doc comment says
 * callers can tell when they care — nobody did, so a double-click counted as two new webinars in
 * every figure fed from these emitters, and the chat told the host a second one existed.
 *
 * @param array<string,mixed> $result Apply result from the kernel.
 * @return bool True when the create step handed back an already-built webinar.
 */
function wi_agent_build_create_was_reused( $result ) {
	if ( ! is_array( $result ) || empty( $result['data']['results'] ) || ! is_array( $result['data']['results'] ) ) {
		return false;
	}
	foreach ( $result['data']['results'] as $step ) {
		if ( ! is_array( $step ) || empty( $step['tool'] ) || 'wi_create_webinar' !== (string) $step['tool'] ) {
			continue;
		}
		if ( ! empty( $step['result']['ok'] ) && ! empty( $step['result']['data']['reused'] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Emit funnel outcome after apply (#A1237 P114).
 *
 * @param array<string,mixed> $plan   Plan blob.
 * @param array<string,mixed> $result Apply result from kernel.
 */
function wi_agent_learn_emit_apply_funnel( $plan, $result ) {
	if ( ! is_array( $plan ) || ! is_array( $result ) ) {
		return;
	}
	$intent     = ! empty( $plan['intent'] ) ? (string) $plan['intent'] : '';
	$created_id = ! empty( $result['data']['created_id'] ) ? (int) $result['data']['created_id'] : 0;
	$reused     = wi_agent_build_create_was_reused( $result );
	$tools      = array();
	if ( ! empty( $plan['steps'] ) && is_array( $plan['steps'] ) ) {
		foreach ( $plan['steps'] as $step ) {
			if ( ! empty( $step['tool'] ) ) {
				$tools[] = (string) $step['tool'];
			}
		}
	}
	$clarify_n = 0;
	if ( ! empty( $plan['clarifying_questions'] ) && is_array( $plan['clarifying_questions'] ) ) {
		$clarify_n = count( $plan['clarifying_questions'] );
	}
	// #A1342: the two sister emitters (agent_plan, agent_invoke) already ship error_code; this one
	// never did. Consequence, measured on the learn store 2026-07-30: one host's build failed three
	// times in a single session (created_id 0 each time) and not one of the recorded builds carries
	// a reason — so the cause cannot be reconstructed even with full code access, because the only
	// machine that knows it is a foreign host. The reason is already in the payload: apply_plan()
	// puts the failing step's own error under data.results, and #A1341 lifts it to the top level.
	// Most specific source wins; the key is only set on failure so successful builds do not grow an
	// empty field (same contract as #0j2).
	$error_code = '';
	// E-095: a build that stopped to ask for the presenter's name did not fail — it asked, and the
	// question is already on its way back to the host. Named as its own outcome, and with no
	// error_code at all, so the halt leaves the failure figures alone.
	$held_for_host_name = wi_agent_learn_held_for_host_name( $result );
	// Same for the stop that shows the host his texts before the webinar is written.
	$held_for_texts = wi_agent_learn_held_for_texts_approval( $result );
	// #A-async: and same for the "still writing the texts" answer — the build is running in the
	// background, the client polls; it never entered the failure figures.
	$held_for_build_pending = wi_agent_learn_held_for_build_pending( $result );
	$held_for_host_name = $held_for_host_name || $held_for_texts || $held_for_build_pending;
	if ( empty( $result['ok'] ) && ! $held_for_host_name ) {
		if ( ! empty( $result['data']['results'] ) && is_array( $result['data']['results'] ) ) {
			foreach ( $result['data']['results'] as $step_res ) {
				if ( ! is_array( $step_res ) ) {
					continue;
				}
				$step_out = ( isset( $step_res['result'] ) && is_array( $step_res['result'] ) ) ? $step_res['result'] : $step_res;
				if ( ! empty( $step_out['ok'] ) ) {
					continue;
				}
				// #A1343: a step that threw carries the technical reason in debug_reason; 'error'
				// is then only the friendly "say try that again" sentence, which names nothing.
				// Prefer the technical one — this field is never shown to a host.
				if ( ! empty( $step_out['debug_reason'] ) ) {
					$error_code = (string) $step_out['debug_reason'];
					break;
				}
				if ( ! empty( $step_out['error'] ) ) {
					$error_code = (string) $step_out['error'];
					break;
				}
			}
		}
		if ( '' === $error_code && ! empty( $result['code'] ) ) {
			$error_code = (string) $result['code'];
		}
		if ( '' === $error_code && ! empty( $result['error'] ) ) {
			$error_code = (string) $result['error'];
		}
		if ( '' === $error_code ) {
			// A failure that carries no reason at all still has to be distinguishable from a build
			// recorded by an older plugin, where the field did not exist. Absent = old build;
			// "unknown" = current build, reason genuinely not supplied by the failing path.
			$error_code = 'unknown';
		}
	}
	$apply_payload = array(
		'intent'            => $intent,
		'tools'             => $tools,
		'summary'           => ! empty( $result['ok'] ) ? ( $reused ? 'apply_ok_reused' : 'apply_ok' ) : ( $held_for_texts ? 'held_for_texts_approval' : ( $held_for_host_name ? 'held_for_host_name' : 'apply_error' ) ),
		// U: created_id is what "how many webinars were built" is counted from, so a reuse must not
		// fill it. campaign_id still names the webinar this turn concerned, so nothing is lost.
		'created_id'        => $reused ? 0 : $created_id,
		'campaign_id'       => $created_id,
		// The reuse itself travels as funnel_stage + summary; a separate boolean is not in
		// wi_agent_learn_emit()'s forwarding allow-list and would be silently dropped.
		'funnel_stage'      => $reused ? 'webinar_reused' : ( $created_id > 0 ? 'webinar_draft' : 'apply_only' ),
		'clarifying_count'  => $clarify_n,
	);
	if ( '' !== $error_code ) {
		$apply_payload['error_code'] = $error_code;
	}
	// E-003 continuation: a failed build is the one error worth reconstructing, and until now it was
	// the only error path with no context at all (see wi_agent_error_report_facts_from_plan()).
	// E-095: a held question is not that path — wi_agent_learn_attach_error_context() says so in its
	// own doc comment ("call only on the failure path"), and its debug.log excerpt plus facts
	// snapshot would mark the row as an error report again through the back door.
	if ( empty( $result['ok'] ) && ! $held_for_host_name && function_exists( 'wi_agent_learn_attach_error_context' ) ) {
		$apply_payload = wi_agent_learn_attach_error_context( $apply_payload, wi_agent_error_report_facts_from_plan( $plan ) );
	}
	wi_agent_learn_emit( 'agent_apply', $apply_payload );
	// U: the second emitter below records "a webinar reached draft/published". On a reuse that
	// already happened on the first click, so firing it again reported the same webinar twice.
	if ( $reused || $created_id < 1 || ! is_object( WebinarignitionManager::webinarignition_get_webinar_data( $created_id ) ) ) {
		return;
	}
	$data   = WebinarignitionManager::webinarignition_get_webinar_data( $created_id );
	$status = ! empty( $data->webinar_status ) ? sanitize_key( (string) $data->webinar_status ) : 'draft';
	wi_agent_learn_emit(
		'agent_funnel',
		array(
			'intent'       => $intent,
			'campaign_id'  => $created_id,
			'created_id'   => $created_id,
			'funnel_stage' => 'published' === $status ? 'webinar_published' : 'webinar_draft',
			'summary'      => 'published' === $status ? 'created_published' : 'created_draft',
			'tools'        => $tools,
		)
	);
}

/**
 * Best-effort feature-ask slug from redacted Agent intent (#A1207).
 *
 * @param string $text Already-redacted intent text.
 * @return string Empty or short slug.
 */
function wi_agent_learn_extract_feature( $text ) {
	$text = strtolower( (string) $text );
	if ( '' === $text ) {
		return '';
	}
	// Known WI gaps first (stable slugs for Node votes).
	$map = array(
		'blinking'           => 'live-status-indicator',
		'blink'              => 'live-status-indicator',
		'live indicator'     => 'live-status-indicator',
		'red live'           => 'live-status-indicator',
		'own ai'             => 'byo-ai-keys',
		'bring your own'     => 'byo-ai-keys',
		'my own api'         => 'byo-ai-keys',
		'own api key'        => 'byo-ai-keys',
		'evergreen schedule' => 'evergreen-schedule-agent',
		'mct'                => 'mct-evergreen',
		'100ms room'         => '100ms-room-tune',
		'digistore'          => 'commerce-digistore',
		'woocommerce'        => 'commerce-woo',
		'improve webinar'    => 'improve-in-place',
		'improve campaign'   => 'improve-in-place',
		'verbesser'          => 'improve-in-place',
	);
	foreach ( $map as $needle => $slug ) {
		if ( false !== strpos( $text, $needle ) ) {
			return $slug;
		}
	}
	// Explicit "feature: name"
	if ( preg_match( '/\bfeature\s*[:=]\s*([a-z0-9][a-z0-9 _\-]{2,40})/', $text, $m ) ) {
		return sanitize_title( trim( $m[1] ) );
	}
	if ( preg_match( '/\b(?:add|need|want|missing|request)\s+(?:a\s+|an\s+|the\s+)?(?:feature|button|toggle|setting|option)\s+(?:for\s+|to\s+|called\s+)?([a-z0-9][a-z0-9 _\-]{2,40})/', $text, $m ) ) {
		$slug = sanitize_title( trim( $m[1] ) );
		return ( strlen( $slug ) > 48 ) ? substr( $slug, 0, 48 ) : $slug;
	}
	return '';
}

/**
 * Emit anonymized STT session metrics to Node (Learn consent required).
 *
 * @param array<string,mixed> $metrics Provider, outcome, duration_ms, load_ms, locale, error_code,
 *                                     chars_returned.
 */
function wi_agent_stt_emit( $metrics = array() ) {
	$metrics = is_array( $metrics ) ? $metrics : array();
	$metrics['event'] = 'stt_session';
	wi_agent_learn_emit( 'stt_session', $metrics );
}

/**
 * REST: record STT telemetry from the Agent mic UI.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function wi_agent_rest_stt_telemetry( $request ) {
	$gate = wi_agent_require_learn_consent();
	if ( is_wp_error( $gate ) ) {
		return $gate;
	}
	$body = $request->get_json_params();
	if ( ! is_array( $body ) ) {
		$body = array();
	}
	wi_agent_stt_emit(
		array(
			'provider'     => isset( $body['provider'] ) ? (string) $body['provider'] : '',
			'outcome'      => isset( $body['outcome'] ) ? (string) $body['outcome'] : '',
			'duration_ms'  => isset( $body['duration_ms'] ) ? (int) $body['duration_ms'] : 0,
			'load_ms'      => isset( $body['load_ms'] ) ? (int) $body['load_ms'] : 0,
			'locale'       => isset( $body['locale'] ) ? (string) $body['locale'] : '',
			'error_code'   => isset( $body['error_code'] ) ? (string) $body['error_code'] : '',
			// BT: length only, never the transcript itself — enough to tell "dictation returned
			// nothing" from "dictation returned a sentence" without storing what was said.
			'chars_returned' => isset( $body['chars_returned'] ) ? (int) $body['chars_returned'] : 0,
			// S6 (2026-11-21): where the failure happened. Slugs only, all four go through
			// sanitize_key() below, so nothing free-form can reach the store.
			'browser'      => isset( $body['browser'] ) ? (string) $body['browser'] : '',
			'context'      => isset( $body['context'] ) ? (string) $body['context'] : '',
			'ability'      => isset( $body['ability'] ) ? (string) $body['ability'] : '',
			'method'       => isset( $body['method'] ) ? (string) $body['method'] : '',
		)
	);
	return new WP_REST_Response( array( 'ok' => true ), 200 );
}

/**
 * Admin review URL for Agent learn digest (#A1237 P114).
 *
 * @return string
 */
function wi_agent_learn_review_url() {
	$url = admin_url( 'admin.php?page=webinarignition_agent&wi_learn_digest=1' );
	/**
	 * Filter learn digest review URL (e.g. webinarignition.com product page).
	 *
	 * @param string $url Default wp-admin Agent page.
	 */
	return (string) apply_filters( 'wi_agent_learn_review_url', $url );
}

/**
 * Fetch learn digest JSON from Node (#A1237 P114).
 *
 * @return array<string,mixed>|WP_Error
 */
function wi_agent_learn_fetch_digest_from_node() {
	// Read the digest from the same host wi_agent_learn_node_ingest_url() writes to — see that
	// function's docblock (E-003b) for why that is the volume-backed app, not the AI relay.
	// A digest read from the other host would report an almost empty log and look like data loss.
	if ( ! function_exists( 'wi_node_json_headers' ) ) {
		return new WP_Error( 'wi_learn_no_node', __( 'Node relay is not configured.', 'webinar-ignition' ), array( 'status' => 503 ) );
	}
	$base = function_exists( 'wi_node_get_base_url' ) ? wi_node_get_base_url() : ( function_exists( 'wi_ai_node_relay_base_url' ) ? wi_ai_node_relay_base_url() : '' );
	if ( '' === $base ) {
		return new WP_Error( 'wi_learn_no_node', __( 'Node relay is not configured.', 'webinar-ignition' ), array( 'status' => 503 ) );
	}
	$url  = rtrim( $base, '/' ) . '/v1/agent-learn/digest';
	$resp = wp_remote_get(
		$url,
		array(
			'timeout' => 12,
			'headers' => function_exists( 'wi_node_realtime_json_headers' ) ? wi_node_realtime_json_headers() : wi_node_json_headers(),
		)
	);
	if ( is_wp_error( $resp ) ) {
		return $resp;
	}
	$code = (int) wp_remote_retrieve_response_code( $resp );
	$body = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
	if ( 200 !== $code || ! is_array( $body ) ) {
		return new WP_Error( 'wi_learn_digest_fail', __( 'Learn digest is unavailable.', 'webinar-ignition' ), array( 'status' => 502 ) );
	}
	return $body;
}

/**
 * REST: learn digest for admin review (#A1237 P114).
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function wi_agent_rest_learn_digest( $request ) {
	$digest = wi_agent_learn_fetch_digest_from_node();
	if ( is_wp_error( $digest ) ) {
		return $digest;
	}
	$digest['review_url'] = wi_agent_learn_review_url();
	return rest_ensure_response( $digest );
}

/**
 * REST: host rates a generated output (WI-INTERACTIVE self-improvement loop).
 * Accepts output_kind (slide|script|text|email), a 1-10 quality_rating and an optional short note.
 * Re-emits through wi_agent_learn_emit() so consent, scrubbing and the learn store all apply.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function wi_agent_rest_rate_output( $request ) {
	$output_kind = substr( preg_replace( '/[^a-z_\-]/i', '', (string) $request['output_kind'] ), 0, 24 );
	if ( '' === $output_kind || ! in_array( $output_kind, array( 'slide', 'script', 'text', 'email', 'other' ), true ) ) {
		return new WP_Error( 'wi_rate_bad_kind', __( 'Invalid output kind.', 'webinar-ignition' ), array( 'status' => 400 ) );
	}
	$rating = is_numeric( $request['quality_rating'] ) ? max( 1, min( 10, (int) round( (float) $request['quality_rating'] ) ) ) : 0;
	if ( $rating < 1 ) {
		return new WP_Error( 'wi_rate_bad_rating', __( 'Rating must be between 1 and 10.', 'webinar-ignition' ), array( 'status' => 400 ) );
	}
	$note = isset( $request['quality_note'] ) ? trim( (string) $request['quality_note'] ) : '';
	if ( function_exists( 'wi_agent_learn_emit' ) ) {
		wi_agent_learn_emit(
			'output_rating',
			array(
				'output_kind'    => $output_kind,
				'quality_rating' => $rating,
				'quality_note'   => $note,
			)
		);
	}
	return rest_ensure_response( array( 'success' => true, 'output_kind' => $output_kind, 'quality_rating' => $rating ) );
}

/**
 * REST #hostfeedback (Tobias 2026-10-03, Michael Blömeke): der Host meldet aus dem Mini-Agenten
 * direkt auf seiner Seite eine schwache Antwort ("Das war nicht gut"). Zwei Wege, wie entschieden:
 *  - Kanal B: wi_agent_feedback_send() leitet den Fall an den BESTEHENDEN Feedback-Store weiter
 *    (POST /v1/feedback, data/feedback.jsonl auf dem Relay) — fire-and-forget, kein neuer Kanal.
 *  - Kanal C: zusaetzlich eine kurze interne Betriebs-Mail an die Betreiber-Adresse, damit der
 *    Fall ohne Chat-Kopie bei uns ankommt.
 * Der Aufruf blockiert den Chat nicht; faellt ein Kanal aus, laeuft der andere und der Chatfluss
 * unveraendert weiter. Kein Teilnehmer-Versand — die Mail ist interne Betriebs-Mail.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function wi_agent_rest_host_feedback( $request ) {
	$body = $request->get_json_params();
	if ( ! is_array( $body ) ) {
		$body = array();
	}
	$last_user   = isset( $body['last_user'] ) ? trim( (string) $body['last_user'] ) : '';
	$last_agent  = isset( $body['last_agent'] ) ? trim( (string) $body['last_agent'] ) : '';
	$campaign_id = isset( $body['campaign_id'] ) ? absint( $body['campaign_id'] ) : 0;
	$page        = isset( $body['page'] ) ? sanitize_key( (string) $body['page'] ) : '';
	$page_url    = isset( $body['page_url'] ) ? esc_url_raw( (string) $body['page_url'] ) : '';
	// #Verlauf (Tobias 2026-10-14): der zuletzt geaenderte Stand reist mit der Meldung. Damit
	// laesst sich der gemeldete Fall rekonstruieren, ohne beim Host nachzufragen. Kurz halten —
	// es ist ein Kontext-Hinweis, keine Textkopie.
	$last_change = isset( $body['last_change'] ) ? trim( (string) $body['last_change'] ) : '';
	if ( '' !== $last_change ) {
		$last_change = ( function_exists( 'mb_substr' ) ? mb_substr( $last_change, 0, 500 ) : substr( $last_change, 0, 500 ) );
	}

	$campaign_title = '';
	if ( $campaign_id > 0 && function_exists( 'wi_agent_facts_from_campaign' ) ) {
		$facts = wi_agent_facts_from_campaign( $campaign_id );
		if ( is_array( $facts ) && isset( $facts['title'] ) && is_scalar( $facts['title'] ) ) {
			$campaign_title = (string) $facts['title'];
		}
	}

	// Kanal B: den vorhandenen Feedback-Weg benutzen (kein zweiter Kanal erfinden). Die gemeldete
	// Agent-Antwort ist die Suggestion, der Kontext beschreibt Kampagne und Seite.
	$suggestion = '' !== $last_agent ? $last_agent : $last_user;
	$context    = sprintf(
		'host marked an answer as not good; campaign:%d %s; page:%s; url:%s%s',
		$campaign_id,
		$campaign_title,
		$page,
		$page_url,
		( '' !== $last_change ) ? ( '; last_change:' . $last_change ) : ''
	);
	if ( function_exists( 'wi_agent_feedback_send' ) ) {
		// kind 'ux' (nicht 'prompt_rule'): eine als schlecht markierte Agent-Antwort ist ein
		// UX-Signal des Hosts, kein Regel-Vorschlag des Modells. Sonst würde eine normale
		// Chat-Antwort als Prompt-Regel-Kandidat in die Learn-Pipeline gespeist (Prüfer-Fund 2026-10-03).
		wi_agent_feedback_send( mb_substr( $suggestion, 0, 4000 ), mb_substr( $context, 0, 2000 ), 'ux' );
	}

	// Kanal C: kurze interne Mail an die Betreiber-Adresse (Filter wie beim Learn-Digest, damit
	// ein Betreiber sie umlenken kann). Kein Teilnehmer-Versand; kein Impressum/Abmeldelink noetig.
	$to      = apply_filters( 'wi_agent_host_feedback_email', get_option( 'admin_email' ) );
	$subject = sprintf(
		/* translators: %d: campaign id */
		__( 'WebinarIgnition Agent feedback: answer marked as not good (campaign %d)', 'webinar-ignition' ),
		$campaign_id
	);
	$lines = array(
		__( 'Internal note: a host marked an Agent answer as not good.', 'webinar-ignition' ),
		'',
		__( 'Campaign', 'webinar-ignition' ) . ': ' . $campaign_id . ( '' !== $campaign_title ? ' (' . $campaign_title . ')' : '' ),
		__( 'Page', 'webinar-ignition' ) . ': ' . ( '' !== $page ? $page : '-' ),
		__( 'URL', 'webinar-ignition' ) . ': ' . ( '' !== $page_url ? $page_url : '-' ),
		__( 'Time', 'webinar-ignition' ) . ': ' . current_time( 'mysql' ),
		'',
		__( 'Last host message', 'webinar-ignition' ) . ':',
		( '' !== $last_user ? $last_user : '-' ),
		'',
		__( 'Last Agent answer', 'webinar-ignition' ) . ':',
		( '' !== $last_agent ? $last_agent : '-' ),
	);
	$sent = wp_mail( $to, $subject, implode( "\n", $lines ) );

	return rest_ensure_response(
		array(
			'success' => true,
			'stored'  => true,
			'mailed'  => (bool) $sent,
			'to'      => $to,
		)
	);
}

/**
 * REST permission: Node batch notify via shared API key.
 *
 * @param WP_REST_Request $request Request.
 * @return bool
 */
function wi_agent_rest_learn_batch_notify_permission( $request ) {
	if ( ! wi_agent_is_enabled() || ! function_exists( 'wi_node_get_api_key' ) || ! function_exists( 'wi_node_default_api_key' ) ) {
		return false;
	}
	$configured = (string) wi_node_get_api_key();
	// #Axxx (2026-08-03, security audit): an empty key OR the shared default that ships with
	// EVERY install (wi_node_default_api_key()) must never pass as "configured" — otherwise
	// every WebinarIgnition site on earth authenticates against the same public string.
	if ( '' === $configured || hash_equals( wi_node_default_api_key(), $configured ) ) {
		return false;
	}
	// Header only — a query-string api_key ends up in access logs and proxies.
	$key = (string) $request->get_header( 'x-wi-api-key' );
	if ( '' === $key ) {
		return false;
	}
	return hash_equals( $configured, $key );
}

/**
 * REST: Node calls when learn batch threshold reached (#A1237 P114).
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function wi_agent_rest_learn_batch_notify( $request ) {
	$body = $request->get_json_params();
	if ( ! is_array( $body ) ) {
		$body = array();
	}
	$total   = isset( $body['total_events'] ) ? max( 0, (int) $body['total_events'] ) : 0;
	$batch_n = isset( $body['batch_number'] ) ? max( 1, (int) $body['batch_number'] ) : 1;
	$review  = wi_agent_learn_review_url();
	$digest  = rest_url( 'wi/v1/agent/learn-digest' );
	$to      = apply_filters( 'wi_agent_learn_notify_email', get_option( 'admin_email' ) );
	$subject = sprintf(
		/* translators: 1: batch number, 2: total events */
		__( 'WebinarIgnition Agent learn batch %1$d ready (%2$d events)', 'webinar-ignition' ),
		$batch_n,
		$total
	);
	$message  = __( 'A new anonymized Agent learn batch is ready for review.', 'webinar-ignition' ) . "\n\n";
	$message .= __( 'Review digest:', 'webinar-ignition' ) . ' ' . $review . "\n";
	$message .= __( 'JSON digest:', 'webinar-ignition' ) . ' ' . $digest . "\n";
	wp_mail( $to, $subject, $message );
	return new WP_REST_Response(
		array(
			'ok'       => true,
			'sent_to'  => $to,
			'batch'    => $batch_n,
			'total'    => $total,
			'review'   => $review,
		),
		200
	);
}

/**
 * E-030 (Tobias 2026-07-31): the manual-pick list for the single dictation-language control —
 * same seven languages wi-prompter.php offers (wi_prompter_language_options() on the public
 * page), so a host sees the same choices there and here.
 *
 * @return array<string,string> 2-letter code => translated label
 */
function wi_agent_mic_lang_choices() {
	// E-033 (Tobias 2026-07-31, correcting E-032): "wir ergaenzen das Dropdown von den
	// Sprachen mit den Sprachen, die Web Speech kann" — NOT the 23 WI already translates.
	// Those are two different things that do not depend on each other: a host can dictate in
	// Turkish while reading the interface in English, and picking Turkish here is itself the
	// signal that Turkish is wanted ("wenn Türkisch nicht drinsteht, kann man auch die
	// Sprache nicht wählen" — the list would be measuring nothing). This is every one of the
	// 34 unique codes WI_SPEECH_LANG_REGIONS (assets/wi-agent-admin.js) offers a region tag
	// for — cross-checked against Google's own Cloud Speech-to-Text language documentation
	// (cloud.google.com/speech-to-text/docs/languages, checked 2026-07-31), the closest
	// citable source for what Chrome's built-in recognizer can do; Safari's own coverage is
	// not separately confirmed by that source. "nb" stands in for the map's "no" as well
	// (same language, one menu entry) so the list has no visible duplicate.
	if ( function_exists( 'wi_mic_speech_lang_choices' ) ) {
		return wi_mic_speech_lang_choices();
	}
	return array(
		'af' => __( 'Afrikaans', 'webinar-ignition' ),
		'ar' => __( 'Arabic', 'webinar-ignition' ),
		'bg' => __( 'Bulgarian', 'webinar-ignition' ),
		'ca' => __( 'Catalan', 'webinar-ignition' ),
		'cs' => __( 'Czech', 'webinar-ignition' ),
		'da' => __( 'Danish', 'webinar-ignition' ),
		'de' => __( 'German', 'webinar-ignition' ),
		'el' => __( 'Greek', 'webinar-ignition' ),
		'en' => __( 'English', 'webinar-ignition' ),
		'es' => __( 'Spanish', 'webinar-ignition' ),
		'fi' => __( 'Finnish', 'webinar-ignition' ),
		'fr' => __( 'French', 'webinar-ignition' ),
		'he' => __( 'Hebrew', 'webinar-ignition' ),
		'hi' => __( 'Hindi', 'webinar-ignition' ),
		'hr' => __( 'Croatian', 'webinar-ignition' ),
		'hu' => __( 'Hungarian', 'webinar-ignition' ),
		'id' => __( 'Indonesian', 'webinar-ignition' ),
		'it' => __( 'Italian', 'webinar-ignition' ),
		'ja' => __( 'Japanese', 'webinar-ignition' ),
		'ko' => __( 'Korean', 'webinar-ignition' ),
		'nb' => __( 'Norwegian', 'webinar-ignition' ),
		'nl' => __( 'Dutch', 'webinar-ignition' ),
		'pl' => __( 'Polish', 'webinar-ignition' ),
		'pt' => __( 'Portuguese', 'webinar-ignition' ),
		'ro' => __( 'Romanian', 'webinar-ignition' ),
		'ru' => __( 'Russian', 'webinar-ignition' ),
		'sk' => __( 'Slovak', 'webinar-ignition' ),
		'sv' => __( 'Swedish', 'webinar-ignition' ),
		'th' => __( 'Thai', 'webinar-ignition' ),
		'tr' => __( 'Turkish', 'webinar-ignition' ),
		'uk' => __( 'Ukrainian', 'webinar-ignition' ),
		'ur' => __( 'Urdu', 'webinar-ignition' ),
		'vi' => __( 'Vietnamese', 'webinar-ignition' ),
		'zh' => __( 'Chinese', 'webinar-ignition' ),
	);
}

/**
 * E-030 (Tobias 2026-07-31): the three known ways to turn speech into text here — the
 * "Method" half of the single dictation control.
 *
 * S3 (Plan ~/.opencode/plan/spracheingabe.md): `available` says only what THIS server knows.
 * OpenAI Realtime is not set up, so it stays false with its reason. Whether Web Speech or the
 * browser recorder works is a fact about the browser, not about the server — those two carry
 * null here, and assets/wi-voice-input.js decides the display for them before the first click
 * (wiVoice.guide()). A true/false guess here would be a second truth next to the module.
 * The two hints carry the wording from the lektor (2026-11-21): no browser name, no price.
 *
 * @return array<string,array{label:string,hint:string,available:bool|null,unavailable_reason:string}>
 */
function wi_agent_mic_method_choices() {
	return array(
		'webspeech' => array(
			'label'              => __( 'Web Speech (instant)', 'webinar-ignition' ),
			'hint'               => __( 'Speak, and your text appears.', 'webinar-ignition' ),
			'available'          => null,
			'unavailable_reason' => '',
		),
		'record' => array(
			'label'              => __( 'Record, then write it down', 'webinar-ignition' ),
			'hint'               => __( 'Record your voice, get the text back in the language you spoke.', 'webinar-ignition' ),
			'available'          => null,
			'unavailable_reason' => '',
		),
		'realtime' => array(
			'label'              => __( 'OpenAI Realtime', 'webinar-ignition' ),
			// translators: this is a disabled-option reason, kept short on purpose.
			'hint'               => __( 'Not turned on yet — waiting for spam protection to be finished.', 'webinar-ignition' ),
			'available'          => false,
			'unavailable_reason' => __( 'not set up yet', 'webinar-ignition' ),
		),
	);
}

/**
 * Register REST routes.
 */

/**
 * OpenAI (or compatible) API key for Whisper STT (#A1210). Optional.
 *
 * @return string
 */
function wi_agent_stt_openai_key() {
	$key = '';
	if ( function_exists( 'wi_ai_get_wp_connector_api_key' ) ) {
		$key = (string) wi_ai_get_wp_connector_api_key( 'openai' );
	}
	if ( '' === $key ) {
		$key = (string) get_option( 'wi_stt_openai_api_key', '' );
	}
	if ( '' === $key ) {
		$key = (string) getenv( 'OPENAI_API_KEY' );
	}
	/**
	 * Filter Whisper / OpenAI STT API key for Agent Speak.
	 *
	 * @param string $key API key or empty.
	 */
	return (string) apply_filters( 'wi_agent_stt_openai_api_key', $key );
}

/**
 * POST multipart audio → Whisper text (#A1210).
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function wi_agent_rest_transcribe( $request ) {
	$gate = wi_agent_require_learn_consent();
	if ( is_wp_error( $gate ) ) {
		return $gate;
	}
	$key = wi_agent_stt_openai_key();
	if ( '' === $key ) {
		return new WP_Error(
			'wi_stt_no_server_key',
			__( 'No server speech key configured. The browser will transcribe locally.', 'webinar-ignition' ),
			array( 'status' => 501 )
		);
	}
	$files = $request->get_file_params();
	if ( empty( $files['audio'] ) || empty( $files['audio']['tmp_name'] ) || ! is_uploaded_file( $files['audio']['tmp_name'] ) ) {
		return new WP_Error(
			'wi_stt_no_audio',
			__( 'No audio upload received.', 'webinar-ignition' ),
			array( 'status' => 400 )
		);
	}
	$tmp  = $files['audio']['tmp_name'];
	$size = isset( $files['audio']['size'] ) ? (int) $files['audio']['size'] : 0;
	if ( $size < 1 || $size > 25 * 1024 * 1024 ) {
		return new WP_Error(
			'wi_stt_bad_size',
			__( 'Audio must be between 1 byte and 25 MB.', 'webinar-ignition' ),
			array( 'status' => 400 )
		);
	}
	$filename = ! empty( $files['audio']['name'] ) ? sanitize_file_name( (string) $files['audio']['name'] ) : 'speak.webm';
	$mime     = ! empty( $files['audio']['type'] ) ? (string) $files['audio']['type'] : 'audio/webm';
	$boundary = '----wi' . wp_generate_password( 16, false, false );
	$body     = '';
	$body    .= '--' . $boundary . "\r\n";
	$body    .= 'Content-Disposition: form-data; name="model"' . "\r\n\r\n";
	$body    .= 'whisper-1' . "\r\n";
	$body    .= '--' . $boundary . "\r\n";
	$body    .= 'Content-Disposition: form-data; name="file"; filename="' . $filename . '"' . "\r\n";
	$body    .= 'Content-Type: ' . $mime . "\r\n\r\n";
	$body    .= (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	$body    .= "\r\n--" . $boundary . "--\r\n";

	$response = wp_remote_post(
		'https://api.openai.com/v1/audio/transcriptions',
		array(
			'timeout' => 90,
			'headers' => array(
				'Authorization' => 'Bearer ' . $key,
				'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
			),
			'body'    => $body,
		)
	);
	if ( is_wp_error( $response ) ) {
		return new WP_Error(
			'wi_stt_http',
			__( 'Speech transcription request failed. Try again or type your request.', 'webinar-ignition' ),
			array( 'status' => 502 )
		);
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	if ( $code < 200 || $code >= 300 || ! is_array( $data ) || empty( $data['text'] ) ) {
		return new WP_Error(
			'wi_stt_failed',
			__( 'Could not transcribe audio. Try again or type your request.', 'webinar-ignition' ),
			array( 'status' => 502 )
		);
	}
	$text = sanitize_text_field( (string) $data['text'] );
	return rest_ensure_response(
		array(
			'ok'   => true,
			'text' => $text,
			'via'  => 'whisper',
		)
	);
}

/**
 * POST wi/v1/agent/detect-language { text } -> { ok, lang }
 *
 * #sprachwechsel (Tobias 2026-09-14): Welche Sprache hat der Host gesprochen? Der erkannte Text
 * kann Kauderwelsch sein, weil Web Speech in der falschen Basissprache gehoert hat — ein leichter
 * LLM-Aufruf (Task detect_language, günstigstes Modell, ~10 Tokens) findet die Sprache trotzdem.
 * Gemessen (2026-09-14): "Hola, ist dumm en Alba" -> es, "Tessekur ederim ..." -> tr, echte
 * Saetze tr/es/de/en/ar/ru -> jedes Mal korrekt. Kein Audio, kein Whisper — nur Text.
 *
 * @param WP_REST_Request $request Anfrage mit `text`.
 * @return WP_REST_Response
 */
function wi_agent_rest_detect_language( WP_REST_Request $request ) {
	$text = trim( (string) $request->get_param( 'text' ) );
	if ( '' === $text ) {
		return new WP_Error(
			'wi_lang_no_text',
			__( 'No text to detect.', 'webinar-ignition' ),
			array( 'status' => 400 )
		);
	}
	$text = function_exists( 'wi_agent_safe_cut' ) ? wi_agent_safe_cut( $text, 600 ) : substr( $text, 0, 600 );

	$choices = function_exists( 'wi_agent_mic_lang_choices' ) ? wi_agent_mic_lang_choices() : array();
	$allowed = array_keys( $choices );
	$sys     = 'You detect the language a host is dictating in. The text may be garbled because the '
		. 'speech recognizer listened in the wrong language — find the language the speaker ACTUALLY '
		. 'spoke. Reply with ONLY the ISO 639-1 two-letter code (de, en, es, tr, ar, ru, ...). '
		. 'If you truly cannot tell, reply: und';

	$res = wi_ai_node_chat_request(
		array(
			array( 'role' => 'system', 'content' => $sys ),
			array( 'role' => 'user', 'content' => $text ),
		),
		array(
			'task'       => 'detect_language',
			'max_tokens' => 12,
			'thinking'   => 'disabled',
		)
	);

	if ( empty( $res['ok'] ) || ! isset( $res['content'] ) ) {
		return rest_ensure_response(
			array(
				'ok'   => false,
				'lang' => '',
			)
		);
	}

	$code = strtolower( trim( (string) $res['content'] ) );
	$code = preg_replace( '/[^a-z\-_]/', '', $code );
	$base = preg_split( '/[-_]/', (string) $code );
	$base = strtolower( (string) ( is_array( $base ) ? $base[0] : $code ) );
	// "no"/"nb" sind im Menue EIN Eintrag (nb) — sonst unveraendert uebernehmen.
	if ( 'no' === $base && in_array( 'nb', $allowed, true ) ) {
		$base = 'nb';
	}
	$lang = in_array( $base, $allowed, true ) ? $base : '';

	return rest_ensure_response(
		array(
			'ok'   => ( '' !== $lang ),
			'lang' => $lang,
		)
	);
}

/**
 * Den Lern-Schalter umlegen (P9).
 *
 * @param WP_REST_Request $request Anfrage mit `enabled`.
 * @return WP_REST_Response
 */
function wi_agent_rest_set_learning( WP_REST_Request $request ) {
	$raw = $request->get_param( 'enabled' );
	$on  = ( true === $raw || '1' === (string) $raw || 'true' === strtolower( (string) $raw ) );

	wi_agent_learn_set_enabled( $on );

	return rest_ensure_response(
		array(
			'ok'      => true,
			'enabled' => wi_agent_learn_enabled(),
			'message' => $on
				? _x( 'Learning is on — every build makes the next one better.', 'admin_marketing', 'webinar-ignition' )
				: _x( 'Learning is off. Nothing about your builds leaves this site.', 'admin_ui', 'webinar-ignition' ),
		)
	);
}

function wi_agent_rest_register_routes() {
	$perm = 'wi_agent_rest_permission';

	register_rest_route( 'wi/v1', '/agent/tools', array(
		'methods'             => 'GET',
		'callback'            => 'wi_agent_rest_tools',
		'permission_callback' => $perm,
	) );

	// Tobias 2026-11-11: eine kleine Auskunft fuer den Assistenten, damit die Sperre ohne
	// Neuladen faellt, sobald die Adresse bestaetigt ist.
	register_rest_route( 'wi/v1', '/agent/status', array(
		'methods'             => 'GET',
		'callback'            => 'wi_agent_rest_status',
		'permission_callback' => $perm,
	) );

	// P9: der eine Lern-Schalter. Gleiche Rechte wie der Rest des Agenten
	// (manage_options) — wer den Assistenten bedienen darf, darf auch entscheiden,
	// ob er mitlernt.
	register_rest_route( 'wi/v1', '/agent/learning', array(
		'methods'             => 'POST',
		'callback'            => 'wi_agent_rest_set_learning',
		'permission_callback' => $perm,
		'args'                => array(
			'enabled' => array(
				'required' => true,
			),
		),
	) );

	register_rest_route( 'wi/v1', '/agent/webinars', array(
		'methods'             => 'GET',
		'callback'            => 'wi_agent_rest_list',
		'permission_callback' => $perm,
	) );

	register_rest_route( 'wi/v1', '/agent/webinars/(?P<id>\d+)', array(
		'methods'             => 'GET',
		'callback'            => 'wi_agent_rest_get',
		'permission_callback' => $perm,
		'args'                => array(
			'id' => array( 'validate_callback' => 'absint' ),
		),
	) );

	// B1/#Regel4: as soon as the host picks an existing campaign in the intro, the right panel
	// must show that campaign's own facts (title, format, language, reminders, video, publish
	// state) BEFORE the host types a single word — not only after the first chat turn.
	register_rest_route( 'wi/v1', '/agent/campaign-facts/(?P<id>\d+)', array(
		'methods'             => 'GET',
		'callback'            => 'wi_agent_rest_campaign_facts',
		'permission_callback' => $perm,
		'args'                => array(
			'id' => array( 'validate_callback' => 'absint' ),
		),
	) );

	register_rest_route( 'wi/v1', '/agent/plan', array(
		'methods'             => 'POST',
		'callback'            => 'wi_agent_rest_plan',
		'permission_callback' => $perm,
	) );

	register_rest_route( 'wi/v1', '/agent/apply', array(
		'methods'             => 'POST',
		'callback'            => 'wi_agent_rest_apply',
		'permission_callback' => $perm,
	) );

	register_rest_route( 'wi/v1', '/agent/invoke', array(
		'methods'             => 'POST',
		'callback'            => 'wi_agent_rest_invoke',
		'permission_callback' => $perm,
	) );

	register_rest_route( 'wi/v1', '/agent/consent', array(
		'methods'             => 'POST',
		'callback'            => 'wi_agent_rest_consent',
		'permission_callback' => $perm,
	) );

	register_rest_route( 'wi/v1', '/agent/transcribe', array(
		'methods'             => 'POST',
		'callback'            => 'wi_agent_rest_transcribe',
		'permission_callback' => $perm,
	) );

	// #sprachwechsel (Tobias 2026-09-14): leichte Sprach-Erkennung aus dem diktierten Text.
	register_rest_route( 'wi/v1', '/agent/detect-language', array(
		'methods'             => 'POST',
		'callback'            => 'wi_agent_rest_detect_language',
		'permission_callback' => $perm,
	) );

	register_rest_route( 'wi/v1', '/agent/stt-telemetry', array(
		'methods'             => 'POST',
		'callback'            => 'wi_agent_rest_stt_telemetry',
		'permission_callback' => $perm,
	) );

	register_rest_route( 'wi/v1', '/agent/learn-digest', array(
		'methods'             => 'GET',
		'callback'            => 'wi_agent_rest_learn_digest',
		'permission_callback' => $perm,
	) );

	register_rest_route( 'wi/v1', '/agent/learn-batch-notify', array(
		'methods'             => 'POST',
		'callback'            => 'wi_agent_rest_learn_batch_notify',
		'permission_callback' => 'wi_agent_rest_learn_batch_notify_permission',
	) );

	register_rest_route( 'wi/v1', '/agent/rate-output', array(
		'methods'             => 'POST',
		'callback'            => 'wi_agent_rest_rate_output',
		'permission_callback' => $perm,
	) );

	// #hostfeedback (Tobias 2026-10-03, Michael Blömeke): der Host meldet aus dem Mini-Agenten
	// direkt auf seiner Seite eine schwache Agent-Antwort ("Das war nicht gut"). Dieselbe
	// Berechtigung wie der Rest des Agenten (manage_options) — kein Teilnehmer erreicht die Route.
	register_rest_route( 'wi/v1', '/agent/feedback', array(
		'methods'             => 'POST',
		'callback'            => 'wi_agent_rest_host_feedback',
		'permission_callback' => $perm,
	) );

	register_rest_route( 'wi/v1', '/agent/sessions', array(
		'methods'             => 'GET',
		'callback'            => 'wi_agent_rest_sessions_list',
		'permission_callback' => $perm,
	) );

	register_rest_route( 'wi/v1', '/agent/sessions', array(
		'methods'             => 'POST',
		'callback'            => 'wi_agent_rest_sessions_save',
		'permission_callback' => $perm,
	) );

	register_rest_route( 'wi/v1', '/agent/sessions/(?P<id>[a-zA-Z0-9_-]+)', array(
		'methods'             => 'GET',
		'callback'            => 'wi_agent_rest_sessions_get',
		'permission_callback' => $perm,
	) );

	register_rest_route( 'wi/v1', '/agent/sessions/(?P<id>[a-zA-Z0-9_-]+)', array(
		'methods'             => 'DELETE',
		'callback'            => 'wi_agent_rest_sessions_delete',
		'permission_callback' => $perm,
	) );

	register_rest_route( 'wi/v1', '/agent/sessions', array(
		'methods'             => 'DELETE',
		'callback'            => 'wi_agent_rest_sessions_clear',
		'permission_callback' => $perm,
	) );

	// P3.15: readiness blockers (mail sendability, spam score, mail cron) as clickable tasks
	// under the facts panel. Non-green preflight items become open tasks — the webinar can still
	// be built. Email items are high priority; cron is low (often external cron, not dramatic).
	register_rest_route( 'wi/v1', '/agent/preflight-tasks', array(
		'methods'             => 'GET',
		'callback'            => 'wi_agent_rest_preflight_tasks',
		'permission_callback' => $perm,
	) );

	// Phase 2 (2026-08-31): der "prüfe jetzt ob online"-Knopf. Raemt die Cooldown-/Pack-Sperre ab
	// und holt den Relay-Prompt-Pack neu; die Antwort sagt der Oberflaeche, ob der volle Prompt da ist.
	register_rest_route( 'wi/v1', '/agent/prompt-retry', array(
		'methods'             => 'POST',
		'callback'            => 'wi_agent_rest_prompt_retry',
		'permission_callback' => $perm,
	) );
}
add_action( 'rest_api_init', 'wi_agent_rest_register_routes' );

/**
 * Phase 2 (2026-08-31): "prüfe jetzt ob online" — Cooldown und Pack-Transient loeschen und neu holen.
 *
 * @return WP_REST_Response
 */
function wi_agent_rest_prompt_retry() {
	if ( function_exists( 'wi_agent_chat_clear_prompt_pack_cache' ) ) {
		wi_agent_chat_clear_prompt_pack_cache();
	}
	$online = function_exists( 'wi_agent_chat_prompt_offline' ) ? ! wi_agent_chat_prompt_offline() : true;
	return new WP_REST_Response( array( 'ok' => true, 'online' => $online ), 200 );
}

/**
 * Build the readiness-task list for the facts panel from existing preflight checks.
 *
 * Everything is guarded with function_exists so this stays safe if a preflight helper is not
 * loaded on this request — it simply returns no tasks. Only non-green items become tasks.
 *
 * @param WP_REST_Request $request Request (optional `webinar_id`).
 * @return WP_REST_Response
 */
/**
 * Opening chat message for a readiness task. The host clicks a task and lands in a
 * conversation that starts with the CONSEQUENCE, then the first real question -
 * never a technical checklist item.
 *
 * @param string $key   Preflight item key.
 * @param string $label Human label as shown on the card.
 * @return string Chat message to send on click.
 */
function wi_agent_preflight_task_prompt( $key, $label ) {
	// Die Bestätigungsmail ist eine TEXT-Aufgabe, keine Zustell-Aufgabe: den Host durch die Mails
	// führen (Bestätigung + eingeschaltete Erinnerungen), eine nach der anderen. Betreff und Body
	// sind Pflicht, die Vorschau-Zeile ist optional und darf leer bleiben (Tobias 2026-09-14).
	if ( 'confirm_mail' === (string) $key ) {
		return __( 'Walk me through my emails: the confirmation first, then each reminder that is switched on, one at a time. For every email the subject and the body are required; the preview line is optional and may stay empty. Read what is stored, tell me in one line what is missing, then write the missing part with me.', 'webinar-ignition' );
	}
	$mail_keys = array( 'mail_send', 'mail_sendability', 'smtp_plugin', 'smtp_plugin_recommendation', 'mail_sender', 'sender', 'bounce', 'bounce_management', 'spam_score' );
	if ( in_array( (string) $key, $mail_keys, true ) ) {
		return __( 'Let\'s go through my email sending together. First tell me what is set up right now and whether that is the real setup or just something from testing - then ask me how many people I plan to invite, so we pick a way of sending that actually holds.', 'webinar-ignition' );
	}
	if ( 'node_health' === (string) $key ) {
		return __( 'Walk me through the realtime connection: what works without it, what does not, and what I should do.', 'webinar-ignition' );
	}
	/* translators: %s: readiness task label */
	return sprintf( __( 'Walk me through this one: %s. Tell me what it costs me if I leave it, then the first step.', 'webinar-ignition' ), $label );
}

function wi_agent_rest_preflight_tasks( $request ) {
	$webinar_id = 0;
	if ( is_object( $request ) && method_exists( $request, 'get_param' ) ) {
		$webinar_id = absint( $request->get_param( 'webinar_id' ) );
	}

	return rest_ensure_response( array(
		'ok'    => true,
		'tasks' => wi_agent_preflight_items( $webinar_id ),
	) );
}

/**
 * Reine, aufrufbare Preflight-Aufgabenliste einer Kampagne (Tobias 2026-09-15).
 *
 * Genau die Logik, die vorher inline im REST-Callback wi_agent_rest_preflight_tasks() stand —
 * dieselbe Liste, Reihenfolge, Prioritaeten und `red_only`-Regeln, dieselben function_exists-
 * Waechter. Nur der REST-Rahmen faellt weg, damit der Chat-Turn (Veroeffentlichungs-Gate,
 * wi_agent_chat_preflight_gate) dieselbe Liste ohne eine zweite, eigene Logik benutzen kann.
 * Alle roten Punkte tragen `critical` = true.
 *
 * @param int $webinar_id Ziel-Kampagne (0 = nur die globalen Einmal-Punkte).
 * @return array<int,array<string,mixed>> Aufgaben; leer, wenn alles gruen ist.
 */
function wi_agent_preflight_items( $webinar_id = 0 ) {
	$webinar_id = absint( $webinar_id );
	$tasks = array();

	/**
	 * @param array  $item      Preflight item.
	 * @param string $priority  high|medium|low.
	 * @param bool   $red_only  True for GLOBAL one-time settings (bounce handling, SMTP
	 *                          recommendation, cron, node, plugin version). Tobias 2026-07-26:
	 *                          "das sind einmalige generelle Einstellungen als Basis für jedes
	 *                          Webinar — bei 100% Preflight gibt es keinen Grund, etwas zu tun."
	 *                          A yellow recommendation there is not a step towards THIS webinar,
	 *                          so it only becomes a task when it actually breaks (red).
	 */
	$consider = function ( $item, $priority, $red_only = false ) use ( &$tasks ) {
		if ( ! is_array( $item ) ) {
			return;
		}
		$status = isset( $item['status'] ) ? (string) $item['status'] : 'green';
		if ( 'green' === $status || '' === $status ) {
			return;
		}
		if ( $red_only && 'red' !== $status ) {
			return;
		}
		$label = '';
		if ( ! empty( $item['action_label'] ) ) {
			$label = (string) $item['action_label'];
		} elseif ( ! empty( $item['message'] ) ) {
			$label = (string) $item['message'];
		}
		$label = trim( wp_strip_all_tags( $label ) );
		if ( '' === $label ) {
			return;
		}
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $label ) > 120 ) {
			$label = mb_substr( $label, 0, 117 ) . '…';
		} elseif ( ! function_exists( 'mb_strlen' ) && strlen( $label ) > 120 ) {
			// AR class, third occurrence: without mbstring this guard did nothing at all, so the
			// cap simply never applied and a task label of any length went into the model prompt.
			// wi_agent_safe_cut() applies the same 117 budget in BYTES and never splits a character.
			$label = wi_agent_safe_cut( $label, 117 ) . '…';
		}
		$key = isset( $item['key'] ) ? (string) $item['key'] : '';
		// C8: hand the real action link through instead of letting the chat model recall
		// (and sometimes misremember) a URL like the SureMail settings page in prose.
		$action_url = ! empty( $item['action_url'] ) ? esc_url_raw( (string) $item['action_url'] ) : '';
		$link_label = ! empty( $item['action_label'] ) ? trim( wp_strip_all_tags( (string) $item['action_label'] ) ) : '';
		$tasks[] = array(
			'key'        => $key,
			'label'      => $label,
			'priority'   => $priority,
			'kind'       => 'preflight',
			'critical'   => ( 'red' === $status ),
			'prompt'     => wi_agent_preflight_task_prompt( $key, $label ),
			'action_url' => $action_url,
			'link_label' => $link_label,
		);
	};

	// Email deliverability first — no mail = no attendees.
	if ( function_exists( 'wi_preflight_item_mail_sendability' ) ) {
		$consider( wi_preflight_item_mail_sendability(), 'high' );
	}
	if ( $webinar_id > 0 && function_exists( 'wi_preflight_item_spam_score' ) ) {
		$consider( wi_preflight_item_spam_score( $webinar_id ), 'high' );
	}
	if ( function_exists( 'wi_preflight_item_smtp_plugin_recommendation' ) ) {
		$consider( wi_preflight_item_smtp_plugin_recommendation(), 'high', true );
	}
	// A missing/invalid sender address silently kills deliverability just as hard
	// as a broken transport, so it belongs in the same high tier.
	if ( function_exists( 'wi_preflight_item_mail_sender' ) ) {
		$consider( wi_preflight_item_mail_sender(), 'high' );
	}
	if ( function_exists( 'wi_preflight_item_bounce_management' ) ) {
		$consider( wi_preflight_item_bounce_management(), 'medium', true );
	}
	// The confirmation mail is the first attendee touchpoint — no confirmation,
	// no trust, no attendance.
	if ( $webinar_id > 0 && function_exists( 'wi_preflight_item_confirmation_mail' ) ) {
		$wdata = null;
		if ( class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'webinarignition_get_webinar_data' ) ) {
			$wdata = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		}
		if ( is_object( $wdata ) ) {
			$consider( wi_preflight_item_confirmation_mail( $webinar_id, $wdata ), 'high' );
		}
	}
	// Realtime relay: CTA push and room opening depend on it.
	if ( function_exists( 'wi_preflight_item_node_health' ) ) {
		$consider( wi_preflight_item_node_health(), 'medium', true );
	}
	if ( function_exists( 'wi_preflight_item_plugin_version' ) ) {
		$consider( wi_preflight_item_plugin_version(), 'low', true );
	}
	// Cron is low priority (external cron is common and fine).
	if ( function_exists( 'wi_preflight_item_mail_cron' ) ) {
		$consider( wi_preflight_item_mail_cron(), 'low', true );
	}
	if ( function_exists( 'wi_preflight_item_mail_server_cron' ) ) {
		$consider( wi_preflight_item_mail_server_cron(), 'low', true );
	}

	// Additive Erweiterung (Tobias 2026-09-15): dieselbe Liste bleibt ohne Filter-Benutzer
	// byte-gleich. Der deterministische Harness des Veroeffentlichungs-Gates speist hierueber
	// rot/gruen-Fixtures ein, ohne echte Daten zu veraendern; ein Host/Plugin kann spaeter
	// eigene Bereitschafts-Punkte ergaenzen. Ein Filter, der kein Array liefert, kann weder
	// den REST-Callback noch das Gate brechen — dann gilt die unveraenderte Liste.
	$filtered = apply_filters( 'wi_agent_preflight_items', $tasks, $webinar_id );
	return is_array( $filtered ) ? $filtered : $tasks;
}

/**
 * Agent session history TTL (#A1262).
 *
 * @return int Seconds.
 */
function wi_agent_history_ttl_seconds() {
	return 30 * DAY_IN_SECONDS;
}

/**
 * User meta key for agent session history (#A1262).
 *
 * @return string
 */
function wi_agent_history_meta_key() {
	return 'wi_agent_session_history_v1';
}

/**
 * Max stored sessions per user (#A1262).
 *
 * @return int
 */
function wi_agent_history_max_count() {
	return 60;
}

/**
 * Prune expired sessions and cap count (#A1262).
 *
 * @param array<string,array<string,mixed>> $store Session store.
 * @return array<string,array<string,mixed>>
 */
function wi_agent_history_prune_store( $store ) {
	if ( ! is_array( $store ) ) {
		return array();
	}
	$cutoff = time() - wi_agent_history_ttl_seconds();
	$out    = array();
	foreach ( $store as $id => $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$saved_at = isset( $row['savedAt'] ) ? (int) $row['savedAt'] : 0;
		if ( $saved_at < 1 || $saved_at < $cutoff ) {
			continue;
		}
		$key = sanitize_key( (string) $id );
		if ( '' === $key ) {
			continue;
		}
		$out[ $key ] = $row;
	}
	uasort(
		$out,
		function ( $a, $b ) {
			return (int) ( $b['savedAt'] ?? 0 ) <=> (int) ( $a['savedAt'] ?? 0 );
		}
	);
	if ( count( $out ) > wi_agent_history_max_count() ) {
		// Kampagnen-/Mini-Threads (fe…/fea…) sind geschuetzt: sie zaehlen nicht gegen den Deckel
		// und werden nie verdrängt. Erst TTL (oben) gilt fuer alle gleich; hier werden nur die
		// uebrigen Zeilen bis zum Deckel aufgefuellt (die geschuetzten bleiben komplett).
		$protected = array();
		$rest      = array();
		foreach ( $out as $k => $v ) {
			if ( 0 === strpos( (string) $k, 'fe' ) ) {
				$protected[ $k ] = $v;
			} else {
				$rest[ $k ] = $v;
			}
		}
		$out = $protected + array_slice( $rest, 0, wi_agent_history_max_count(), true );
	}
	return $out;
}

/**
 * Load session history for current user (#A1262).
 *
 * @return array<string,array<string,mixed>>
 */
function wi_agent_history_get_store() {
	$uid = get_current_user_id();
	if ( $uid < 1 ) {
		return array();
	}
	$raw = get_user_meta( $uid, wi_agent_history_meta_key(), true );
	if ( ! is_array( $raw ) ) {
		return array();
	}
	return wi_agent_history_prune_store( $raw );
}

/**
 * Every saved session on this install, keyed by the user who created it (#A2141).
 *
 * Tobias 2026-08-13: two admins on the same WordPress worked on the same webinar and could not
 * see each other's sessions, because the store lives in the calling user's own user meta. Reading
 * is now install-wide for everyone who may open the Agent at all (same permission callback as
 * before, wi_agent_rest_permission()). Writing and deleting stay with the author.
 *
 * Pruning happens in memory only here — another user's meta is never written from this call.
 *
 * On a network, user meta is shared across all sites (`$wpdb->global_tables` = users, usermeta),
 * so this is also the one gate where rows from another site are dropped (#A2142). It is the right
 * place because nothing here is ever written back — filtering in wi_agent_history_get_store()
 * would delete the caller's rows from other sites on the next persist.
 *
 * @return array<int,array<string,array<string,mixed>>> User id => session store.
 */
function wi_agent_history_all_stores() {
	$key = wi_agent_history_meta_key();
	$ids = get_users(
		array(
			'meta_key'     => $key,
			'meta_compare' => 'EXISTS',
			'fields'       => 'ID',
		)
	);
	if ( empty( $ids ) ) {
		return array();
	}
	$ids = array_map( 'intval', $ids );
	// One query for all of them instead of one per user.
	update_meta_cache( 'user', $ids );
	$network = is_multisite();
	$blog_id = $network ? (int) get_current_blog_id() : 0;
	$me      = get_current_user_id();
	$out     = array();
	foreach ( $ids as $uid ) {
		$raw = get_user_meta( $uid, $key, true );
		if ( ! is_array( $raw ) ) {
			continue;
		}
		$store = wi_agent_history_prune_store( $raw );
		if ( $network ) {
			$is_own = ( (int) $uid === (int) $me );
			foreach ( $store as $sid => $srow ) {
				if ( ! wi_agent_history_row_belongs_here( $srow, $is_own, $blog_id ) ) {
					unset( $store[ $sid ] );
				}
			}
		}
		if ( ! empty( $store ) ) {
			$out[ $uid ] = $store;
		}
	}
	return $out;
}

/**
 * Whether one stored session row may be shown on the site handling this request (#A2142).
 *
 * Pure on purpose: the caller passes the site id, so this can be checked directly with given
 * arguments on a single-site install, where the filter itself never runs.
 *
 * Rows saved before #A2142 carry no site id. They stay visible to their own author — nobody
 * loses their history — and are hidden from everyone else.
 *
 * Scope, so the comment does not promise more than the code does: this separates the *read* path
 * through wi_agent_history_all_stores(). It does not make the feature site-tight on its own — the
 * running session id lives in the browser without a site id, so a session started on one site can
 * still be carried on from another one.
 *
 * @param array<string,mixed> $row     Stored session row.
 * @param bool                $is_own  Whether the row sits in the calling user's own store.
 * @param int                 $blog_id Site id handling this request.
 * @return bool
 */
function wi_agent_history_row_belongs_here( $row, $is_own, $blog_id ) {
	if ( ! is_array( $row ) ) {
		return false;
	}
	$row_blog = isset( $row['blogId'] ) ? (int) $row['blogId'] : 0;
	if ( $row_blog < 1 ) {
		return (bool) $is_own;
	}
	return ( $row_blog === (int) $blog_id );
}

/**
 * Whether a session id belongs to a different user's store (#A2141).
 *
 * @param string $id Session id.
 * @return bool
 */
function wi_agent_history_id_owned_elsewhere( $id ) {
	if ( '' === (string) $id ) {
		return false;
	}
	$me = get_current_user_id();
	foreach ( wi_agent_history_all_stores() as $uid => $store ) {
		if ( (int) $uid !== (int) $me && isset( $store[ $id ] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Display name shown next to a session another user created (#A2141).
 *
 * @param int $uid User id.
 * @return string
 */
function wi_agent_history_author_name( $uid ) {
	$user = get_userdata( (int) $uid );
	if ( ! $user ) {
		return __( 'Unknown user', 'webinar-ignition' );
	}
	$name = trim( (string) $user->display_name );
	return '' !== $name ? $name : (string) $user->user_login;
}

/**
 * Merged, newest-first summary of every session on this install (#A2141).
 *
 * @return array<int,array<string,mixed>>
 */
function wi_agent_history_site_summaries() {
	$list = array();
	foreach ( wi_agent_history_all_stores() as $uid => $store ) {
		foreach ( wi_agent_history_summaries( $store, $uid ) as $row ) {
			$list[] = $row;
		}
	}
	usort(
		$list,
		function ( $a, $b ) {
			return (int) ( $b['savedAt'] ?? 0 ) <=> (int) ( $a['savedAt'] ?? 0 );
		}
	);
	return $list;
}

/**
 * Delete one saved session (#A1275). Tobias wants to tidy up the history list itself
 * instead of waiting 30 days for the prune. Own sessions only: the list shows everyone's
 * sessions since #A2141, but the trash can only reach the rows we created ourselves.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function wi_agent_rest_sessions_delete( $request ) {
	$id    = (string) $request->get_param( 'id' );
	$store = wi_agent_history_get_store();
	if ( '' === $id || ! isset( $store[ $id ] ) ) {
		return rest_ensure_response(
			array(
				'ok'       => false,
				'error'    => wi_agent_history_id_owned_elsewhere( $id ) ? 'not_yours' : 'not_found',
				'sessions' => wi_agent_history_site_summaries(),
			)
		);
	}
	unset( $store[ $id ] );
	wi_agent_history_persist_store( $store );
	return rest_ensure_response(
		array(
			'ok'       => true,
			'deleted'  => $id,
			'sessions' => wi_agent_history_site_summaries(),
		)
	);
}

/**
 * The caller's own rows that were created on another site (#A2142).
 *
 * Counterpart to the read filter, and safe in the other direction: nothing gets dropped when the
 * result is written back, something is deliberately kept. Rows without a site id count as this
 * site's and are cleared as before.
 *
 * Pure on purpose, like wi_agent_history_row_belongs_here(): checkable with given arguments on a
 * single-site install, where this never runs.
 *
 * @param array<string,array<string,mixed>> $store   The caller's own, unfiltered store.
 * @param int                               $blog_id Site id handling this request.
 * @return array<string,array<string,mixed>>
 */
function wi_agent_history_keep_other_sites( $store, $blog_id ) {
	if ( ! is_array( $store ) ) {
		return array();
	}
	$keep = array();
	foreach ( $store as $id => $row ) {
		if ( ! wi_agent_history_row_belongs_here( $row, true, $blog_id ) ) {
			$keep[ $id ] = $row;
		}
	}
	return $keep;
}

/**
 * Delete every saved session for the current user (#A1275). Only our own — sessions other
 * users started stay in the list (#A2141).
 *
 * On a network it clears only what the list actually showed, which since #A2142 is this site
 * (#A2142). Otherwise someone who sees two sessions on site B would silently lose eighteen more
 * on site A, with no way back.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function wi_agent_rest_sessions_clear( $request ) {
	unset( $request );
	// Single install: everything belongs here, so everything goes — stated outright rather than
	// left to fall out of the filter by accident.
	$store = is_multisite()
		? wi_agent_history_keep_other_sites( wi_agent_history_get_store(), (int) get_current_blog_id() )
		: array();
	wi_agent_history_persist_store( $store );
	return rest_ensure_response(
		array(
			'ok'       => true,
			'cleared'  => true,
			'sessions' => wi_agent_history_site_summaries(),
		)
	);
}

/**
 * Persist session history for current user (#A1262).
 *
 * @param array<string,array<string,mixed>> $store Session store.
 * @return bool
 */
function wi_agent_history_persist_store( $store ) {
	$uid = get_current_user_id();
	if ( $uid < 1 ) {
		return false;
	}
	$store = wi_agent_history_prune_store( $store );
	update_user_meta( $uid, wi_agent_history_meta_key(), $store );
	return true;
}

/**
 * Derive a short list title from saved session data (#A1262).
 *
 * @param array<string,mixed> $session Session blob.
 * @return string
 */
function wi_agent_history_derive_title( $session ) {
	if ( ! is_array( $session ) ) {
		return __( 'Agent session', 'webinar-ignition' );
	}
	if ( ! empty( $session['sessionDraft']['title'] ) ) {
		$title = sanitize_text_field( (string) $session['sessionDraft']['title'] );
		if ( '' !== $title ) {
			return $title;
		}
	}
	if ( ! empty( $session['thread'] ) && is_array( $session['thread'] ) ) {
		foreach ( $session['thread'] as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['kind'] ) || 'chat' !== $entry['kind'] ) {
				continue;
			}
			if ( empty( $entry['role'] ) || 'user' !== $entry['role'] ) {
				continue;
			}
			$text = isset( $entry['text'] ) ? wp_strip_all_tags( (string) $entry['text'] ) : '';
			$text = trim( preg_replace( '/\s+/', ' ', $text ) );
			if ( '' !== $text ) {
				if ( function_exists( 'mb_strlen' ) && mb_strlen( $text, 'UTF-8' ) > 72 ) {
					return rtrim( mb_substr( $text, 0, 71, 'UTF-8' ) ) . '…';
				}
				// AR, remaining occurrence: this no-mbstring fallback cut BYTES, so a cut landing
				// inside ä/ö/ü/ß left invalid UTF-8 — and the damage shows up one step later, not
				// here: the title goes into user meta and out through the REST list as JSON.
				// Measured on staging 2026-07-31 with the host sentence "…über…" cut at byte 71:
				// json_encode() returned false ("Malformed UTF-8") and a /u pattern returned NULL,
				// i.e. the whole response fails or the title silently becomes nothing.
				// wi_agent_safe_cut() keeps the same BYTE budget and never splits a character.
				if ( strlen( $text ) > 72 ) {
					return rtrim( wi_agent_safe_cut( $text, 71 ) ) . '…';
				}
				return $text;
			}
		}
	}
	if ( ! empty( $session['intent'] ) ) {
		$intent = trim( wp_strip_all_tags( (string) $session['intent'] ) );
		if ( '' !== $intent ) {
			if ( function_exists( 'mb_strlen' ) && mb_strlen( $intent, 'UTF-8' ) > 72 ) {
				return rtrim( mb_substr( $intent, 0, 71, 'UTF-8' ) ) . '…';
			}
			// AR, same fallback one branch down — same byte cut, same silent loss.
			if ( strlen( $intent ) > 72 ) {
				return rtrim( wi_agent_safe_cut( $intent, 71 ) ) . '…';
			}
			return $intent;
		}
	}
	return __( 'Agent session', 'webinar-ignition' );
}

/**
 * Build summary rows for session list UI (#A1262).
 *
 * `authorName` is empty for your own sessions and carries the display name for everyone else's
 * (#A2141). `canDelete` is true only for your own rows — deleting stays with the author.
 *
 * @param array<string,array<string,mixed>> $store Session store.
 * @param int                               $uid   Owner of that store. 0 = current user.
 * @return array<int,array<string,mixed>>
 */
function wi_agent_history_summaries( $store, $uid = 0 ) {
	$me      = get_current_user_id();
	$owner   = (int) $uid > 0 ? (int) $uid : $me;
	$is_mine = ( $owner === $me );
	$author  = $is_mine ? '' : wi_agent_history_author_name( $owner );
	$list    = array();
	foreach ( $store as $id => $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$list[] = array(
			'id'         => (string) $id,
			'title'      => ! empty( $row['title'] ) ? (string) $row['title'] : wi_agent_history_derive_title( isset( $row['data'] ) ? $row['data'] : array() ),
			'savedAt'    => isset( $row['savedAt'] ) ? (int) $row['savedAt'] : 0,
			'targetId'   => isset( $row['targetId'] ) ? sanitize_text_field( (string) $row['targetId'] ) : '',
			'authorName' => $author,
			'canDelete'  => $is_mine,
		);
	}
	return $list;
}

/**
 * REST: list saved agent sessions (#A1262).
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function wi_agent_rest_sessions_list( $request ) {
	unset( $request );
	// Persist only our own store, so the 30-day prune keeps running for the caller.
	// The list itself covers everyone on this install (#A2141).
	wi_agent_history_persist_store( wi_agent_history_get_store() );
	return rest_ensure_response(
		array(
			'ok'       => true,
			'sessions' => wi_agent_history_site_summaries(),
			'ttlDays'  => 30,
		)
	);
}

/**
 * REST: load one saved agent session (#A1262).
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function wi_agent_rest_sessions_get( $request ) {
	$id = sanitize_key( (string) $request['id'] );
	if ( '' === $id ) {
		return new WP_Error( 'wi_agent_session_invalid', __( 'Invalid session id.', 'webinar-ignition' ), array( 'status' => 400 ) );
	}
	$store = wi_agent_history_get_store();
	$row   = isset( $store[ $id ] ) && is_array( $store[ $id ] ) ? $store[ $id ] : null;
	if ( ! $row ) {
		// Not ours — a session another admin on this install started may be opened and
		// carried on (#A2141). Mini-Agent-Zeilen (fea…) sind pro Admin privat: fuer sie gibt es
		// keinen Fallback auf fremde User-Stores, sonst sieht der Mini den Verlauf eines anderen.
		if ( 0 !== strpos( $id, 'fea' ) ) {
			foreach ( wi_agent_history_all_stores() as $other ) {
				if ( isset( $other[ $id ] ) && is_array( $other[ $id ] ) ) {
					$row = $other[ $id ];
					break;
				}
			}
		}
	}
	if ( ! $row || empty( $row['data'] ) || ! is_array( $row['data'] ) ) {
		// No history yet is a normal first-load state, not an error. The frontend edit agent
		// (wi-frontend-edit-agent.js) loads /agent/sessions/<id> on every participant surface
		// before any history exists; answering 404 there logs a red "Not Found" into the host's
		// browser console on the registration page. Return 200 with an explicit `found:false`
		// so the client can start empty without a spurious error entry.
		return rest_ensure_response(
			array(
				'ok'      => true,
				'id'      => $id,
				'found'   => false,
				'session' => array(),
			)
		);
	}
	return rest_ensure_response(
		array(
			'ok'      => true,
			'id'      => $id,
			'found'   => true,
			'title'   => ! empty( $row['title'] ) ? (string) $row['title'] : wi_agent_history_derive_title( $row['data'] ),
			'savedAt' => isset( $row['savedAt'] ) ? (int) $row['savedAt'] : 0,
			'session' => $row['data'],
		)
	);
}

/**
 * REST: save agent session snapshot (#A1262).
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function wi_agent_rest_sessions_save( $request ) {
	$body = $request->get_json_params();
	if ( ! is_array( $body ) ) {
		$body = array();
	}
	$id = ! empty( $body['id'] ) ? sanitize_key( (string) $body['id'] ) : '';
	if ( '' === $id ) {
		$id = 's' . wp_generate_password( 12, false, false );
	}
	$session = isset( $body['session'] ) && is_array( $body['session'] ) ? $body['session'] : null;
	if ( ! $session || empty( $session['v'] ) ) {
		return new WP_Error( 'wi_agent_session_invalid', __( 'Invalid session payload.', 'webinar-ignition' ), array( 'status' => 400 ) );
	}
	$encoded = wp_json_encode( $session );
	if ( ! is_string( $encoded ) || strlen( $encoded ) > 512000 ) {
		return new WP_Error( 'wi_agent_session_too_large', __( 'Session is too large to save.', 'webinar-ignition' ), array( 'status' => 413 ) );
	}
	$store = wi_agent_history_get_store();
	// Carrying on someone else's session forks it into our own store under a fresh id (#A2141):
	// their row stays theirs, ours carries our name, and neither of us can delete the other's.
	// The client adopts the returned id, so the next autosave lands on the fork.
	if ( ! isset( $store[ $id ] ) && wi_agent_history_id_owned_elsewhere( $id ) ) {
		$id = 's' . wp_generate_password( 12, false, false );
	}
	$store[ $id ]  = array(
		'savedAt'  => time(),
		'title'    => wi_agent_history_derive_title( $session ),
		'targetId' => isset( $session['targetId'] ) ? sanitize_text_field( (string) $session['targetId'] ) : '',
		// Which site this session was worked on. User meta is network-wide, so without this a
		// session started on site 1 would show up for admins on site 2 (#A2142).
		'blogId'   => (int) get_current_blog_id(),
		'data'     => $session,
	);
	wi_agent_history_persist_store( $store );
	return rest_ensure_response(
		array(
			'ok'      => true,
			'id'      => $id,
			'title'   => $store[ $id ]['title'],
			'savedAt' => (int) $store[ $id ]['savedAt'],
		)
	);
}

/**
 * @return WP_REST_Response
 */
function wi_agent_rest_tools() {
	// #internal-door (Tobias 2026-09-13): this list used to carry the internal orchestrator tools
	// (wi_preview_plan / wi_apply_plan / wi_quick_create / wi_agent_pending_texts) although every
	// other surface hides them. They stay CALLABLE here (the Mini-Agent build path uses them via
	// /invoke), but they are not advertised. Same filter MCP, Abilities and the chat catalog apply.
	$tools = array_values(
		array_filter(
			WI_Capability_Kernel::list_tools(),
			static function ( $tool ) {
				return ! isset( $tool['surface'] ) || 'internal' !== (string) $tool['surface'];
			}
		)
	);
	return rest_ensure_response(
		array(
			'tools'          => $tools,
			'kernel_version' => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '',
			'is_plus'             => function_exists( 'wi_ai_is_plus_copy_tier' ) ? wi_ai_is_plus_copy_tier() : false,
			'is_plus_vip'         => function_exists( 'wi_ai_is_plus_vip_tier' ) ? wi_ai_is_plus_vip_tier() : false,
			'premium_code_active' => function_exists( 'wi_freemius_premium_code_state' ) ? ( 'active' === wi_freemius_premium_code_state() ) : true,
		)
	);
}

function wi_agent_rest_list( $request ) {
	$limit = (int) $request->get_param( 'limit' );
	$args  = array( 'limit' => $limit ? $limit : 50 );
	// #HC-Import-Dropdown (2026-09-17): the kernel tool grew a `search` arg (id or title
	// substring) so the list stays findable with hundreds of campaigns. The REST door hands the
	// same value through — one funnel, the same filter, instead of a second behaviour here.
	$search = $request->get_param( 'search' );
	if ( null !== $search && '' !== trim( (string) $search ) ) {
		$args['search'] = (string) $search;
	}
	// Same door for the paging step (offset) — see the JS fallback in assets/wi-agent-admin.js.
	$offset = $request->get_param( 'offset' );
	if ( null !== $offset && '' !== (string) $offset ) {
		$args['offset'] = absint( $offset );
	}
	return rest_ensure_response( WI_Capability_Kernel::invoke( 'wi_list_webinars', $args ) );
}

function wi_agent_rest_get( $request ) {
	$id = absint( $request['id'] );
	return rest_ensure_response( WI_Capability_Kernel::invoke( 'wi_get_webinar', array( 'id' => $id ) ) );
}

/**
 * B1 — the same allowlisted facts + publish state the chat turn already merges in
 * (`wi_agent_facts_from_campaign()`), exposed as a small GET so the JS can fill the right
 * panel the moment the host picks an existing campaign, not only after the first message.
 *
 * Publish state mirrors the exact rule the webinar dashboard list uses: only an explicit
 * `webinar_status === 'draft'` counts as a draft; everything else is "published" (see
 * `UI/webinars-list.php`). #Regel4: the panel must never say "Draft saved" for a campaign the
 * dashboard already calls Published.
 *
 * @param WP_REST_Request $request Request with `id` route param.
 * @return WP_REST_Response|WP_Error
 */
function wi_agent_rest_campaign_facts( $request ) {
	$id = absint( $request['id'] );
	if ( $id < 1 ) {
		return new WP_Error( 'wi_agent_campaign_invalid', __( 'Invalid webinar id.', 'webinar-ignition' ), array( 'status' => 400 ) );
	}
	if ( ! function_exists( 'wi_agent_facts_from_campaign' ) || ! class_exists( 'WebinarignitionManager' ) || ! method_exists( 'WebinarignitionManager', 'webinarignition_get_webinar_data' ) ) {
		return new WP_Error( 'wi_agent_campaign_unavailable', __( 'Could not read this campaign.', 'webinar-ignition' ), array( 'status' => 500 ) );
	}
	$d = WebinarignitionManager::webinarignition_get_webinar_data( $id );
	if ( ! is_object( $d ) ) {
		return new WP_Error( 'wi_agent_campaign_not_found', __( 'This webinar was not found.', 'webinar-ignition' ), array( 'status' => 404 ) );
	}
	$facts     = wi_agent_facts_from_campaign( $id );
	// #turn-budget (Prüfer 2026-10-05): wi_agent_facts_from_campaign deckelt facts.approved_texts
	// fuer den TURN. Die Seitenleiste ist ein reiner Lese-Aufruf ohne Turn-Kosten und soll den
	// VOLLEN Text zeigen (sonst kopiert der Host Gekuerztes). Darum hier die volle Fassung.
	if ( function_exists( 'wi_approved_texts_for_facts' ) ) {
		$wi_full_approved = wi_approved_texts_for_facts( $id );
		if ( ! empty( $wi_full_approved['title'] ) || ! empty( $wi_full_approved['registration'] ) || ! empty( $wi_full_approved['mails'] ) ) {
			$facts['approved_texts'] = $wi_full_approved;
		}
	}
	$published = empty( $d->webinar_status ) || 'draft' !== (string) $d->webinar_status;
	// #E-013 Teil 1 (2026-07-29): same ground truth the chat turn hands the model
	// (wi_agent_target_campaign_state — time/timezone/duration_minutes/…), so the panel already
	// shows the real stored values the moment an existing campaign is opened, not only after the
	// host repeats them in a message.
	$target_campaign = function_exists( 'wi_agent_target_campaign_state' ) ? wi_agent_target_campaign_state( $id ) : null;
	return rest_ensure_response(
		array(
			'ok'              => true,
			'facts'           => $facts,
			'published'       => $published,
			'target_campaign' => $target_campaign,
		)
	);
}

function wi_agent_rest_consent( $request ) {
	$accept = filter_var( $request->get_param( 'accept' ), FILTER_VALIDATE_BOOLEAN );
	wi_agent_learn_consent_set( (bool) $accept );
	return rest_ensure_response(
		array(
			'ok'      => true,
			'consent' => (bool) $accept,
			'at'      => $accept ? (int) get_user_meta( get_current_user_id(), wi_agent_learn_consent_meta_key(), true ) : 0,
		)
	);
}

function wi_agent_rest_plan( $request ) {
	$gate = wi_agent_require_learn_consent();
	if ( is_wp_error( $gate ) ) {
		return $gate;
	}
	$intent = (string) $request->get_param( 'intent' );
	$session = $request->get_param( 'session' );
	if ( ! is_array( $session ) ) {
		$session = array();
	}
	$result = WI_Capability_Kernel::preview_plan( $intent, $session );
	$tools  = array();
	if ( ! empty( $result['ok'] ) && ! empty( $result['data']['steps'] ) && is_array( $result['data']['steps'] ) ) {
		foreach ( $result['data']['steps'] as $step ) {
			if ( ! empty( $step['tool'] ) ) {
				$tools[] = (string) $step['tool'];
			}
		}
	}
	$plan_payload = array(
		'intent'            => $intent,
		'tools'             => $tools,
		'plan_steps'        => ( ! empty( $result['data']['steps'] ) && is_array( $result['data']['steps'] ) ) ? $result['data']['steps'] : array(),
		'plan_ok'           => ! empty( $result['ok'] ),
		'summary'           => ! empty( $result['ok'] ) ? 'plan_ok' : 'plan_error',
		// #A1342: hand over the raw reason — wi_agent_learn_emit() slugs it. Sanitising here
		// first glued the sentence into one word ("describewhatyouwanttodo", measured).
		'error_code'        => empty( $result['ok'] ) && ! empty( $result['error'] ) ? (string) $result['error'] : '',
		'funnel_stage'      => 'planned',
		'clarifying_count'  => ( ! empty( $result['data']['clarifying_questions'] ) && is_array( $result['data']['clarifying_questions'] ) ) ? count( $result['data']['clarifying_questions'] ) : 0,
	);
	// E-003 continuation: a plan that could not be drafted has no steps to read the subject from, so
	// the session the caller posted is the only context there is. It carries its own two key names
	// (webinar_id / draft_title, see buildPlanSessionPayload() in assets/wi-agent-admin.js), which
	// are translated here into the error-report vocabulary rather than passed through blindly.
	if ( empty( $result['ok'] ) && function_exists( 'wi_agent_learn_attach_error_context' ) ) {
		$plan_facts = array();
		if ( ! empty( $session['webinar_id'] ) ) {
			$plan_facts['existing_webinar_id'] = absint( $session['webinar_id'] );
		}
		if ( ! empty( $session['draft_title'] ) && is_scalar( $session['draft_title'] ) ) {
			$plan_facts['title'] = (string) $session['draft_title'];
		}
		$plan_payload = wi_agent_learn_attach_error_context( $plan_payload, $plan_facts );
	}
	wi_agent_learn_emit( 'agent_plan', $plan_payload );
	return rest_ensure_response( $result );
}

function wi_agent_rest_apply( $request ) {
	$gate = wi_agent_require_learn_consent();
	if ( is_wp_error( $gate ) ) {
		return $gate;
	}
	$plan    = $request->get_param( 'plan' );
	$confirm = filter_var( $request->get_param( 'confirm' ), FILTER_VALIDATE_BOOLEAN );
	$result  = WI_Capability_Kernel::apply_plan( $plan, $confirm );
	wi_agent_learn_emit_apply_funnel( is_array( $plan ) ? $plan : array(), is_array( $result ) ? $result : array() );
	wi_agent_log_build_apply( is_array( $plan ) ? $plan : array(), is_array( $result ) ? $result : array(), (bool) $confirm );
	return rest_ensure_response( $result );
}

/**
 * Local log: did the build ACTUALLY apply, and which fields/steps (#A1301).
 *
 * Shared by the apply route (panel button) and the invoke route (build from the
 * conversation) so a "it built nothing" report can be looked up either way (#A1302).
 *
 * @param array<string,mixed> $plan    Plan blob.
 * @param array<string,mixed> $result  Apply result from kernel.
 * @param bool                $confirm Whether confirm was set.
 */
function wi_agent_log_build_apply( $plan, $result, $confirm ) {
	$res_arr = is_array( $result ) ? $result : array();
	// E-144: a build that stopped to ask for the presenter's name did not fail — it asked. The
	// three sister emitters (apply funnel, invoke, MCP) already read it that way since E-095; this
	// one still filed the question sentence as the build's error, so the local log showed a halt as
	// a broken build. Same helper, same wording, so all four senders speak one language.
	$held_for_texts     = wi_agent_learn_held_for_texts_approval( $res_arr );
	$held_for_build_pending = wi_agent_learn_held_for_build_pending( $res_arr );
	$held_for_host_name = wi_agent_learn_held_for_host_name( $res_arr ) || $held_for_texts || $held_for_build_pending;
	$changed = array();
	if ( ! empty( $res_arr['data']['results'] ) && is_array( $res_arr['data']['results'] ) ) {
		foreach ( $res_arr['data']['results'] as $step_res ) {
			if ( ! is_array( $step_res ) ) {
				continue;
			}
			$tool = isset( $step_res['tool'] ) ? sanitize_key( (string) $step_res['tool'] ) : '';
			// apply_plan() stores every step as { tool, result: { ok, data … } }. Reading ok/data one
			// level too high made EVERY successful step show up as "ok: false, changed: []" — measured
			// 2026-07-29 on a build that really did create campaign 236 (#A1303). Flat shape still
			// supported so older callers keep working.
			$step_out = ( isset( $step_res['result'] ) && is_array( $step_res['result'] ) ) ? $step_res['result'] : $step_res;
			$ch       = array();
			// #verifikation/B5: the write tools carry their real changed-list under different keys —
			// improve writes 'improved', configure 'configured', update_settings 'updated' (plus a
			// shared 'unchanged' flag). Reading only 'changed' made the build_apply log report
			// changed:[] even when the campaign really was updated (the Root Cause measuring gap).
			// Read all of them so the log shows real changes AND real no-ops.
			foreach ( array( 'improved', 'configured', 'updated', 'changed', 'fields', 'applied' ) as $ck ) {
				if ( ! empty( $step_out['data'][ $ck ] ) && is_array( $step_out['data'][ $ck ] ) ) {
					$ch = array_merge( $ch, array_map( 'strval', $step_out['data'][ $ck ] ) );
				}
			}
			// A step that reports unchanged=true is a genuine no-op (the campaign already held the
			// values) — visible in the log as changed:[] + unchanged:true instead of a silent gap.
			$step_unchanged = ( isset( $step_out['data']['unchanged'] ) && ! empty( $step_out['data']['unchanged'] ) );
			// E-144: only the step that ASKED loses its error text — a build can hold for the name
			// and still carry a real failure on another step, and that one has to stay readable.
			$step_held = ( isset( $step_out['code'] ) && 'host_name_required' === (string) $step_out['code'] );
			$changed[] = array(
				'tool'      => $tool,
				'ok'        => ! empty( $step_out['ok'] ),
				'changed'   => array_slice( array_values( array_unique( $ch ) ), 0, 25 ),
				'unchanged' => $step_unchanged,
				'error'     => ( ! $step_held && isset( $step_out['error'] ) ) ? sanitize_text_field( (string) $step_out['error'] ) : '',
			);
		}
	}
	$log_payload = array(
		'intent'      => ( is_array( $plan ) && ! empty( $plan['intent'] ) ) ? wi_agent_learn_scrub_contact_data( (string) $plan['intent'], 1200 ) : '',
		'confirm'     => (bool) $confirm,
		'applied'     => ! empty( $res_arr['ok'] ),
		'webinar_id'  => ! empty( $res_arr['data']['created_id'] ) ? (int) $res_arr['data']['created_id'] : ( ! empty( $res_arr['data']['webinar_id'] ) ? (int) $res_arr['data']['webinar_id'] : 0 ),
		'steps'       => array_slice( $changed, 0, 15 ),
		'error'       => empty( $res_arr['ok'] ) && ! $held_for_host_name && ! empty( $res_arr['error'] ) ? sanitize_text_field( (string) $res_arr['error'] ) : '',
	);
	// Only set on a halt, so ordinary builds do not grow an empty field (same contract the funnel
	// emitter keeps for error_code).
	if ( $held_for_host_name ) {
		$log_payload['summary'] = $held_for_build_pending ? 'build_pending' : ( $held_for_texts ? 'held_for_texts_approval' : 'held_for_host_name' );
	}
	wi_agent_turn_log_add( 'build_apply', $log_payload );
}

function wi_agent_rest_invoke( $request ) {
	$gate = wi_agent_require_learn_consent();
	if ( is_wp_error( $gate ) ) {
		return $gate;
	}
	$tool = (string) $request->get_param( 'tool' );
	$args = $request->get_param( 'args' );
	if ( ! is_array( $args ) ) {
		$args = array();
	}
	// KEIN BAU OHNE JA (Tobias 2026-08-13): this endpoint is the plugin's own assistant, the one
	// surface that can put the generated texts in front of the host and take his yes. Armed here
	// rather than inside the kernel so it stays visible which caller collects the yes and which does
	// not — the MCP adapter goes through its own route and is deliberately left as it is.
	WI_Capability_Kernel::set_require_text_approval( true );
	// #A-async (2026-09-06): this endpoint is the plugin's own assistant — the one surface whose
	// client polls with build_key. Arm the Action-Scheduler long job here so the create step can
	// answer build_pending instead of dying on slow hosts; MCP and foreign clients stay synchronous.
	WI_Capability_Kernel::set_async_build( true );
	$result = WI_Capability_Kernel::invoke( $tool, $args );
	WI_Capability_Kernel::set_async_build( false );
	WI_Capability_Kernel::set_require_text_approval( false );
	// #A1302 (0z2): a build started from the conversation is the path real hosts take. It used to
	// report only the tool name, so "it built nothing" left nothing to look up. Report the same
	// fields as the panel button here — same helpers, no new structure.
	$build_plan   = array();
	$build_result = array();
	if ( 'wi_apply_plan' === $tool ) {
		$build_plan   = ( isset( $args['plan'] ) && is_array( $args['plan'] ) ) ? $args['plan'] : array();
		$build_result = is_array( $result ) ? $result : array();
	} elseif ( 'wi_quick_create' === $tool ) {
		$build_plan = ( isset( $result['data']['preview']['data'] ) && is_array( $result['data']['preview']['data'] ) ) ? $result['data']['preview']['data'] : array();
		if ( empty( $build_plan['intent'] ) && isset( $args['intent'] ) ) {
			$build_plan['intent'] = (string) $args['intent'];
		}
		$build_result = ( isset( $result['data']['apply'] ) && is_array( $result['data']['apply'] ) ) ? $result['data']['apply'] : ( is_array( $result ) ? $result : array() );
	}
	$created_id = ! empty( $build_result['data']['created_id'] ) ? (int) $build_result['data']['created_id'] : 0;
	$is_build   = ( 'wi_apply_plan' === $tool || 'wi_quick_create' === $tool );
	// U: a double-click resubmits the identical create step; the server-side dedupe reuses the
	// webinar it just built and reports the SAME id (maybe_reuse_recent_create(), reused => true).
	// Counting that as 'webinar_draft' again turned one webinar into two in every figure that reads
	// this funnel — the host built once. Reported as its own stage so a reuse stays visible without
	// being counted as a second create.
	$create_reused = wi_agent_build_create_was_reused( $build_result );
	// E-095: same reading as the plan emitter — a call that only asked for the presenter's name is
	// not a failed tool call. This is the route the conversation itself builds through, so it is
	// where the halt showed up most often.
	$invoke_texts_held = wi_agent_learn_held_for_texts_approval( $result );
	$invoke_build_pending = wi_agent_learn_held_for_build_pending( $result );
	$invoke_held = wi_agent_learn_held_for_host_name( $result ) || $invoke_texts_held || $invoke_build_pending;
	$invoke_payload = array(
		'tools'        => array( $tool ),
		'summary'      => ! empty( $result['ok'] ) ? 'invoke_ok' : ( $invoke_build_pending ? 'build_pending' : ( $invoke_texts_held ? 'held_for_texts_approval' : ( $invoke_held ? 'held_for_host_name' : 'invoke_error' ) ) ),
		'invoke_ok'    => ! empty( $result['ok'] ),
		'created_id'   => $create_reused ? 0 : $created_id,
		'campaign_id'  => $created_id,
		'funnel_stage' => $is_build ? ( $create_reused ? 'webinar_reused' : ( $created_id > 0 ? 'webinar_draft' : 'apply_only' ) ) : 'tool_call',
		// #A1342: same as the plan emitter — raw reason in, slug out, so it stays readable.
		// #A1343: a thrown step names itself in debug_reason; 'error' is the friendly sentence.
		'error_code'   => $invoke_held ? '' : wi_agent_learn_reason_from_result( $result ),
	);
	// E-003 continuation: this is the route the conversation itself builds through, so it is the
	// route most host failures arrive on. The subject comes from the plan when there is one, and
	// otherwise from the tool's own arguments — a failed wi_improve_webinar names its campaign there.
	if ( empty( $result['ok'] ) && ! $invoke_held && function_exists( 'wi_agent_learn_attach_error_context' ) ) {
		$invoke_facts = wi_agent_error_report_facts_from_plan( $build_plan );
		if ( empty( $invoke_facts ) ) {
			$invoke_facts = wi_agent_error_report_facts_from_plan( array( 'steps' => array( array( 'args' => $args ) ) ) );
		}
		$invoke_payload = wi_agent_learn_attach_error_context( $invoke_payload, $invoke_facts );
	}
	wi_agent_learn_emit( 'agent_invoke', $invoke_payload );
	if ( $is_build ) {
		wi_agent_learn_emit_apply_funnel( $build_plan, $build_result );
		wi_agent_log_build_apply( $build_plan, $build_result, true );
	}
	return rest_ensure_response( $result );
}

/* --------------------------------------------------------------------- *
 * Admin page.
 * --------------------------------------------------------------------- */

/**
 * Register the "AI Agent" submenu under WebinarIgnition.
 *
 * NOT staging only, and not licence-gated — this said "(staging only)" until #A1353, which was
 * true when the page was born and wrong ever since wi_agent_is_enabled() started returning true
 * for every install. It matters because it is the first thing anyone reads when asking "why do
 * customers never use the assistant?" — and it sends them off after a gate that does not exist.
 * Measured 2026-07-30: enabled on staging, capability 'manage_options' is the only requirement.
 * The real wall is the learning notice (wi_agent_require_learn_consent) — 403 until accepted.
 */
function wi_agent_admin_menu() {
	if ( ! wi_agent_is_enabled() ) {
		return;
	}
	// #Create-Seite = KI-Agent (Tobias 2026-09-08): Dieser Eintrag IST der Menüpunkt
	// "Create Webinar". menu.php legt den klassischen Wizard-Link (dashboard&create) nur an,
	// solange der Agent deaktiviert ist — doppelte "Create"-Einträge sind dadurch ausgeschlossen.
	add_submenu_page(
		'webinarignition-dashboard',
		__('Create Webinar', 'webinar-ignition'),
		__('Create Webinar', 'webinar-ignition'),
		'manage_options',
		'webinarignition_agent',
		'wi_agent_admin_page'
	);
}
add_action( 'admin_menu', 'wi_agent_admin_menu', 20 );

/**
 * Put the "Create Webinar" row back while Freemius shows its activation screen (2026-11-07).
 *
 * WHY: Freemius hooks its menu work on `admin_menu` at WP_FS__LOWEST_PRIORITY (999999999,
 * vendor/freemius/config.php) and, while the site sits in the activation screen, replaces the
 * plugin menu with its own page. That path runs override_menu_item() ->
 * remove_menu_item() (vendor/freemius/includes/managers/class-fs-admin-menu-manager.php:742
 * and :659) -> remove_all_submenu_items(), which sets `$submenu['webinarignition-dashboard']`
 * to an empty array (:645). Our row is registered at priority 20 (wi_agent_admin_menu()
 * above), so it is gone before the screen is built.
 *
 * What breaks then is the parent resolution, not the page callback: remove_menu_item() only
 * strips the TOP-level hook, so the callback keeps its own hook. Which hook that is depends
 * on the parent: with no submenu row, get_admin_page_parent() returns nothing and
 * get_plugin_page_hookname() guesses `admin_page_webinarignition_agent`; with the row it finds
 * `$admin_page_hooks['webinarignition-dashboard']` = 'webinarignition' and builds
 * `webinarignition_page_webinarignition_agent`, the registered one. Only the second is in
 * $_registered_pages, so the first answer is the 403 "Sorry, you are not allowed to access
 * this page."
 *
 * So: re-add the row, last on admin_menu, and do NOT call add_submenu_page() again — the
 * callback is still on the hook and the page would be drawn twice. Same pattern as
 * wi_optin_remove_duplicate_freemius_account_menu() (inc/menu.php:292), which also runs at
 * PHP_INT_MAX to have the last word after Freemius.
 *
 * TWO ROWS, NOT ONE (Pruefer-Fund 07.11.2026): WordPress makes the first submenu row the
 * target of the top-level link (wp-admin/menu-header.php, `$submenu_items[0][2]`). With the
 * "Create Webinar" row as the only one, a click on "WebinarIgnition" would leave the
 * activation screen and land in the agent, which hides the connect path the host needs first.
 * So the parent's own row ("Webinars", the same label and slug inc/menu.php registers at
 * priority 10) goes back in front of it. The click on "WebinarIgnition" then keeps pointing at
 * admin.php?page=webinarignition-dashboard, the Freemius screen, exactly as before.
 *
 * Covers both activation cases, because both are the same screen: a site that is not
 * connected yet, and a premium build without a confirmed licence.
 *
 * @return void
 */
function wi_agent_restore_activation_menu_row() {
	if ( ! is_admin() || ! wi_agent_is_enabled() ) {
		return;
	}
	if ( ! function_exists( 'webinarignition_fs' ) ) {
		return;
	}
	$fs = webinarignition_fs();
	if ( ! is_object( $fs ) || ! method_exists( $fs, 'is_activation_mode' ) || ! $fs->is_activation_mode() ) {
		return;
	}
	global $submenu;
	$menu_slug = 'webinarignition-dashboard';
	$page_slug = 'webinarignition_agent';
	if ( ! isset( $submenu[ $menu_slug ] ) || ! is_array( $submenu[ $menu_slug ] ) ) {
		// Without the parent menu a row alone leads nowhere; that is a different failure.
		return;
	}
	foreach ( $submenu[ $menu_slug ] as $item ) {
		if ( isset( $item[2] ) && $page_slug === $item[2] ) {
			// Nothing to do when the row survived, i.e. Freemius did not clear the submenu.
			return;
		}
	}
	// [3] is the PAGE title, not the callback: add_submenu_page() builds
	// array( menu_title, capability, menu_slug, page_title ) and get_admin_page_title() reads
	// [3]. A callback name there lands in the browser tab. Both rows therefore repeat the
	// titles inc/menu.php and wi_agent_admin_menu() pass.
	if ( empty( $submenu[ $menu_slug ] ) ) {
		$submenu[ $menu_slug ][] = array(
			__( 'Webinars', 'webinar-ignition' ),
			'manage_options',
			$menu_slug,
			__( 'Webinars', 'webinar-ignition' ),
		);
	}
	$submenu[ $menu_slug ][] = array(
		__( 'Create Webinar', 'webinar-ignition' ),
		'manage_options',
		$page_slug,
		__( 'Create Webinar', 'webinar-ignition' ),
	);
}
add_action( 'admin_menu', 'wi_agent_restore_activation_menu_row', PHP_INT_MAX );

/**
 * Whether the current request is the Agent admin screen (#A1261).
 *
 * @return bool
 */
function wi_agent_is_admin_screen() {
	if ( ! is_admin() || ! wi_agent_is_enabled() ) {
		return false;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin screen id only.
	if ( ! isset( $_GET['page'] ) ) {
		return false;
	}
	return 'webinarignition_agent' === sanitize_key( wp_unslash( $_GET['page'] ) );
}

/**
 * Whether this Agent request runs chromeless inside the je-editor iframe (wi_embed=1).
 *
 * The host opens the big agent as tabAgent of the campaign editor (UI/app/tabAgent.php);
 * that tab embeds this page in an iframe with wi_embed=1. Every value except empty / '0'
 * / 'false' counts as embed, mirroring the loose boolean GET semantics used across WI.
 *
 * @return bool
 */
function wi_agent_is_embed() {
	if ( ! wi_agent_is_admin_screen() ) {
		return false;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- embed flag only.
	if ( ! isset( $_GET['wi_embed'] ) ) {
		return false;
	}
	$embed = sanitize_key( wp_unslash( (string) $_GET['wi_embed'] ) );
	return '' !== $embed && '0' !== $embed && 'false' !== $embed;
}

/**
 * Whether the "Manual create" link belongs in the Create-page header (Tobias 2026-09-15).
 *
 * Only a FRESH new build on the standalone Create page gets it. It is hidden when the host
 * arrives with handed-over content (`wi_handoff`, the Übergabe) or seeded to an existing
 * campaign (`wi_start`, e.g. the editor's second tab / the frontend agent) — because manual
 * create asks everything anew and does not change an existing webinar, so it would silently
 * discard what the host brought. The editor embed (`wi_embed=1`) never renders the header at
 * all. The remaining states (a target picked later in the chat, a restored session with a
 * draft or facts) are handled client-side by syncManualCreateLink() in assets/wi-agent-admin.js.
 *
 * @return bool
 */
function wi_agent_manual_create_allowed() {
	if ( wi_agent_is_embed() ) {
		return false;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence only, decides one link.
	if ( ! empty( $_GET['wi_handoff'] ) ) {
		return false;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence only, decides one link.
	if ( isset( $_GET['wi_start'] ) && absint( wp_unslash( $_GET['wi_start'] ) ) > 0 ) {
		return false;
	}
	return true;
}

/**
 * Body class for viewport-locked agent layout (#A1250).
 * Adds the chromeless embed marker (wi-agent-admin-embed) in iframe mode so the
 * chrome-hiding CSS below stays strictly scoped to the embed.
 *
 * @param string $classes Space-padded admin body classes.
 * @return string
 */
function wi_agent_admin_body_class( $classes ) {
	if ( wi_agent_is_admin_screen() ) {
		$classes .= ' wi-agent-admin-page';
		if ( wi_agent_is_embed() ) {
			$classes .= ' wi-agent-admin-embed';
		}
	}
	return $classes;
}
add_filter( 'admin_body_class', 'wi_agent_admin_body_class' );

/**
 * Strip WordPress admin notices on the Agent screen (#A1261).
 */
function wi_agent_suppress_admin_notices() {
	if ( ! wi_agent_is_admin_screen() ) {
		return;
	}
	remove_all_actions( 'admin_notices' );
	remove_all_actions( 'all_admin_notices' );
	remove_all_actions( 'network_admin_notices' );
	remove_all_actions( 'user_admin_notices' );
}
add_action( 'admin_init', 'wi_agent_suppress_admin_notices', 999 );

/**
 * CSS fallback: hide any notices that still render above the Agent shell (#A1261).
 */
function wi_agent_admin_head_notice_fallback() {
	if ( ! wi_agent_is_admin_screen() ) {
		return;
	}
	echo '<style id="wi-agent-notice-suppress">';
	echo 'body.wi-agent-admin-page #wpbody-content > .notice,';
	echo 'body.wi-agent-admin-page #wpbody-content > .update-nag,';
	echo 'body.wi-agent-admin-page #wpbody-content > .updated,';
	echo 'body.wi-agent-admin-page #wpbody-content > .error,';
	echo 'body.wi-agent-admin-page #wpbody-content > .is-dismissible{display:none!important;}';
	echo '</style>';
}
add_action( 'admin_head', 'wi_agent_admin_head_notice_fallback', 1 );

/**
 * Chromeless iframe mode (wi_embed=1): hide the WP admin chrome around the agent.
 *
 * Inside the je-editor iframe the standalone agent page would otherwise paint the
 * double wp-admin shell (left menu + admin bar + footer). Every rule is scoped to
 * body.wi-agent-admin-embed so the standalone page stays untouched. WP offsets the
 * fixed admin bar via `html.wp-toolbar { padding-top: var(--wp-admin--admin-bar--height) }`
 * (core wp-admin css/common.css); with the bar hidden that padding must go, and the
 * viewport-lock height from wi-agent-admin.css (calc(100dvh - 32px)) must become a
 * full 100dvh, or the agent shell would end 32px short inside the frame.
 */
function wi_agent_embed_chrome_hide() {
	if ( ! wi_agent_is_embed() ) {
		return;
	}
	echo '<style id="wi-agent-embed-chrome-hide">';
	echo 'html.wp-toolbar:has(body.wi-agent-admin-embed){padding-top:0!important;}';
	echo 'body.wi-agent-admin-embed #adminmenumain,';
	echo 'body.wi-agent-admin-embed #adminmenuback,';
	echo 'body.wi-agent-admin-embed #adminmenu{display:none!important;}';
	echo 'body.wi-agent-admin-embed #wpcontent{margin-left:0!important;}';
	echo 'body.wi-agent-admin-embed #wpadminbar{display:none!important;}';
	echo 'body.wi-agent-admin-embed #wpfooter{display:none!important;}';
	echo 'body.wi-agent-admin-embed{height:100vh;height:100dvh;}';
	echo '</style>';
}
add_action( 'admin_head', 'wi_agent_embed_chrome_hide', 1 );

/**
 * Place AI Agent directly under Create Webinar in the WI submenu.
 */
function wi_agent_admin_menu_reorder() {
	if ( ! wi_agent_is_enabled() ) {
		return;
	}
	global $submenu;
	if ( empty( $submenu['webinarignition-dashboard'] ) || ! is_array( $submenu['webinarignition-dashboard'] ) ) {
		return;
	}
	$agent_item = null;
	$filtered   = array();
	foreach ( $submenu['webinarignition-dashboard'] as $item ) {
		if ( isset( $item[2] ) && 'webinarignition_agent' === $item[2] ) {
			$agent_item = $item;
			continue;
		}
		$filtered[] = $item;
	}
	if ( ! $agent_item ) {
		return;
	}
	$reordered = array();
	$inserted  = false;
	foreach ( $filtered as $item ) {
		$reordered[] = $item;
		if ( $inserted || empty( $item[2] ) ) {
			continue;
		}
		$slug = (string) $item[2];
		if ( false !== strpos( $slug, 'webinarignition-dashboard&create' ) || false !== strpos( $slug, 'page=webinarignition-dashboard&create' ) ) {
			$reordered[] = $agent_item;
			$inserted    = true;
		}
	}
	if ( ! $inserted && count( $reordered ) > 1 ) {
		// Fallback ohne alten dashboard&create-URL-Eintrag: Der Agent (= "Create Webinar") sitzt
		// direkt hinter der Webinar-Liste (webinarignition-dashboard, Index 0) → Index 1.
		array_splice( $reordered, 1, 0, array( $agent_item ) );
	} elseif ( ! $inserted ) {
		$reordered[] = $agent_item;
	}
	$submenu['webinarignition-dashboard'] = $reordered;
}
add_action( 'admin_menu', 'wi_agent_admin_menu_reorder', 999 );

/**
 * Enqueue the agent admin script only on its page.
 *
 * @param string $hook Current admin page hook suffix.
 */
/**
 * PHP post_max_size in Bytes, selbstjustierend fuer das JS-Bild-Budget (#B2).
 * Nutzt wp_convert_hr_to_bytes() wenn verfuegbar, sonst ein eigener Parser fuer
 * "8M" / "1G" / reine Zahlen (Bytes). Fallback: 8 MB (PHP-Default).
 *
 * @return int Bytes.
 */
function wi_agent_post_max_bytes() {
	$raw = (string) ini_get( 'post_max_size' );
	if ( '' === $raw ) {
		return 8 * 1024 * 1024;
	}
	if ( function_exists( 'wp_convert_hr_to_bytes' ) ) {
		$bytes = wp_convert_hr_to_bytes( $raw );
		if ( is_int( $bytes ) && $bytes > 0 ) {
			return $bytes;
		}
	}
	$raw = trim( $raw );
	if ( preg_match( '/^(\d+(?:\.\d+)?)\s*([KMG]?)B?$/i', $raw, $mm ) ) {
		$num   = (float) $mm[1];
		$unit  = strtoupper( $mm[2] );
		$mult  = array( '' => 1, 'K' => 1024, 'M' => 1024 * 1024, 'G' => 1024 * 1024 * 1024 );
		$bytes = (int) ( $num * $mult[ $unit ] );
		if ( $bytes > 0 ) {
			return $bytes;
		}
	}
	if ( is_numeric( $raw ) && (float) $raw > 0 ) {
		return (int) (float) $raw;
	}
	return 8 * 1024 * 1024;
}

/**
 * Die EINE Host-Sprache: Profil-Sprache, sonst Seitensprache (Tobias 2026-11-23).
 *
 * Warum: bis 23.11.2026 nahm der Agent am Admin-Screen die BROWSER-Sprache
 * (Option A, 2026-09-12), waehrend REST und Chat-Signal der WP-Locale folgten. Ergebnis auf
 * einer englischen Seite mit deutschem Browser: deutsche Oberflaeche, englische Server-Saetze.
 * Die Entscheidung von Tobias: Profil, sonst Seite. Der Browser entscheidet nur auf der
 * oeffentlichen Workshop-Seite (Prompter), weil ein Gast kein Profil hat.
 *
 * Quelle ist WebinarignitionManager::webinarignition_get_chrome_locale(). Dieselbe Quelle
 * tragen schon Admin-Bar, `<html lang>` und die Host-Werkzeuge im Raum (§35), also gibt es
 * keine zweite Sprachliste.
 *
 * Bewusst NICHT get_user_locale(): das faellt auf die aktive Locale zurueck, und die kann auf
 * einer Teilnehmerseite die Kampagnensprache sein.
 *
 * @return string WP-Locale-Kennung, z. B. 'de_DE' oder 'en_US', nie leer.
 */
function wi_agent_host_language_locale() {
	if ( class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'webinarignition_get_chrome_locale' ) ) {
		$locale = (string) WebinarignitionManager::webinarignition_get_chrome_locale();
		if ( '' !== $locale ) {
			return $locale;
		}
	}
	return function_exists( 'get_user_locale' ) ? (string) get_user_locale() : (string) get_locale();
}

/**
 * Die webinar-ignition-Texte auf die Host-Sprache stellen.
 *
 * Reihenfolge (bewusst):
 *   1. Kontext 'screen': nur auf der Agent-Seite (wi_agent_is_admin_screen()). Kontext 'rest':
 *      fuer die Agent-Routen, gesetzt in wi_agent_rest_apply_host_language().
 *   2. Ziel ist wi_agent_host_language_locale(): Profil-Sprache, sonst Seitensprache.
 *   3. Ist sie gleich der bereits aktiven Locale -> nichts tun.
 *   4. Sonst die passende webinar-ignition-.mo laden (laedt nur, wenn eine lesbare Datei
 *      existiert, siehe WebinarignitionManager::webinarignition_load_participant_textdomain).
 *   5. Wurde keine .mo geladen UND ist die Zielsprache Englisch (Basis 'en', z. B. 'en_US'),
 *      die aktive Locale aber nicht: die Domain entladen -> WordPress zeigt den englischen
 *      Quelltext. Ohne diesen Schritt bliebe eine deutsche Seite auf einer englischen Seite
 *      deutsch, weil es kein webinar-ignition-en_US.mo gibt.
 *
 * WICHTIG — NICHT per determine_locale-Filter umschalten (Tobias 2026-09-12): Das WP-Admin-MENUE
 * ("Create Webinar") wird bei admin_menu gebaut, also VOR admin_enqueue_scripts, und muss in der
 * WP-Locale (User/Seite) bleiben. Der Textdomain-Load hier greift daher erst ab
 * admin_enqueue_scripts und laesst das Menue unangetastet. Das ist Absicht.
 *
 * Idempotent (static guard je Kontext): der zweite Aufruf in wi_agent_admin_page() ist ein No-op.
 *
 * @param string $context 'screen' (Standard) oder 'rest'.
 * @return void
 */
function wi_agent_apply_host_language( $context = 'screen' ) {
	static $done = array();
	$context     = 'rest' === (string) $context ? 'rest' : 'screen';
	if ( ! empty( $done[ $context ] ) ) {
		return;
	}

	if ( 'screen' === $context && ! wi_agent_is_admin_screen() ) {
		return;
	}
	// Guard erst NACH dem Screen-Check setzen: ein Aufruf auf einem Nicht-Agent-Screen darf den
	// Helper nicht dauerhaft sperren (Pruefer-Befund 2026-09-12).
	$done[ $context ] = true;

	$locale = wi_agent_host_language_locale();
	if ( '' === $locale ) {
		return;
	}

	// Schon aktiv? Nichts tun (case-insensitive, WP-Kennungen sind gemischt geschrieben).
	if ( strtolower( $locale ) === strtolower( (string) determine_locale() ) ) {
		return;
	}

	// Passende Uebersetzung laden — nur wenn Klasse/Methode und eine lesbare .mo existieren.
	$loaded = '';
	if ( class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'webinarignition_load_participant_textdomain' ) ) {
		$loaded = (string) WebinarignitionManager::webinarignition_load_participant_textdomain( $locale, 'webinar-ignition' );
	}

	// Kein .mo geladen und Zielsprache Englisch, aktive Locale aber nicht: Domain entladen,
	// damit WordPress den englischen Quelltext zeigt (siehe Doc-Block). Kein halber Zustand:
	// die Entladung passiert nur, wenn oben wirklich nichts geladen wurde.
	$locale_base = strtolower( explode( '_', $locale )[0] );
	$active_base = strtolower( explode( '_', (string) determine_locale() )[0] );
	if ( '' === $loaded && 'en' === $locale_base && 'en' !== $active_base && function_exists( 'unload_textdomain' ) ) {
		unload_textdomain( 'webinar-ignition' );
	}
}

/**
 * Host-Sprache auch fuer die Agent-Routen (Tobias 2026-11-23).
 *
 * Die Saetze des Servers (`__()` in den Agent-Routen, etwa die 403 der Rechtepruefung) sollen
 * dieselbe Sprache sprechen wie die Oberflaeche des Hosts. Der Filter laeuft vor der
 * permission_callback, also auch fuer die Fehlertexte. Er greift nur im Agent-Namensraum.
 *
 * @param mixed           $result  Vorergebnis (null = WordPress soll weiterlaufen).
 * @param WP_REST_Server  $server  Server-Instanz (ungenutzt).
 * @param WP_REST_Request $request Anfrage.
 * @return mixed Unveraendert.
 */
function wi_agent_rest_apply_host_language( $result, $server, $request ) {
	if ( ! $request instanceof WP_REST_Request ) {
		return $result;
	}
	if ( 0 !== strpos( (string) $request->get_route(), '/wi/v1/agent' ) ) {
		return $result;
	}
	wi_agent_apply_host_language( 'rest' );

	// Warum zusaetzlich determine_locale: ein REST-Aufruf ist NICHT admin, dort nimmt WordPress
	// die Seitensprache, nicht die Profil-Sprache. Liegt das Profil anders als die Seite, faellt
	// jeder Schritt, der auf determine_locale() zurueckstellt, in die Seitensprache — etwa der
	// Kernel nach einem Kampagnen-Text (inc/wi-capability-kernel.php:9193-9222, $current =
	// webinarignition_get_current_locale() = determine_locale()). Danach waeren die Server-Saetze
	// wieder in der Seitensprache. Der Filter haelt sie auf der Host-Sprache.
	// Der Kernel setzt fuer seine eigenen Lookups denselben Filter bei 99999 und kommt damit
	// spaeter dran, weil add_filter bei gleicher Prioritaet anhaengt: Kampagnen-Texte behalten
	// ihre Sprache, nur das Zurueckstellen landet bei der Host-Sprache.
	add_filter( 'determine_locale', 'wi_agent_host_language_locale', 99999 );

	return $result;
}
add_filter( 'rest_pre_dispatch', 'wi_agent_rest_apply_host_language', 10, 3 );

function wi_agent_admin_enqueue( $hook ) {
	if ( false === strpos( (string) $hook, 'webinarignition_agent' ) ) {
		return;
	}
	// Oberflaechen-Sprache an die Browsersprache angleichen, BEVOR wp_localize_script() die
	// i18n-Strings einsammelt (die sollen mit umschalten).
	wi_agent_apply_host_language();
	// Emojis in the chat thread must stay real unicode glyphs. WordPress' wp-emoji runtime
	// rewrites emoji chars into <img> tags pointing at s.w.org (twemoji); when that host is
	// blocked they render as broken-image boxes. Drop the emoji detection/styles on this
	// screen so appendChatMessage() text nodes keep their native glyphs.
	remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
	remove_action( 'admin_print_styles', 'print_emoji_styles' );
	$ver = function_exists( 'wi_fingerprint_asset_version' )
		? wi_fingerprint_asset_version( 'assets/wi-agent-admin.js' )
		: ( defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1.0.0' );
	$css_ver = function_exists( 'wi_fingerprint_asset_version' )
		? wi_fingerprint_asset_version( 'assets/wi-agent-admin.css' )
		: $ver;
	$base_url = defined( 'WEBINARIGNITION_URL' ) ? WEBINARIGNITION_URL : plugin_dir_url( dirname( __FILE__ ) );
	wp_enqueue_style( 'dashicons' );
	wp_enqueue_style(
		'wi-agent-admin',
		$base_url . 'assets/wi-agent-admin.css',
		array( 'dashicons' ),
		$css_ver
	);
	// Shared focus module (assets/wi-agent-shared.js/.css): one implementation for the
	// standalone agent page AND the editor-iframe embed (the same enqueue hook covers both).
	$shared_ver = function_exists( 'wi_fingerprint_asset_version' )
		? wi_fingerprint_asset_version( 'assets/wi-agent-shared.js' )
		: $ver;
	$shared_css_ver = function_exists( 'wi_fingerprint_asset_version' )
		? wi_fingerprint_asset_version( 'assets/wi-agent-shared.css' )
		: $css_ver;
	wp_enqueue_style(
		'wi-agent-shared',
		$base_url . 'assets/wi-agent-shared.css',
		array( 'wi-agent-admin' ),
		$shared_css_ver
	);
	// Weg A (Tobias, 2026-11-20): select2 liegt jetzt unter assets/select2 und ist damit in
	// BEIDEN Bauen. Vorher zeigte der Pfad auf vendor/webinarignitiongrid, das
	// `@fs_premium_only` ist: im Freibau fehlte die Datei, der Server antwortete mit einer
	// HTML-Seite auf den Skriptpfad, und die Konsole meldete "Unexpected token '<'".
	// Nicht unter "vendor": dieser Pfadname ist in .git/info/exclude gesperrt und wuerde
	// beim naechsten Release fehlen.
	$grid_assets = $base_url . 'assets/select2/';
	wp_enqueue_style(
		'wi-agent-select2',
		$grid_assets . 'select2.css',
		array(),
		'4.1.0'
	);
	wp_enqueue_script( 'jquery' );
	wp_enqueue_script(
		'wi-agent-select2',
		$grid_assets . 'select2.js',
		array( 'jquery' ),
		'4.1.0',
		true
	);
	wp_enqueue_script(
		'wi-agent-shared',
		$base_url . 'assets/wi-agent-shared.js',
		array(),
		$shared_ver,
		true
	);
	// S3 (Plan spracheingabe.md): das gemeinsame Modul fuer Kontext und Faehigkeiten laeuft VOR
	// dem Agenten-Skript, damit die Methodenzeile beim ersten Oeffnen schon die Wahrheit sagt.
	if ( function_exists( 'wi_voice_input_enqueue' ) ) {
		wi_voice_input_enqueue();
	}
	// EIN FLUSS FUER ALLE TUEREN (Tobias 2026-11-28): derselbe Adapter wie im Prompter,
	// hier ueber REST. Er MUSS vor dem Agenten-Skript stehen (Wiederaufnahme beim Laden).
	$flow_ver = function_exists( 'wi_fingerprint_asset_version' )
		? wi_fingerprint_asset_version( 'assets/wi-flow-client.js' )
		: $ver;
	wp_enqueue_script( 'wi-flow-client', $base_url . 'assets/wi-flow-client.js', array(), $flow_ver, true );
	// DIE TUER HEISST, WIE DAS REGISTER SIE NENNT (Architektur 2026-12-04, Abschnitt 5): das
	// Register fuehrt `tueren: ["prompter","studio","mini","mcp"]`. Hier stand `backend`, und
	// damit filterte ein Wissensindex nach Tuer die Studio-Tuer leer. Der Wert ist nur eine
	// Kennung fuer den Fluss, kein Zugangsweg (das ist `door` in wi-gutenberg-access.php).
	wp_localize_script(
		'wi-flow-client',
		'WIFlowConfig',
		array(
			'door'    => 'studio',
			'mode'    => 'rest',
			'restUrl' => esc_url_raw( rest_url( 'wi/v1' ) ),
			'locale'  => function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale(),
		)
	);
	wp_enqueue_script(
		'wi-agent-admin',
		$base_url . 'assets/wi-agent-admin.js',
		array( 'jquery', 'wi-agent-select2', 'wi-agent-shared', 'wi-voice-input', 'wi-flow-client' ),
		$ver,
		true
	);
	$speech_lang = function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
	$site_lang = function_exists( 'get_locale' ) ? get_locale() : '';
	$ai_status   = function_exists( 'wi_ai_provider_status_for_admin' ) ? wi_ai_provider_status_for_admin() : array();
	$stt_compare = wi_agent_stt_compare_enabled();
	wp_localize_script(
		'wi-agent-admin',
		'wiAgent',
		array(
			'root'         => esc_url_raw( rest_url( 'wi/v1/agent' ) ),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			// §9 Schritt 1 (Tobias 2026-11-13): der "Sign in"-Knopf bei 401 rest_forbidden.
			// Ohne Adresse kein Knopf; der redirect_to haengt das Skript selbst an.
			'loginUrl'     => esc_url_raw( wp_login_url() ),
			// Local vendor base (pdf.js / JSZip) so the page lazy-loads them from THIS install,
			// never from a CDN (WordPress.org guideline #8). See wiVendorUrl() in wi-agent-admin.js.
			'assetsUrl'    => esc_url_raw( trailingslashit( $base_url ) . 'assets/' ),
			// PHP post_max_size in Bytes (#B2): das JS praesentiert das Gesamt-base64-Budget
			// (alle Bilder) gegen dieses Limit minus 1 MB Reserve.
			'postMaxBytes' => wi_agent_post_max_bytes(),
			// Icon markup from the set that ships with the plugin, so the script never has
			// to fall back to an emoji character (which WordPress would turn into an image
			// fetched from an external CDN).
			'icons'        => function_exists( 'wi_icon_js_map' )
				? wi_icon_js_map( array( 'check' ), array( 'color' => 'ok' ) )
				: array(),
			'consentGiven' => wi_agent_learn_consent_given(),
			// 4.27.4 Nachbesserung (Tobias 2026-11-09): der Lern-Schalter selbst, nicht die
			// Einwilligungs-Oberflaeche. Die Telemetrie im JS haengt daran.
			'learnEnabled' => wi_agent_learn_enabled(),
			'speechLang'   => (string) $speech_lang,
			'siteLang'     => (string) $site_lang,
			'speechForceLang' => true,
			'speechWhisperAutoLang' => true,
			'speechCompareEnabled' => $stt_compare,
			// S3 (Plan spracheingabe.md): Grund und Handgriff je Ursache, dieselbe Quelle wie im
			// Mini-Agenten und im Raum (inc/wi-voice-input.php). Die Zuordnung entscheidet
			// wiVoice.guide(); hier reisen nur die Saetze.
			'voiceHints'   => function_exists( 'wi_voice_input_hint_strings' ) ? wi_voice_input_hint_strings() : array(),
			'userId'       => get_current_user_id(),
			'pluginVer'    => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '',
			'planTier'     => function_exists( 'wi_ai_plan_tier' ) ? wi_ai_plan_tier() : 0,
			'isPlus'       => function_exists( 'wi_ai_is_plus_copy_tier' ) ? wi_ai_is_plus_copy_tier() : false,
			'isPlusVip'    => function_exists( 'wi_ai_is_plus_vip_tier' ) ? wi_ai_is_plus_vip_tier() : false,
			'aiProvider'     => is_array( $ai_status ) ? $ai_status : array(),
			'plusUpgradeUrl' => function_exists( 'wi_ai_plus_checkout_url' ) ? wi_ai_plus_checkout_url( 'agent' ) : '',
			'plusTrialUrl' => function_exists( 'wi_ai_plus_trial_url' ) ? wi_ai_plus_trial_url( 'agent' ) : '',
			'showPlusTrial'  => function_exists( 'wi_ai_plus_trial_available' ) ? wi_ai_plus_trial_available() : false,
			'plusVipUpgradeUrl' => function_exists( 'wi_ai_plus_vip_checkout_url' ) ? wi_ai_plus_vip_checkout_url( 'agent' ) : '',
			'agentPageUrl' => admin_url( 'admin.php?page=webinarignition_agent' ),
			'docsUrl'      => wi_agent_llms_txt_url(),
			// #Links (Stufe 12, 2026-11-21): welche Adressen der Studio-Text als Link zeichnen
			// darf. Dieselbe Liste wie wi_agent_link_is_safe_url serverseitig.
			'linkPrefixes' => function_exists( 'wi_agent_link_safe_prefixes' ) ? array_values( wi_agent_link_safe_prefixes() ) : array(),
			'inclusiveRemaining' => function_exists( 'wi_inclusive_tokens_remaining_display' ) ? wi_inclusive_tokens_remaining_display() : ( function_exists( 'wi_inclusive_tokens_remaining' ) ? wi_inclusive_tokens_remaining() : null ),
			'inclusiveBudget'    => function_exists( 'wi_inclusive_tokens_budget' ) ? wi_inclusive_tokens_budget() : null,
			'showQuotaUi'        => function_exists( 'wi_inclusive_tokens_show_admin_quota_ui' ) && wi_inclusive_tokens_show_admin_quota_ui(),
			'flameUrl'     => $base_url . 'images/logo-avatar.png',
			// VERSIONS-GATE (Tobias 2026-10-15): der EINE Versions-Hinweis aus
			// inc/wi-agent-version-notice.php — dieselbe Quelle wie im Mini-Agenten. null, wenn
			// nichts ansteht. Traegt Text + fertige Chips, damit das JS nur rendert.
			'versionNotice' => function_exists( 'wi_agent_version_notice' ) ? wi_agent_version_notice() : null,
			// Tobias 2026-11-11: 'verified' | 'pending' | 'none'. Das JS haelt die Karte im
			// Verlauf, solange die Adresse nicht bestaetigt ist, und raeumt sie ohne Neuladen weg.
			'agentState'    => function_exists( 'wi_agent_site_connection_state' ) ? wi_agent_site_connection_state() : 'none',
			// Plan 39 (Tobias 2026-11-17): derselbe Wert wie das `hidden` am Slot, aus derselben
			// Funktion. Das JS deckt die Karte beim Aufbau nur noch danach auf, nie im Zustand
			// `none` von selbst.
			'connectCardOpen' => function_exists( 'wi_agent_connect_card_reveal' ) && wi_agent_connect_card_reveal(),
			// Tobias 2026-11-11: Wortlaut der Kontingent-Meldung. Das JS erkennt damit die Blase
			// im Verlauf, auch wenn sie aus einem frueheren Aufbau stammt, und raeumt sie nach
			// dem Verbinden weg.
			'freeNoteText'  => function_exists( 'wi_ai_relay_free_allowance_notice' ) ? wp_strip_all_tags( (string) wi_ai_relay_free_allowance_notice() ) : '',
			// A4 (Tobias 2026-11-14): der Riegel gegen Rohsaetze kannte nur Englisch. WordPress
			// liefert seine eigenen Saetze uebersetzt, in jeder Sprache dieser Seite. Deshalb
			// reisen seine drei Saetze mit, je als msgid und in der Uebersetzung: keine deutsche
			// Wortliste, kein Raten, dieselbe Regel in allen 26 Sprachen.
			'rawSentences'  => function_exists( 'wi_agent_raw_sentence_needles' ) ? wi_agent_raw_sentence_needles() : array(),
			// OPTIN-35 (Tobias 2026-11-14): der lokale Zaehler der freien Antworten, beim Aufbau
			// gelesen und mit jeder Antwort nachgezogen (res.free_turns). Der Browser haelt die
			// vierte Frage damit zurueck, statt sie an eine Wand laufen zu lassen.
			'freeTurns'     => function_exists( 'wi_ai_relay_free_turns_state' ) ? wi_ai_relay_free_turns_state() : array( 'limit' => 3, 'used' => 0, 'remaining' => 3 ),
			// Die Zeile ueber der Karte, solange die vierte Frage gemerkt ist. Wortlaut vom Texter.
			'freeHoldText'  => function_exists( 'wi_ai_relay_free_turns_hold_notice' ) ? wp_strip_all_tags( (string) wi_ai_relay_free_turns_hold_notice() ) : '',
			'i18n'         => array(
				// Versions-Gate (Tobias 2026-10-15): sekundaerer Reload-Knopf im Versions-Banner.
				'versionReload'          => __( 'Reload the page', 'webinar-ignition' ),
				// B2 (Tobias 2026-11-16): die Karte sendet per fetch. Bricht die Anfrage selbst,
				// steht der Satz in der Karte. Derselbe msgid wie der Fehlerstatus des Servers
				// (wi_optin_email_capture_status_text), damit es eine Uebersetzung bleibt.
				'connectCardFailed'      => __( 'We could not connect that email right now. Please try again.', 'webinar-ignition' ),
				// 2f (Tobias 2026-11-20): die Zeile im zweiten Tab, wenn die vierte Frage im
				// ersten Tab wartet. Quelle ist Englisch; die Uebersetzung kommt ueber den
				// normalen Weg, nicht als deutsche Fassung im Code.
				'tabLineText'            => __( 'Nothing lost, your chat and question four wait in the first tab.', 'webinar-ignition' ),
				'factsSidebarHintSmall'  => __( 'Everything I note about your webinar is behind “Your webinar” below ↘', 'webinar-ignition' ),
				'resumedLead'            => __( 'Everything you already told me is on the right. Just say how we continue.', 'webinar-ignition' ),
				'resumedOpen'            => __( 'Still open:', 'webinar-ignition' ),
				'resumedNeedTopic'       => __( 'Sharpen the topic', 'webinar-ignition' ),
				'resumedAskTopic'        => __( 'What is the webinar about, and who do you help with it?', 'webinar-ignition' ),
				'resumedNeedAudience'    => __( 'Audience', 'webinar-ignition' ),
				'resumedAskAudience'     => __( 'Who is this webinar for?', 'webinar-ignition' ),
				'resumedNeedType'        => __( 'Live or evergreen', 'webinar-ignition' ),
				'resumedAskType'         => __( 'Should it run live or as an evergreen?', 'webinar-ignition' ),
				'resumedNeedDate'        => __( 'Date', 'webinar-ignition' ),
				'resumedAskDate'         => __( 'When should it take place?', 'webinar-ignition' ),
				'resumedNeedVideo'       => __( 'Video / room', 'webinar-ignition' ),
				'resumedAskVideo'        => __( 'How do you broadcast. 100ms Studio or your own video?', 'webinar-ignition' ),
				'resumedBuild'           => __( 'All set: build it', 'webinar-ignition' ),
				'resumedBuildAsk'        => __( 'Build it now.', 'webinar-ignition' ),
				'consentNoticeTitle'     => __( 'Learning notice', 'webinar-ignition' ),
				'thinking'               => __( 'Working on it…', 'webinar-ignition' ),
				'taskWorking'            => __( 'Working on:', 'webinar-ignition' ),
				// #Uebergabe (Stueck 7, 2026-11-21; Nachtrag 2026-11-21): drei Gruende, drei
				// Saetze. In JEDEM Fall steht nur diese eine Zeile und es wird NICHTS gesendet
				// (kein leerer Studio-Start).
				'taskExpired'            => __( 'The hand-over has expired or was already used. Please write your last request again.', 'webinar-ignition' ),
				'taskForeignAccount'     => __( 'This hand-over belongs to a different account. Nothing was sent.', 'webinar-ignition' ),
				'taskOffline'            => __( 'The connection failed, so the hand-over was not taken. Nothing was sent. Please write your last request again.', 'webinar-ignition' ),
				'historyDeleteOne'       => __( 'Delete this session', 'webinar-ignition' ),
				'historyClearConfirm'    => __( 'Delete all sessions you created? Sessions from other users and the current chat stay.', 'webinar-ignition' ),
				'historyDeleteFailed'    => __( 'Could not delete that session. Please try again.', 'webinar-ignition' ),
				/* translators: %s: author name */
				'historyByAuthor'        => __( 'by %s', 'webinar-ignition' ),
				'historyDeleteNotYours'  => __( 'Only the user who started this session can delete it.', 'webinar-ignition' ),
				'targetLockedHint'       => __( 'The target for this chat is set. New webinar or improving one. To work on a different webinar, start over below.', 'webinar-ignition' ),
				'planning'     => __( 'Planning...', 'webinar-ignition' ),
				'statusSending' => __( 'Sending your request…', 'webinar-ignition' ),
				'statusReceived' => __( 'Evaluating the AI response…', 'webinar-ignition' ),
				'applying'     => __( 'Applying...', 'webinar-ignition' ),
				// P126/Regel 3 — chat answering must read differently from applying changes.
				'statusChatThinking'  => __( 'Thinking it through…', 'webinar-ignition' ),
				'statusApplySending'  => __( 'Sending plan to server…', 'webinar-ignition' ),
				'statusApplyCreating' => __( 'Creating webinar content with AI (may take 1–2 min)…', 'webinar-ignition' ),
				// #A1237: short prefix before the mm:ss in the live build countdown.
				'countdownLeft'        => __( 'ca.', 'webinar-ignition' ),
				'statusApplyWriting'  => __( 'Writing emails and registration pages…', 'webinar-ignition' ),
				'statusApplyDone'     => __( 'Done: see result below.', 'webinar-ignition' ),
				// #0v: the host answered while a build was still running. Their answer stays in the
				// conversation, it just must not start a second build (2026-07-28: one "build it"
				// produced three identical webinars). Say so, so the silence is not confusing.
				'buildAlreadyRunning' => _x( 'I am still building your webinar. Your answer is noted and I will take it along.', 'user_journey', 'webinar-ignition' ),
				// #AT-2: a live build without any date used to stamp a silent 14-day guess onto the
				// public registration page. Asked once per conversation, right before the build.
				'buildNeedsDate'      => _x( 'One thing before I build it: ', 'user_journey', 'webinar-ignition' ),
				'buildDateAnyDayHint' => _x( ' If the exact day does not matter yet, just say so and I will set a provisional one you can move any time.', 'user_journey', 'webinar-ignition' ),
				// KEIN BAU OHNE JA (Tobias 2026-08-13): the texts are written, the webinar is not.
				// Plain labels on purpose — this is a checkpoint the host has to read, not a place to
				// sell him anything.
				'textsApprovalTitle'   => _x( 'Read these before I build', 'user_journey', 'webinar-ignition' ),
				'textsApprovalIntro'   => _x( 'These are the texts your participants will see and receive. Nothing has been created yet.', 'user_journey', 'webinar-ignition' ),
				'textsApprovalConfirm' => _x( 'Yes, build it', 'user_journey', 'webinar-ignition' ),
				'textsApprovalReject'  => _x( 'Not yet', 'user_journey', 'webinar-ignition' ),
				'textsApprovalHint'    => _x( 'Or tell me what to change and I will rewrite them.', 'user_journey', 'webinar-ignition' ),
				// E-175: this used to end with 'or say "build it" when the texts are right'. Typing that
				// can never build, because only the button carries the approval token — it just paid for
				// a fresh (~40s) generation and stopped again with different texts. Ask for the change
				// instead; the rewritten texts come back with their own confirm button.
				'textsApprovalHeld'    => _x( 'No webinar was created. Tell me what should be different and I will rewrite the texts, then you can confirm them.', 'user_journey', 'webinar-ignition' ),
				// Deep-Flow #3/#4: never dead-end the host with a technical "no steps" / raw error.
				// Stay warm and offer the obvious next tap instead.
				'noSteps'      => __( 'I could not turn that into a concrete step yet. Tell me in one sentence what should change and I will take care of it.', 'webinar-ignition' ),
				'confirmMsg'   => __( 'Apply this plan? Write steps will run.', 'webinar-ignition' ),
				'confirmMsgUnderstanding' => __( 'Looks right? Confirm to generate the full webinar with this understanding.', 'webinar-ignition' ),
				'planTitle'    => __( 'Plan', 'webinar-ignition' ),
				'error'        => __( 'Something went wrong.', 'webinar-ignition' ),
				// Strang A (2026-08-17): the Settings modal reads these labels.
				'settingsNotSet'   => __( 'not set', 'webinar-ignition' ),
				// P9: der eine Lern-Schalter im Zahnrad.
				'learningSaving'     => _x( 'Saving…', 'admin_ui', 'webinar-ignition' ),
				'learningSaveFailed' => _x( 'Could not save that just now — nothing changed.', 'admin_ui', 'webinar-ignition' ),
				'settingsOn'       => __( 'on', 'webinar-ignition' ),
				'settingsOff'      => __( 'off', 'webinar-ignition' ),
				'settingsOpenTab'  => __( 'Open tab', 'webinar-ignition' ),
				'settingsGoTo'     => __( 'Open on the Settings page', 'webinar-ignition' ),
				'settingsNone'     => __( 'No writable settings found.', 'webinar-ignition' ),
				'settingsReadOnly' => __( 'Read-only — the agent can show it but not change it.', 'webinar-ignition' ),
				'consentRequired' => __( 'The assistant learns from how you build, never from participant data.', 'webinar-ignition' ),
				'consentLocked'   => __( 'The assistant learns from how you build, never from participant data. You can turn this off anytime in settings.', 'webinar-ignition' ),
				'emptyIntent'  => __( 'Type a request first, or click Speak, talk, then click Speak again to transcribe.', 'webinar-ignition' ),
				'micStart'     => __( 'Recording... click Speak again when finished.', 'webinar-ignition' ),
				// Two clear promises instead of one ambiguous mic button (#Axxx): each says up front
				// what happens, right when the host clicks — no silent composer that looks broken.
				'micLiveAnnounce'     => __( "I'm listening and writing along as you speak.", 'webinar-ignition' ),
				'micWriteDownAnnounce' => __( "I'm listening. When you stop, I'll write everything down.", 'webinar-ignition' ),
				'micWritingNow' => __( "I'm writing that down now.", 'webinar-ignition' ),
				'micStop'      => __( 'Stop & transcribe', 'webinar-ignition' ),
				'micLoading'   => __( 'Loading speech model (one-time download)...', 'webinar-ignition' ),
				'micTranscribing' => __( 'Transcribing your speech...', 'webinar-ignition' ),
				'micTranscribingLongHint' => __( 'Transcribing your speech... Longer recordings can take a moment. If the browser asks whether to wait, choose Wait.', 'webinar-ignition' ),
				'micNoSupport' => wi_voice_input_sentence( 'none' ),
				'micDenied'    => wi_voice_input_sentence( 'denied' ),
				'micNoSpeech'  => __( 'No speech detected. Try again, or type your request.', 'webinar-ignition' ),
				'micNoMic'     => wi_voice_input_sentence( 'no-device' ),
				'micNetwork'   => __( 'Cloud browser speech failed. Switched to on-device transcription.', 'webinar-ignition' ),
				// S4 (Plan spracheingabe.md): jeder Grund kommt aus der einen Satzquelle
				// (inc/wi-voice-input.php). Dieser Schluessel ist der Rueckfall der JS-Meldungen,
				// wenn das Modul fehlt, und traegt die Ursache "nur Aufnahme".
				'micWebSpeechUnavailable' => wi_voice_input_sentence( 'record-only' ),
				'micRetry'     => __( 'Retrying...', 'webinar-ignition' ),
				'micFailed'    => __( 'Could not transcribe. Click Speak, talk, click again. Or type your request.', 'webinar-ignition' ),
				'micLabel'     => __( 'Speak', 'webinar-ignition' ),
				'micLocalLabel' => __( 'Speak', 'webinar-ignition' ),
				'micLiveLabel' => __( 'Listen and write along', 'webinar-ignition' ),
				'micWriteDownLabel' => __( 'Listen, then write it down', 'webinar-ignition' ),
				'micRecordingLabel'   => __( 'Recording… tap to stop', 'webinar-ignition' ),
				'micTranscribingLabel' => __( 'Transcribing…', 'webinar-ignition' ),
				// E-030 (Tobias 2026-07-31): quiet, non-blocking — only used as the LAST resort
				// when Auto mode could not silently fix a garbled result via Whisper either (see
				// wiSpeechAutoFallback() in wi-agent-admin.js).
				'micUnclearSpeech'     => __( 'That did not come through clearly. Wrong listening language?', 'webinar-ignition' ),
				// #sprachwechsel (Tobias 2026-09-14): Hinweis, wenn die KI die Sprechsprache aus dem
				// diktierten Text erkannt und gesetzt hat. %s = Sprachname, z. B. "Turkish".
				'micLangDetected'      => __( 'I heard %s — set as your language. Speak again and it will be better.', 'webinar-ignition' ),
				// E-030: short labels for the mic dropdown method rows (mirror of the PHP-rendered
				// method labels, kept separate so a UI string stays stable even if an option label
				// grows an "— unavailable" suffix).
				'micMethodWebSpeechLabel' => __( 'Web Speech', 'webinar-ignition' ),
				'micMethodRecordLabel'    => __( 'Record, then write it down', 'webinar-ignition' ),
				'micLangAutoLabel'        => __( 'Automatic', 'webinar-ignition' ),
				// translators: %s = the language "Automatic" resolved to right now, e.g. "Automatic (DE)".
				'micLangAutoResolvedLabel' => __( 'Automatic (%s)', 'webinar-ignition' ),
				// E-032 (Tobias 2026-07-31): plain-language, always-on explanation on the caption —
				// no jargon, answers "why does it only understand one language".
				// E-033: one added half-sentence — this list is what gets LISTENED for, not the
				// page's own language, which stays whatever it already was.
				'micLangOnlyOneHint'      => __( 'It only listens for one language at a time. Automatic uses your browser\'s language, or the closest one it understands. This does not change the page language.', 'webinar-ignition' ),
				// translators: %1$s = method label, %2$s = language label, e.g. "Web Speech · Automatic".
				'micSelectCaption'        => __( '%1$s · %2$s', 'webinar-ignition' ),
				'uploadLabel'  => __( 'Attach a file or drop it here', 'webinar-ignition' ),
				/* translators: %s: file name */
				'uploadReading' => __( 'Reading %s…', 'webinar-ignition' ),
				/* translators: %s: file name */
				'uploadAdded'  => __( 'Added %s to the context below. Edit before you send.', 'webinar-ignition' ),
				/* translators: %s: file name */
				'uploadTooBig' => __( '%s is too large (over 2 MB). Paste the key parts instead.', 'webinar-ignition' ),
				/* translators: %s: file name */
				'uploadUnsupported' => __( '%s is not a text file. Drop a .txt, .md, .csv or paste the text.', 'webinar-ignition' ),
				'uploadDrop'   => __( 'Drop your text or file to add it to the context', 'webinar-ignition' ),
				// Bilder + PDF + Office (THEMA-agent-bilder) — new strings, English source only.
				/* translators: %s: file name */
				'uploadImageAdded' => __( 'Image added — it goes with the message when you send.', 'webinar-ignition' ),
				/* translators: %s: file name */
				'uploadImageTooBig' => __( '%s is over 5 MB. Please use a smaller image.', 'webinar-ignition' ),
				/* translators: %s: file name */
				'uploadImageUnsupported' => __( '%s is not a supported image. Use PNG, JPG, WebP or GIF.', 'webinar-ignition' ),
			'uploadMaxImages' => __( 'Up to 5 images per message. Remove one first.', 'webinar-ignition' ),
			'uploadPostLimit' => __( 'Too many or too large images for the server upload limit. Remove one first.', 'webinar-ignition' ),
			'removeImage'  => __( 'Remove image', 'webinar-ignition' ),
			// E2 (Tobias 2026-11-09): der ×-Knopf am Datei-Chip.
			'removeFile'   => __( 'Remove file', 'webinar-ignition' ),
			'uploadImagePrivacy' => __( 'Your image goes to the AI service for analysis. Do not attach personal data such as contact lists or card numbers.', 'webinar-ignition' ),
				/* translators: %s: file name */
				'pdfReading'   => __( 'Reading the text in %s…', 'webinar-ignition' ),
				/* translators: %s: file name */
				'pdfNoText'    => __( '%s: no text found. It may be a scanned image PDF — attach a screenshot instead.', 'webinar-ignition' ),
				/* translators: %s: file name */
				'officeReading' => __( 'Reading %s…', 'webinar-ignition' ),
				/* translators: %s: file name */
				'officeNoText' => __( 'No text found in %s.', 'webinar-ignition' ),
				'micCompareLabel' => __( 'Speak (compare both) (Web Speech API + Whisper.js)', 'webinar-ignition' ),
				'micCompareStart' => __( 'Compare: Web Speech live (left) + Whisper after stop (right). Same mic. Click again to stop.', 'webinar-ignition' ),
				'micCompareDone' => __( 'Compare done: use the better result in the box above.', 'webinar-ignition' ),
				'micCompareWebSpeechTitle' => __( 'Web Speech API (live)', 'webinar-ignition' ),
				'micCompareWhisperTitle' => __( 'Whisper.js (after stop)', 'webinar-ignition' ),
				'micCompareWebSpeechWaiting' => __( 'Listening…', 'webinar-ignition' ),
				'micCompareWhisperRecording' => __( 'Recording…', 'webinar-ignition' ),
				'micCompareWhisperTranscribing' => __( 'Transcribing…', 'webinar-ignition' ),
				'micCompareUseWebSpeech' => __( 'Use Web Speech result', 'webinar-ignition' ),
				'micCompareUseWhisper' => __( 'Use Whisper result', 'webinar-ignition' ),
				'micLocalHint' => __( 'One-time browser download (~75–250 MB). Auto-detects language each time. Pause briefly to switch language in one recording.', 'webinar-ignition' ),
				'micHintWhisperOnly' => __( '1 Type or speak · 2 Preview plan · 3 Confirm & apply. Speak auto-detects language. Pause ~1 s to switch language in one recording.', 'webinar-ignition' ),
				'createdTitle' => __( 'Webinar created', 'webinar-ignition' ),
				'audienceProfileTitle' => __( 'How we understand your audience', 'webinar-ignition' ),
				'audienceInstinctLabel' => __( 'How we sense your audience', 'webinar-ignition' ),
				'audienceInstinctHint' => __( 'our first impression. Does it fit?', 'webinar-ignition' ),
				'audienceInstinctCorrect' => __( 'Not quite? Tell me in the chat what to change and I’ll adjust the audience.', 'webinar-ignition' ),
				'improvedTitle' => __( 'Webinar improved', 'webinar-ignition' ),
				'nextPulse'    => __( 'Run next pulse', 'webinar-ignition' ),
				// P129/F4 (2026-07-27 test): "Run next pulse" pre-filled a ready-made prompt and started
				// it immediately — Tobias: "that startled me". "More impulses" opens a checklist instead;
				// nothing runs until Continue is clicked. Same grouped-ask mechanic as res.ask in /chat.
				'morePulses'   => __( 'More impulses', 'webinar-ignition' ),
				'morePulsesPrompt' => __( 'What should the agent tackle next? Pick as many as you like.', 'webinar-ignition' ),
				// #0o: shown instead of morePulsesPrompt when open_tasks has nothing left but the two
				// always-offered polish tasks — a calm "you're done" instead of inventing more work.
				'morePulsesPromptAllDone' => __( 'Everything essential is in place. Pick a polish step:', 'webinar-ignition' ),
				'pulseCtas'    => __( 'CTAs & offer', 'webinar-ignition' ),
				'pulseMails'   => __( 'Adjust emails', 'webinar-ignition' ),
				'pulseReg'     => __( 'Sharpen the registration page', 'webinar-ignition' ),
				'pulseVideo'   => __( 'Video / room', 'webinar-ignition' ),
				'pulseDeeper'  => __( 'Go deeper: more questions about my topic', 'webinar-ignition' ),
				'askContinue'  => __( 'Continue', 'webinar-ignition' ),
				/* translators: %s: open topic or question */
				'askStillOpen' => __( 'Still open: %s', 'webinar-ignition' ),
				// P129: multi-select (checkbox) ask groups can't auto-advance like a single radio pick —
				// nobody knows when the host is done ticking boxes. Each multi group gets its own confirm
				// button under its options, disabled until at least one box is checked.
				'askConfirmSelection' => __( 'Confirm selection', 'webinar-ignition' ),
				'changedLabel' => __( 'Updated', 'webinar-ignition' ),
				// #E3b (Tobias 2026-11-07): the offer after a fact change is a chip, not a paragraph.
				'rewriteTextsChip' => __( 'Re-write the texts', 'webinar-ignition' ),
				// #0e: the agent kept announcing a CTA it never wrote. The build result now carries a
				// fresh read-back of the campaign, and whatever was asked for but is NOT in the data
				// gets named here instead of being quietly swallowed by a "Webinar created" message.
				'notAppliedLabel' => __( 'Not applied yet', 'webinar-ignition' ),
				'fieldCtaLabel'   => __( 'Offer / CTA', 'webinar-ignition' ),
				'fieldCtaTiming'  => __( 'Offer timing', 'webinar-ignition' ),
				'fieldMailCta'    => __( 'Reminder mail link', 'webinar-ignition' ),
				// AT-3: the "Updated: ..." line names the intent, not the result. These say what
				// the kernel actually read back from the database after saving (never re-computed,
				// never reworded — the raw stored value).
				'inWebinarNowLabel'     => __( 'Now stored in the webinar', 'webinar-ignition' ),
				/* translators: %s: duration in minutes */
				'durationMinLabel'      => __( '%s min', 'webinar-ignition' ),
				'timeAmbiguousLabel'    => __( 'The time you mentioned was ambiguous, so it was not saved. Please state it clearly (for example “3 PM” or “15:00”).', 'webinar-ignition' ),
				/* translators: %s: the time the user typed */
				'timeAmbiguousRawLabel' => __( 'You said: “%s”.', 'webinar-ignition' ),
				'openWebinar'  => __( 'Open webinar', 'webinar-ignition' ),
				'openReg'      => __( 'Registration page', 'webinar-ignition' ),
				'openTy'       => __( 'Thank-you page', 'webinar-ignition' ),
				'openRoom'     => __( 'Open webinar room', 'webinar-ignition' ),
				'openSettings' => __( 'Settings', 'webinar-ignition' ),
				'actionbarReview' => __( 'Review your new webinar page by page:', 'webinar-ignition' ),
				/* translators: %d: field index */
				'fieldMailLabel' => __( 'Email %d', 'webinar-ignition' ),
				'fieldConfirmMail' => __( 'Confirmation email', 'webinar-ignition' ),
				'fieldTitle'   => __( 'Title', 'webinar-ignition' ),
				'fieldDesc'    => __( 'Registration copy', 'webinar-ignition' ),
				'fieldHeadline' => __( 'Headline', 'webinar-ignition' ),
				'fieldRegPage' => __( 'Registration page', 'webinar-ignition' ),
				'fieldTyPage'  => __( 'Thank-you page', 'webinar-ignition' ),
				'fieldSchedule' => __( 'Start time', 'webinar-ignition' ),
				'fieldReminders' => __( 'Reminder emails', 'webinar-ignition' ),
				'fieldVideo'   => __( 'Video', 'webinar-ignition' ),
				'fieldCta'     => __( 'Offer / CTA', 'webinar-ignition' ),
				// #0i: last-resort fallback only — the server now sends pre-translated
				// *_labels alongside the raw diff, so this regex path (and its "unknown"
				// count) should rarely run. Never show a raw DB field key (Regel 2).
				/* translators: %d: number of remaining settings */
				'fieldMore'    => __( '%d more settings', 'webinar-ignition' ),
				'fieldMoreOne' => __( 'one more setting', 'webinar-ignition' ),
				'pagePathBuilder' => __( 'Registration page: build it yourself in your page builder (thank-you page is created for you).', 'webinar-ignition' ),
				'resultDetails' => __( 'Details (JSON)', 'webinar-ignition' ),
				// #A1306 (0z5): a build that ended without a campaign used to close on raw tool
				// names ("wi_create_webinar: failed") or the literal "Details (JSON)" — right
				// after the agent had written "your webinar is built". Measured 2026-07-29: the
				// host asked three times for the registration link. One plain sentence instead.
				'nothingBuilt' => __( 'No webinar was created. Nothing has been saved yet.', 'webinar-ignition' ),
				/* translators: %s: reason text */
				'nothingBuiltReason' => __( 'Reason: %s', 'webinar-ignition' ),
				'nothingBuiltRetry' => __( 'Say “build it” and I will try again.', 'webinar-ignition' ),
				// #A1355: the two sentences above are about a BUILD. A plan that only changes an
				// existing webinar and applies nothing needs its own wording — "no webinar was
				// created" reads like a different failure than the one that happened, and "say
				// build it" is the wrong next step for a host who asked for a change.
				'nothingChanged' => __( 'Nothing was changed. Your webinar is exactly as it was.', 'webinar-ignition' ),
				'nothingChangedRetry' => __( 'Tell me what to change and I will try again.', 'webinar-ignition' ),
				'stepOk'       => __( 'done', 'webinar-ignition' ),
				'stepFailed'   => __( 'failed', 'webinar-ignition' ),
				'chatYou'      => __( 'You', 'webinar-ignition' ),
				'chatEditIntent' => __( 'Edit in the box below', 'webinar-ignition' ),
				'chatAgent'    => /* translators: Chat author label for the AI agent (like "You" for the user). A helper, not a spy. */ __( 'Agent', 'webinar-ignition' ),
				'chatPlanPrefix' => __( 'Plan', 'webinar-ignition' ),
				// F4 (THEMA-wi-einladungstexte-speichern-verbessern): Kanal-Untermenue + Chat-Anzeige.
				'inviteTextsLabel' => __( 'Invitation texts', 'webinar-ignition' ),
				'inviteTextsMain'  => __( 'Main', 'webinar-ignition' ),
				'inviteTextsCopy'  => __( 'Copy', 'webinar-ignition' ),
				'inviteTextsCopied' => __( 'Copied', 'webinar-ignition' ),
				'inviteTextKinds'  => array(
					'announcement' => __( 'Announcement', 'webinar-ignition' ),
					'curiosity'    => __( 'Curiosity', 'webinar-ignition' ),
					'last_call'    => __( 'Last call', 'webinar-ignition' ),
					'missed_it'    => __( 'Missed it', 'webinar-ignition' ),
				),
				// THEMA-wi-approved-texts (Tobias 2026-10-05): das Akkordeon mit den fertigen,
				// abgesegneten Texten der Kampagne (facts.approved_texts) in der Seitenleiste.
				'approvedTextsTitle'      => __( 'Webinar title', 'webinar-ignition' ),
				'approvedTextsRegistration' => __( 'Registration page', 'webinar-ignition' ),
				'approvedTextsHeadline'   => __( 'Headline', 'webinar-ignition' ),
				'approvedTextsDescription' => __( 'Description', 'webinar-ignition' ),
				'approvedTextsBullets'    => __( 'Bullets', 'webinar-ignition' ),
				'approvedTextsMails'      => __( 'Emails', 'webinar-ignition' ),
				'approvedTextsMailSignup' => __( 'Confirmation email', 'webinar-ignition' ),
				/* translators: %s: reminder number (1-5) */
				'approvedTextsMailReminder' => __( 'Email %s', 'webinar-ignition' ),
				'approvedTextsSubject'    => __( 'Subject', 'webinar-ignition' ),
				'approvedTextsCopy'       => __( 'Copy', 'webinar-ignition' ),
				'approvedTextsCopied'     => __( 'Copied', 'webinar-ignition' ),
				'approvedTextsCopyAll'    => __( 'Copy all', 'webinar-ignition' ),
				'approvedTextsInvitationRef' => __( 'Invitation texts per channel exist.', 'webinar-ignition' ),
				'pickChange'   => __( 'Select a webinar above, then describe what should change.', 'webinar-ignition' ),
				'loadingWebinars' => __( 'Loading webinars…', 'webinar-ignition' ),
				'webinarsFailed' => __( 'Could not load webinars. Type “Improve webinar 123 …” in the box instead.', 'webinar-ignition' ),
				'hcDropdownHint' => __( 'Legacy HC: agent: Gutenberg only', 'webinar-ignition' ),
				'hcImportHint' => __( 'import as new webinar', 'webinar-ignition' ),
				'placeholderImprove' => __( 'e.g. replace founders with business owners in the title', 'webinar-ignition' ),
				'placeholderCreate' => __( 'e.g. Create a webinar about morning rituals for founders…', 'webinar-ignition' ),
				// WP-3 (2026-09-05): persistenter Datenschutz-Banner bei offener Privacy-Frage.
				'privacyPendingTitle' => __( 'Privacy confirmation pending', 'webinar-ignition' ),
				'privacyManualImport' => __( 'Manual import', 'webinar-ignition' ),
				'workflowStep1'      => __( 'Type or speak', 'webinar-ignition' ),
				'workflowStep2'      => __( 'View draft', 'webinar-ignition' ),
				'workflowStep3'      => __( 'Confirm & apply', 'webinar-ignition' ),
				'createDraft'        => __( 'Create draft', 'webinar-ignition' ),
				'viewDraft'          => __( 'View draft', 'webinar-ignition' ),
				'updateDraft'        => __( 'Update draft', 'webinar-ignition' ),
				'updateWebinar'      => __( 'Update webinar', 'webinar-ignition' ),
				'confirmCreate'      => __( 'Create', 'webinar-ignition' ),
				'confirmUpdate'      => __( 'Update', 'webinar-ignition' ),
				'workflowHintInput'  => __( 'Step 1: type your request or click Speak.', 'webinar-ignition' ),
				'workflowHintPreview' => __( 'Step 2: preview the plan before anything is written.', 'webinar-ignition' ),
				'workflowHintConfirm' => __( 'Step 3: confirm to run write steps.', 'webinar-ignition' ),
				'workflowRepreview' => __( 'Text changed: preview the plan again.', 'webinar-ignition' ),
				/* translators: %s: plugin version */
				'pluginUpdatedRepreview' => __( 'Plugin updated to %s. Preview the plan again before applying.', 'webinar-ignition' ),
				/* translators: %1$s: current question number, %2$s: total questions */
				'clarifyProgress'   => __( 'Question %1$s of %2$s', 'webinar-ignition' ),
				'clarifyOther'      => __( 'Other (type your answer)', 'webinar-ignition' ),
				'clarifyOtherPlaceholder' => __( 'Your answer…', 'webinar-ignition' ),
				'clarifyContinue'   => __( 'Continue', 'webinar-ignition' ),
				'clarifySkip'       => __( 'Skip - not relevant', 'webinar-ignition' ),
				'clarifyRecommended' => __( 'Suggested for your topic', 'webinar-ignition' ),
				'clarifyDone'       => __( 'Thanks: you can confirm & apply now.', 'webinar-ignition' ),
				'clarifyRepreviewFirst' => __( 'Preview the plan again, then confirm & apply.', 'webinar-ignition' ),
				'intentSlotsTitle'  => __( 'What we understood', 'webinar-ignition' ),
				/* translators: %d: number of open text blocks */
				'intentOpenCount'   => __( '%d text block(s) still open, answer the question below.', 'webinar-ignition' ),
				'buildNow'          => __( 'Build webinar now: enough questions', 'webinar-ignition' ),
				'cartKicker'        => __( 'Draft cart', 'webinar-ignition' ),
				'cartHint'          => __( 'Uncheck anything you do not want in the final webinar. Then confirm & apply.', 'webinar-ignition' ),
				'cartDefaultTitle'  => __( 'Your webinar draft', 'webinar-ignition' ),
				'cartMailSignup'    => __( 'Confirmation email', 'webinar-ignition' ),
				/* translators: %s: reminder label */
				'cartMailReminder'  => __( 'Reminder %s', 'webinar-ignition' ),
				/* translators: %d: number of reminder emails */
				'cartReminders'     => __( '%d reminder emails', 'webinar-ignition' ),
				'cartRemindersBefore' => __( 'before the live event', 'webinar-ignition' ),
				'cartRemindersAfter' => __( 'after the live event', 'webinar-ignition' ),
				'cartRemindersDaily' => __( 'one per day before live', 'webinar-ignition' ),
				'cartThankYouMail'  => __( 'Thank-you email after live', 'webinar-ignition' ),
				'cartGapOpen'       => __( 'Still open in plan', 'webinar-ignition' ),
				'logicCheckTitle'   => __( 'Logic check', 'webinar-ignition' ),
				'gapNoticeTitle'    => __( 'Still missing from plan', 'webinar-ignition' ),
				'cartCoreExcluded'  => __( 'Include the webinar in your draft cart to apply.', 'webinar-ignition' ),
				'continueChatHint'  => __( 'Keep chatting below to refine the topic, then preview again. Your thread is saved in this session.', 'webinar-ignition' ),
				'clarifyApplyHint'  => __( 'When you confirm, the agent will:', 'webinar-ignition' ),
				'clarifyMultiHint'  => __( 'Select one or more. You can match different reminder emails.', 'webinar-ignition' ),
				/* translators: %s: suggested correction */
				'typoDidYouMean'    => __( 'Did you mean: %s?', 'webinar-ignition' ),
				/* translators: %s: corrected value */
				'typoApplied'       => __( 'Corrected to: %s', 'webinar-ignition' ),
				'tierCompareTitle' => __( 'Journey copy: Inclusive vs Plus (your prompt)', 'webinar-ignition' ),
				'tierCompareSubject' => __( 'Confirmation subject', 'webinar-ignition' ),
				'tierCompareReminder' => __( 'Reminder excerpt', 'webinar-ignition' ),
				'tierCompareUpgrade' => __( 'Upgrade to Plus', 'webinar-ignition' ),
				'tierCompareTrial'   => __( 'Plus trial · Stronger journey copy', 'webinar-ignition' ),
				'plusUnlocked'       => __( 'Plus is active. Your draft is still here. Click Preview plan to continue with Opus depth.', 'webinar-ignition' ),
				'vipUnlocked'        => __( 'Plus VIP is active. Conversion polish is unlocked. Click Preview plan to continue.', 'webinar-ignition' ),
				'checkoutNewTab'     => __( 'Checkout opens in a new tab. This wizard stays here. We will detect Plus automatically.', 'webinar-ignition' ),
				'checkoutReturn'     => __( 'After checkout you return here. Your draft stays open.', 'webinar-ignition' ),
				'plusActiveNote'     => __( 'You are on Plus. Journey copy uses Opus.', 'webinar-ignition' ),
				'ideasTrySample'     => __( 'Use this example', 'webinar-ignition' ),
				'ideasTryThis'       => __( 'Try this', 'webinar-ignition' ),
				'toolbarIdeas'       => __( 'Ideas', 'webinar-ignition' ),
				'toolbarHelp'        => __( 'Help', 'webinar-ignition' ),
				'toolbarHistory'     => __( 'History', 'webinar-ignition' ),
				'historyTitle'       => __( 'History', 'webinar-ignition' ),
				'historyHint'        => __( 'Saved for 30 days on this site. Pick a session to continue where you left off.', 'webinar-ignition' ),
				'historyNew'         => __( 'New session', 'webinar-ignition' ),
				'historyEmpty'       => __( 'No saved sessions yet. Your work is saved as you go.', 'webinar-ignition' ),
				'historyLoading'     => __( 'Loading history…', 'webinar-ignition' ),
				'historyActive'      => __( 'Current', 'webinar-ignition' ),
				'toolbarMore'        => __( 'More', 'webinar-ignition' ),
				'toolbarReset'       => __( 'Reset session', 'webinar-ignition' ),
				'toolbarDocs'        => __( 'Agent docs (llms.txt)', 'webinar-ignition' ),
				'toolbarAiStatus'    => __( 'AI status', 'webinar-ignition' ),
				'toolbarConsent'     => __( 'Learning notice', 'webinar-ignition' ),
				'toolbarHelpTitle'   => __( 'How it works', 'webinar-ignition' ),
				'toolbarPersistHint' => __( 'Reload in this tab keeps your draft, chat, and plan. Other browser tabs no longer share or overwrite it.', 'webinar-ignition' ),
				'targetNewWebinar'   => __( 'Create new', 'webinar-ignition' ),
				'targetContinueDraft' => __( 'Continue draft', 'webinar-ignition' ),
				'targetImprovePrefix' => __( 'Improve', 'webinar-ignition' ),
				'targetImportPrefix' => __( 'Import from', 'webinar-ignition' ),
				'targetSearchPlaceholder' => __( 'Search webinars…', 'webinar-ignition' ),
				'targetPickerHint'   => __( 'Leave empty to create a new webinar. Search and pick one to improve an existing campaign.', 'webinar-ignition' ),
				'targetPickerLabel'  => __( 'Target', 'webinar-ignition' ),
				'factsPanelTitle'    => __( 'Your webinar', 'webinar-ignition' ),
				'factsPanelEmpty'    => __( 'Nothing collected yet. Start chatting and the facts appear here.', 'webinar-ignition' ),
				'factsSidebarHint'   => __( 'Everything I note about your webinar lives in the panel on the right →', 'webinar-ignition' ),
				'factsReadyLabel'    => __( 'Ready to build', 'webinar-ignition' ),
				'factsBuilding'      => __( 'Building your webinar…', 'webinar-ignition' ),
				'factLabels'         => function_exists( 'wi_agent_fact_labels' ) ? wi_agent_fact_labels() : array(),
				// Anzeige-Format je Feld — die eine Quelle inc/wi-agent-facts.php
				// (wi_agent_fact_display_map). wiFactDisplayValue() verzweigt danach: Datum/Uhrzeit/
				// Zeitzone/Dauer/Sprache lokalisieren, enum ueber factValues, der Rest bleibt Text.
				'factDisplay'        => function_exists( 'wi_agent_fact_display_map' ) ? wi_agent_fact_display_map() : array(),
				// Prefix for facts.schedule when the host lets people start the evergreen webinar
				// right away, next to the recurring air times — see wiFactDisplayValue().
				'scheduleInstantAccess' => __( 'Instant access', 'webinar-ignition' ),
				// #E-013 Teil 1: the facts panel now shows the campaign's real stored start
				// time/timezone/duration (ground truth) instead of only the host's in-progress
				// conversational wish for them — these two strings say so plainly whenever the two
				// differ, or whenever the wish is not written to the campaign yet.
				/* translators: 1: the value actually stored on the campaign right now, 2: the value the host asked for in this chat, not yet saved */
				'factTruthVsWish'    => __( '%s (not saved yet, the chat says %s)', 'webinar-ignition' ),
				/* translators: %s: the value the host mentioned in this chat, not yet saved to the campaign */
				'factWishNotSaved'   => __( '%s (not saved yet)', 'webinar-ignition' ),
				// BQ (Tobias 2026-07-29): a resumed session can carry a webinar number that was
				// deleted meanwhile. The server already answers 404 for it; this is what the host
				// gets told instead of the panel quietly keeping a webinar that is not there.
				/* translators: %d: webinar id that no longer exists on this site */
				'webinarGone'        => __( 'Webinar #%d does not exist any more. It looks like it was deleted. I have taken it out of the panel. Shall we build a new one?', 'webinar-ignition' ),
				'factValues'         => function_exists( 'wi_agent_fact_value_map' ) ? wi_agent_fact_value_map() : array(),
				// §1 Punkt 6, Entscheidung 4 (Tobias 2026-11-23): Datum und Zahlen im Panel folgen
				// der HOST-Sprache, nicht der Webinar-Sprache. Dieselbe Quelle wie Punkt 1
				// (Profil, sonst Seite), keine zweite Zeitzone und keine zweite Wahrheit.
				'factLocale'         => str_replace( '_', '-', wi_agent_host_language_locale() ),
				'factHostLang'       => strtolower( substr( (string) wi_agent_host_language_locale(), 0, 2 ) ),
				// Lokalisierte Einheiten/Sprachnamen fuer die Anzeige (Formatquelle = Kampagnensprache,
				// facts.language) — wiFactDisplayValue() nutzt sie fuer duration_minutes/language_code.
				'durationUnit'       => function_exists( 'wi_agent_fact_duration_units' ) ? wi_agent_fact_duration_units() : array(),
				'languageNames'      => function_exists( 'wi_agent_fact_language_names' ) ? wi_agent_fact_language_names() : array(),
				// P3.12 sidebar edit pencils + P3.13 quote-in-chat (composer edit target).
				'factEditPencil'     => __( 'Edit', 'webinar-ignition' ),
				'editTargetLabel'    => __( 'Editing', 'webinar-ignition' ),
				'editTargetHint'     => __( 'Pick an option below or type your change.', 'webinar-ignition' ),
				/* translators: %s: field name */
				'editFieldLead'      => __( 'Change %s: pick one or type your own:', 'webinar-ignition' ),
				/* translators: %s: field name */
				'editFieldPrefill'   => __( 'Change the %s: ', 'webinar-ignition' ),
				// #E-081: your own wording stays until you say otherwise.
				/* translators: %1$s: field name, %2$s: suggested wording */
				'protectedKeptLead'  => _x( 'You wrote the %1$s yourself, so it stays. I would put it like this: %2$s', 'admin_marketing', 'webinar-ignition' ),
				'protectedTakeMine'  => _x( 'Yes, use your wording', 'admin_marketing', 'webinar-ignition' ),
				'protectedKeepHost'  => _x( 'No, keep mine', 'admin_marketing', 'webinar-ignition' ),
				/* translators: %1$s: field name, %2$s: current value */
				'editFieldPrefillValue' => __( 'Change the %1$s: %2$s', 'webinar-ignition' ),
				'editTypeLive'       => __( 'Change the format to a live webinar', 'webinar-ignition' ),
				'editTypeEvergreen'  => __( 'Change the format to an evergreen (auto) webinar', 'webinar-ignition' ),
				'editVideo100ms'     => __( 'Use the 100ms live studio for the video', 'webinar-ignition' ),
				'editVideoDaily'     => __( 'Use the Daily.co live room for the video', 'webinar-ignition' ),
				'editVideoEmbed'     => __( 'Use my own stream or a recorded video', 'webinar-ignition' ),
				'editVideoLater'     => __( 'Decide the video setup later', 'webinar-ignition' ),
				/* translators: %s: mood value */
				'editMoodTo'         => __( 'Change the mood to %s', 'webinar-ignition' ),
				/* translators: %s: language */
				'editLanguageTo'     => __( 'Switch the language to %s', 'webinar-ignition' ),
				/* translators: %s: reminder setting */
				'editRemindersTo'    => __( 'Set reminder emails to %s', 'webinar-ignition' ),
				'moodChoices'        => array(
					__( 'Calm', 'webinar-ignition' ),
					__( 'Energetic', 'webinar-ignition' ),
					__( 'Playful', 'webinar-ignition' ),
					__( 'Professional', 'webinar-ignition' ),
					__( 'Warm', 'webinar-ignition' ),
					__( 'Bold', 'webinar-ignition' ),
				),
				'languageChoices'    => array(
					__( 'German', 'webinar-ignition' ),
					__( 'English', 'webinar-ignition' ),
					__( 'Spanish', 'webinar-ignition' ),
					__( 'French', 'webinar-ignition' ),
					__( 'Italian', 'webinar-ignition' ),
					__( 'Dutch', 'webinar-ignition' ),
				),
				'quoteAction'        => __( 'Quote in chat', 'webinar-ignition' ),
				'quoteHint'          => __( 'Tip: select text in a reply to quote it in the chat.', 'webinar-ignition' ),
				'quoteTargetLabel'   => __( 'Selected from the message', 'webinar-ignition' ),
				'quotePrefix'        => __( 'About this part of your message:', 'webinar-ignition' ),
				'composerTargetClear' => __( 'Remove', 'webinar-ignition' ),
				// P3.15 blocker task list + preflight-fed tasks.
				'tasksTitle'         => __( 'To finish your webinar', 'webinar-ignition' ),
				// DIE TEILE (Tobias 2026-11-09): der laufende Auftrag, nicht die To-do-Liste.
				/* translators: heading of the panel that lists the steps of the running job. */
				'piecesTitle'        => __( 'Your plan, step by step', 'webinar-ignition' ),
				/* translators: 1: step number, 2: step label. */
				'pieceRun'           => __( 'Step %1$d: %2$s. Only this step now, the others stay as they are.', 'webinar-ignition' ),
				'tasksIntro'         => __( 'Your webinar gets built either way. These decide whether people actually get your emails and show up. Tap one and I’ll walk you through it.', 'webinar-ignition' ),
				'taskCta'            => __( 'Do this now', 'webinar-ignition' ),
				'taskDoNow'          => __( 'Let’s do this task now:', 'webinar-ignition' ),
				'taskFixNow'         => __( 'Look at it now', 'webinar-ignition' ),
				'taskScheduleLater'  => __( 'Schedule it before the webinar', 'webinar-ignition' ),
				'taskChoiceLead'     => __( 'Shall we sort this out now, or schedule it for one of the days before your webinar?', 'webinar-ignition' ),
				/* translators: %s: task description */
				'taskFixNowMsg'      => __( 'Let’s look at this now and fix it together: %s', 'webinar-ignition' ),
				/* translators: %s: scheduled days */
				'taskScheduleMsg'    => __( 'Schedule this on one of the days before the webinar starts: %s', 'webinar-ignition' ),
				// C8 — real settings/install link on a task card + a one-line chat impulse
				// when a task quietly resolves itself (host fixed it in another tab).
				'taskOpenLink'       => __( 'Open', 'webinar-ignition' ),
				// TASK-LIST EXTENSION (Tobias 2026-09-11): the interactive tick in the assistant's
				// own list (click = accepted -> the post leaves the list) and "confirm all".
				'taskConfirmTitle'   => __( 'Done — close this task', 'webinar-ignition' ),
				'taskConfirmAll'     => __( 'Confirm all', 'webinar-ignition' ),
				/* translators: %s: resolved task */
				'taskResolvedOne'    => __( 'Nice: that’s sorted now: %s', 'webinar-ignition' ),
				/* translators: %s: resolved tasks */
				'taskResolvedMany'   => __( 'Nice: these are sorted now: %s', 'webinar-ignition' ),
				'demoTask100ms'      => __( 'Set up the 100ms live studio', 'webinar-ignition' ),
				'demoTaskMp4'        => __( 'Upload your recorded MP4', 'webinar-ignition' ),
				'demoTaskRegPage'    => __( 'Build your own registration page in the page builder', 'webinar-ignition' ),
				'demoTaskRegVideo'   => __( 'Add an intro video to your registration page', 'webinar-ignition' ),
				// Mobile drawer toggle + busy build indicator.
				'factsDrawerOpen'    => __( 'Your webinar', 'webinar-ignition' ),
				'factsDrawerClose'   => __( 'Close', 'webinar-ignition' ),
				'busyWorking'        => __( 'We’re on it…', 'webinar-ignition' ),
				// #Ausweich-Chip (Tobias 2026-09-30): leerer Klick auf "Hab ich unten geschrieben"
				// im Backend-Agenten — nur die Einladung, jetzt zu tippen, kein Modell-Zug.
				'typeItBelow'        => __( 'Sure, just type it below.', 'webinar-ignition' ),
				'applyRetry'         => __( 'That didn’t go through. Let’s try that again.', 'webinar-ignition' ),
				'chatRetry'          => __( 'Try again', 'webinar-ignition' ),
				// Tobias 2026-11-13 (§9 Schritt 1): abgelaufener Nonce und abgemeldete Sitzung.
				// Der WordPress-Rohsatz ("Cookie check failed") kommt nie in den Chat; der erste
				// Fall laedt die Seite genau einmal neu, die Frage geht danach von selbst raus.
				'chatSessionRenewing' => __( 'Your session has expired. The page refreshes and your question goes through right after.', 'webinar-ignition' ),
				'chatReloadExpired'  => __( 'Your session is still expired. Reload the page, then send your question again.', 'webinar-ignition' ),
				'chatSignInExpired'  => __( 'Your sign-in has expired. Sign in again, then your question goes through.', 'webinar-ignition' ),
				'chatReloadBtn'      => __( 'Reload', 'webinar-ignition' ),
				'chatSignInBtn'      => __( 'Sign in', 'webinar-ignition' ),
				// X: the campaign state belongs next to the webinar title, in brackets — the old
				// bottom-right "Draft saved ✓" was read as the state of the WEBINAR while it only
				// meant the conversation was stored, so it goes without replacement.
				'factsStatusDraft' => __( 'Draft', 'webinar-ignition' ),
				'factsStatusPublished' => __( 'Published', 'webinar-ignition' ),
				'noAiKeyTitle'       => __( 'No AI key ready yet', 'webinar-ignition' ),
				'connectorsLink'     => __( 'Settings → Connectors', 'webinar-ignition' ),
				/* translators: %1$s: used compute units, %2$s: total compute units */
				'inclusiveQuota'     => __( 'Inclusive AI allowance: %1$s of %2$s compute units remaining.', 'webinar-ignition' ),
				'resetConfirm'       => __( 'Clear this Agent session and start fresh?', 'webinar-ignition' ),
				// P126/P2 — an honest report when the campaign already held the requested value.
				'unchangedTitle'     => __( 'Nothing to change on', 'webinar-ignition' ),
				'nothingToChange'    => __( 'It already stood that way.', 'webinar-ignition' ),
				// U — same honesty for the OTHER half: a double-click / reloaded tab resubmits the
				// identical create step, the server-side dedupe reuses the webinar it just built
				// (maybe_reuse_recent_create(), reused => true) and no second campaign exists. Saying
				// "Webinar created" a second time makes the host look for a webinar that is not there
				// — or delete the real one believing it is the copy.
				'reusedTitle'        => __( 'You already built this a moment ago', 'webinar-ignition' ),
				'reusedBody'         => __( 'Nothing new was created. This is the one you just built.', 'webinar-ignition' ),
				// P126/Regel 2 — the step bar names the real state instead of one fixed sentence.
				'actionbarChangedHere'    => __( 'Applied. This is where it changed:', 'webinar-ignition' ),
				'actionbarNothingChanged' => __( 'Nothing changed: the pages are as they were:', 'webinar-ignition' ),
				'actionbarChangedHint'    => __( 'This page changed just now', 'webinar-ignition' ),
				// P126/Punkt 7 — while a proposal is only proposed, these pages still show the OLD state.
				'actionbarPendingHint'    => __( 'Not applied yet. This page still shows the previous state', 'webinar-ignition' ),
				'openerTopic'        => __( 'I know my topic', 'webinar-ignition' ),
				'openerTopicMsg'     => __( 'I know roughly what my webinar is about. Let me tell you and then ask me what you still need.', 'webinar-ignition' ),
				'openerMaterial'     => __( 'I already have material', 'webinar-ignition' ),
				'openerMaterialMsg'  => __( 'I have a website, a page or a document about this already. Ask me for it first and work from that instead of interviewing me.', 'webinar-ignition' ),
				'openerBlank'        => __( 'I am starting from zero', 'webinar-ignition' ),
				'openerBlankMsg'     => __( 'I am starting from scratch and not sure yet. Walk me through it one small question at a time.', 'webinar-ignition' ),
				// P131/2 — the short format is a WAY IN, not a duration setting. It is
				// offered before the three openers because it answers a different
				// question: what kind of webinar, not how much material you already have.
				'shortPathTitle'     => __( 'Short and done today', 'webinar-ignition' ),
				'shortPathBody'      => __( 'Ten minutes of video, one offer, running by itself from tomorrow. Three questions, then I write your script and build the registration page, the thank-you page and the emails.', 'webinar-ignition' ),
				'shortPathBtn'       => __( 'Start the short way', 'webinar-ignition' ),
				'shortPathClassic'   => __( 'Rather the classic route. 45 to 60 minutes, with preparation? Then just start below.', 'webinar-ignition' ),
				'shortPathMsg'       => __( 'I am taking the short way: short and done today, ten minutes of video and one offer. That choice is settled, so please do not ask me short or classic again. Start with your first question.', 'webinar-ignition' ),
				'restartLink'        => __( 'Feels stuck? Start over. I keep everything you already told me', 'webinar-ignition' ),
				'restartConfirm'     => __( 'Start a fresh conversation and keep everything you already told me?', 'webinar-ignition' ),
				'restartDone'        => __( 'Fresh start: your facts are still here on the right.', 'webinar-ignition' ),
				'restartNoFacts'     => __( 'Nothing collected yet. Just start typing.', 'webinar-ignition' ),
				'emptyLeadCreateFirst' => __( 'Describe the webinar you want and I take it from there. One clear thing at a time works best.', 'webinar-ignition' ),
				'emptyLeadCreateDd'  => __( 'Leave the dropdown empty', 'webinar-ignition' ),
				'emptyLeadCreateMid' => __( ' to create a new webinar. ', 'webinar-ignition' ),
				'emptyLeadCreateSparks' => __( 'Tap a spark below', 'webinar-ignition' ),
				'emptyLeadCreateIdeas' => __( 'the full playbook lives under Ideas', 'webinar-ignition' ),
				'emptyLeadCreate'    => __( 'Leave the dropdown empty to create a new webinar. Tap a spark below. The full playbook lives under Ideas.', 'webinar-ignition' ),
				'emptyLeadImprove'   => __( 'Select a webinar above, then pick one lever below. One clear change at a time. More angles under Ideas.', 'webinar-ignition' ),
				'ideaPanels'         => array(
					'create'  => array(
						array(
							'title'   => __( 'Hook your audience', 'webinar-ignition' ),
							'summary' => __( 'Polite titles get scrolled past. Pick a fight your audience is already having.', 'webinar-ignition' ),
							'items' => array(
								array(
									'text'   => __( 'Name the enemy in your title. Titles that take a stand get more registrations than polite topic labels.', 'webinar-ignition' ),
									'sample' => __( 'Create a webinar titled "Why 90 Focused Minutes Beat 9 Busy Hours" for overwhelmed solopreneurs, conversion copy', 'webinar-ignition' ),
								),
								array(
									'text'   => __( 'Promise a transformation with a deadline, not a lecture topic. People register for outcomes they can picture.', 'webinar-ignition' ),
									'sample' => __( 'Create a webinar titled "From Inbox Chaos to Calm in 7 Days" for remote founders who start reactive, conversion copy', 'webinar-ignition' ),
								),
								array(
									'text'   => __( 'Write the topic in your audience\'s own words. The agent weaves that voice into every email of the journey.', 'webinar-ignition' ),
									'sample' => __( 'Create a webinar topic: "I\'m always behind before lunch" for remote founders, promise a 10-minute morning ritual, conversion copy', 'webinar-ignition' ),
								),
							),
						),
						array(
							'title'   => __( 'Design the show-up journey', 'webinar-ignition' ),
							'summary' => __( 'A registration is just a good intention. Reminders and offer timing make it a sale.', 'webinar-ignition' ),
							'items' => array(
								array(
									'text'   => __( 'Open minute one with their pain, not your agenda. Attendees stay when the start is about them.', 'webinar-ignition' ),
									'sample' => __( 'Create a webinar about calm evening rituals for burned-out founders, open with their pain in the topic, conversion copy', 'webinar-ignition' ),
								),
								array(
									'text'   => __( 'Two reminders before plus the one-hour nudge. Registrations without reminders are mostly good intentions.', 'webinar-ignition' ),
									'sample' => __( 'Create a webinar about morning rituals, 2 reminder emails, starts in 7 days', 'webinar-ignition' ),
								),
								array(
									'text'   => __( 'Place the offer where the aha peaks (around minute 20), not at goodbye when half the room has left.', 'webinar-ignition' ),
									'sample' => __( 'Create a webinar about evening wind-down for founders, offer CTA after 20 minutes, 100ms, 2 reminders', 'webinar-ignition' ),
								),
							),
						),
						array(
							'title'   => __( 'Launch in one sentence', 'webinar-ignition' ),
							'summary' => __( 'Who, pain, promise. One sentence, and the agent builds pages plus every email.', 'webinar-ignition' ),
							'items' => array(
								array(
									'text'   => __( 'One sentence: who, pain, promise. And the agent builds pages plus the email journey around it.', 'webinar-ignition' ),
									'sample' => __( 'Create a webinar: remote founders, pain: reactive mornings, promise: one 10-minute ritual, conversion copy', 'webinar-ignition' ),
								),
								array(
									'text'   => __( 'Turn on conversion copy so the whole journey speaks in your audience tone instead of template language.', 'webinar-ignition' ),
									'sample' => __( 'Create a webinar titled "Calm Mornings for Remote Founders" with conversion copy, 100ms, 2 reminders, starts in 7 days', 'webinar-ignition' ),
								),
								array(
									'text'   => __( 'Start in 7 days. Enough runway for reminders, close enough to feel real and worth showing up for.', 'webinar-ignition' ),
									'sample' => __( 'Create an evergreen webinar about sleep hygiene for night-shift nurses, starts in 7 days, 2 reminders', 'webinar-ignition' ),
								),
							),
						),
					),
					'improve' => array(
						array(
							'title'   => __( 'Emails that get opened', 'webinar-ignition' ),
							'summary' => __( '"Reminder: webinar tomorrow" gets archived. An open question gets opened.', 'webinar-ignition' ),
							'items' => array(
								array(
									'text'   => __( 'Turn the subject into an open question. Curiosity beats "Reminder: webinar tomorrow" on open rates.', 'webinar-ignition' ),
									'sample' => __( 'Rewrite my reminder email subjects as curiosity hooks that ask one open question', 'webinar-ignition' ),
								),
								array(
									'text'   => __( 'Give reminder 2 a tiny homework (one prep question). People who prepare for 2 minutes show up twice as often.', 'webinar-ignition' ),
									'sample' => __( 'Add one preparation question to reminder 2 so attendees arrive ready', 'webinar-ignition' ),
								),
								array(
									'text'   => __( 'One week out, sell the outcome again. Not the calendar slot. The date follows desire, not the other way around.', 'webinar-ignition' ),
									'sample' => __( 'Set reminder 1 to one week before and lead with the transformation outcome, not the date', 'webinar-ignition' ),
								),
							),
						),
						array(
							'title'   => __( 'Sharper title, stronger promise', 'webinar-ignition' ),
							'summary' => __( 'Swap "everyone" for who is really watching, specific identity converts.', 'webinar-ignition' ),
							'items' => array(
								array(
									'text'   => __( 'Swap the generic audience word for who is really watching. Specific identity converts better than "founders" or "everyone".', 'webinar-ignition' ),
									'sample' => __( 'Replace generic audience words in the webinar title with who is really watching', 'webinar-ignition' ),
								),
								array(
									'text'   => __( 'Add the payoff to the title ("… in 10 minutes a day"). A believable deadline makes the promise feel real.', 'webinar-ignition' ),
									'sample' => __( 'Append ": in 10 minutes a day" to the webinar title', 'webinar-ignition' ),
								),
								array(
									'text'   => __( 'Refresh the topic and let the conversion copy be rewritten in the new tone. One change, every email sharper.', 'webinar-ignition' ),
									'sample' => __( 'Refresh the webinar topic and update journey copy to match the new tone', 'webinar-ignition' ),
								),
							),
						),
						array(
							'title'   => __( 'Turn attention into action', 'webinar-ignition' ),
							'summary' => __( 'Buying energy peaks at the aha moment, not at goodbye. Move your CTA there.', 'webinar-ignition' ),
							'items' => array(
								array(
									'text'   => __( 'Show your checkout CTA at the aha moment (~minute 20). Buying energy peaks mid-webinar, not at goodbye.', 'webinar-ignition' ),
									'sample' => __( 'Show the Digistore checkout CTA after 20 minutes in the webinar', 'webinar-ignition' ),
								),
								array(
									'text'   => __( 'Move start to a midweek evening. Show-up rates beat Monday chaos and Friday checkout.', 'webinar-ignition' ),
									'sample' => __( 'Move the webinar start to Tuesday evening', 'webinar-ignition' ),
								),
								array(
									'text'   => __( 'Switch to 100ms and talk with the room. Answered questions are the cheapest conversion boost you have.', 'webinar-ignition' ),
									'sample' => __( 'Switch video to 100ms and add a live Q&A moment around minute 15', 'webinar-ignition' ),
								),
							),
						),
					),
				),
			),
		)
	);
	// Strang A (P6, 2026-08-17): the settings-module catalog the admin chat modal renders. Kept as
	// its own object so a syntax slip in the big wiAgent array cannot take the whole page down, and
	// so the frontend prompter can share the exact same catalog later.
	wp_localize_script(
		'wi-agent-admin',
		'wiAgentSettings',
		array(
			'modules' => ( class_exists( 'WI_Capability_Kernel' ) && method_exists( 'WI_Capability_Kernel', 'agent_settings_modules' ) )
				? WI_Capability_Kernel::agent_settings_modules()
				: array(),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'wi_agent_admin_enqueue' );

if ( ! function_exists( 'wi_agent_raw_sentence_needles' ) ) {
	/**
	 * A4 (Tobias 2026-11-14): die Rohsaetze, die der Riegel in der Blase sicher erkennen muss.
	 *
	 * WARUM UEBERSETZT: bis 4.27.156 kannte der Riegel nur englische Muster. Auf einer deutschen
	 * Seite stand "Die Cookie-Pruefung ist fehlgeschlagen" ungefiltert in der Blase. Eine deutsche
	 * Wortliste waere der falsche Weg: 26 Sprachen, und jede neue Uebersetzung waere ein neues
	 * Loch. WordPress hat diese Saetze laengst uebersetzt. Hier stehen die drei gemessenen, je als
	 * msgid und in der Sprache dieser Seite, und der Riegel prueft beide.
	 *
	 * Gemessen am 14.11.2026 in /var/www/html/wp-content/languages/de_DE.po.
	 *
	 * @return string[]
	 */
	function wi_agent_raw_sentence_needles() {
		$ids = array(
			'Cookie check failed',
			'The link you followed has expired.',
			'Sorry, you are not allowed to do that.',
		);
		// msgid => Uebersetzung aus dem Katalog dieses Plugins. Die Literale in __() sind
		// Absicht: ein Extraktor loest Variablen nicht auf, __( $id, ... ) weiter unten
		// landet deshalb in keinem POT. Ohne diese Zeilen verschwinden die drei msgids
		// beim naechsten POT-Schnitt (gemessen 21.11.2026, Lauf gegen 4.28.2).
		$own = array(
			'Cookie check failed'                    => __( 'Cookie check failed', 'webinar-ignition' ),
			'The link you followed has expired.'     => __( 'The link you followed has expired.', 'webinar-ignition' ),
			'Sorry, you are not allowed to do that.' => __( 'Sorry, you are not allowed to do that.', 'webinar-ignition' ),
		);
		$out = array();
		foreach ( $ids as $id ) {
			$candidates = array(
				// WordPress-Kernsaetze: ihre Uebersetzung liegt in "default", sofern die Seite
				// das Kernsprachpaket hat.
				(string) translate( $id, 'default' ),
				// Ohne Kernsprachpaket bleibt das leer. Deshalb stehen dieselben drei msgids
				// auch im Katalog dieses Plugins (languages/webinar-ignition.pot), und diese
				// Zeile liest die Uebersetzung von dort (Gegenpruefung Opus, 14.11.2026).
				(string) __( $id, 'webinar-ignition' ),
				// Derselbe Wert aus $own. Der Weg ueber $id allein traegt den Satz nicht in
				// den POT; diese Zeile haelt ihn dort und bleibt fuer neue ids leer.
				isset( $own[ $id ] ) ? (string) $own[ $id ] : '',
				$id,
			);
			foreach ( $candidates as $candidate ) {
				if ( '' !== $candidate ) {
					$out[] = $candidate;
				}
			}
		}
		return array_values( array_unique( $out ) );
	}
}

/**
 * Public docs URL (site root). Nginx blocks raw plugin/*.txt with 403.
 *
 * @return string
 */
function wi_agent_llms_txt_url() {
	return home_url( '/llms.txt' );
}

/**
 * Absolute path to bundled llms.txt inside the plugin.
 *
 * @return string
 */
function wi_agent_llms_txt_path() {
	$dir = defined( 'WEBINARIGNITION_PATH' ) ? WEBINARIGNITION_PATH : plugin_dir_path( dirname( __FILE__ ) );
	return trailingslashit( $dir ) . 'llms.txt';
}

/**
 * Serve llms.txt via WordPress (site root) so nginx cannot 403 the plugin file.
 */
function wi_agent_serve_llms_txt() {
	if ( is_admin() || ! wi_agent_is_enabled() ) {
		return;
	}
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$path = untrailingslashit( $path );
	$want = untrailingslashit( (string) wp_parse_url( home_url( '/llms.txt' ), PHP_URL_PATH ) );
	if ( $path !== $want && ! preg_match( '#/llms\.txt$#', $path ) ) {
		return;
	}
	$file = wi_agent_llms_txt_path();
	if ( ! is_readable( $file ) ) {
		status_header( 404 );
		nocache_headers();
		echo "llms.txt not found\n";
		exit;
	}
	status_header( 200 );
	nocache_headers();
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	echo file_get_contents( $file );
	exit;
}
add_action( 'template_redirect', 'wi_agent_serve_llms_txt', 0 );

/**
 * Also expose docs on REST for clients that prefer JSON/plain under wp-json.
 *
 * @return WP_REST_Response
 */
function wi_agent_rest_llms() {
	$file = wi_agent_llms_txt_path();
	if ( ! is_readable( $file ) ) {
		return new WP_Error( 'wi_llms_missing', __( 'llms.txt not found.', 'webinar-ignition' ), array( 'status' => 404 ) );
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	$body = file_get_contents( $file );
	$response = new WP_REST_Response( $body, 200 );
	$response->header( 'Content-Type', 'text/plain; charset=utf-8' );
	return $response;
}

/**
 * Register REST routes.
 */
function wi_agent_rest_register_routes_llms() {
	if ( ! wi_agent_is_enabled() ) {
		return;
	}
	register_rest_route( 'wi/v1', '/agent/llms.txt', array(
		'methods'             => 'GET',
		'callback'            => 'wi_agent_rest_llms',
		'permission_callback' => '__return_true',
	) );
}
add_action( 'rest_api_init', 'wi_agent_rest_register_routes_llms' );

/**
 * Render the Plan Preview admin page.
 */
function wi_agent_admin_page() {
	if ( ! current_user_can( 'manage_options' ) || ! wi_agent_is_enabled() ) {
		wp_die( esc_html__( 'The AI Agent is not available on this site.', 'webinar-ignition' ) );
	}
	// Oberflaechen-Sprache an die Browsersprache angleichen, vor der ersten Ausgabe. Beim
	// regulaeren Seitenaufbau lief wi_agent_admin_enqueue() bereits — der static guard macht
	// diesen Aufruf dann zum No-op; er deckt aber den direkten Render-Pfad ab.
	wi_agent_apply_host_language();
	wi_agent_consent_funnel_record_open();
	$remaining = function_exists( 'wi_inclusive_tokens_remaining_display' ) ? wi_inclusive_tokens_remaining_display() : ( function_exists( 'wi_inclusive_tokens_remaining' ) ? wi_inclusive_tokens_remaining() : null );
	$budget    = function_exists( 'wi_inclusive_tokens_budget' ) ? wi_inclusive_tokens_budget() : null;
	$status    = function_exists( 'wi_ai_provider_status_for_admin' ) ? wi_ai_provider_status_for_admin() : null;
	$docs_url  = wi_agent_llms_txt_url();
	$show_quota_ui = function_exists( 'wi_inclusive_tokens_show_admin_quota_ui' ) && wi_inclusive_tokens_show_admin_quota_ui();
	// Verbinden-Karte (Tobias 2026-11-09): steht der Verbinden-Hinweis an, gehoert die Karte
	// direkt unter den Hinweis — der Host verbindet an Ort und Stelle, ohne Seitenwechsel.
	// Hier gebaut, wo die anderen Template-Variablen dieser Seite entstehen, damit das Markup
	// unten nur noch ausgibt. Die Karte selbst bringt kein <form> um die Seite mit.
	// Tobias 2026-11-10: gebaut wird sie, sobald die Seite nicht verbunden ist, nicht erst bei
	// vorhandenem Hinweis. Der Hinweis kommt beim freien Kontingent naemlich erst mit der
	// Antwort, und ein leerer Slot liess den Klick auf [Seite verbinden] ins Nichts laufen.
	$wi_agent_connect_card = '';
	// Der Hinweis wird hier weiter gelesen, weil sein Lesen den Funnel-Schritt quittiert und eine
	// ueberholte Merkung aufraeumt (beides in inc/wi-agent-version-notice.php). Ob die Karte
	// offen steht, entscheidet seit Plan 39 nicht mehr sein `kind`, sondern
	// wi_agent_connect_card_reveal() weiter unten.
	if ( function_exists( 'wi_agent_version_notice' ) ) {
		wi_agent_version_notice();
	}
	if ( function_exists( 'wi_agent_connect_card_needed' ) && wi_agent_connect_card_needed() ) {
		// Kompakt: der Hinweis darueber sagt den Satz schon, die Karte bringt nur Feld und Knopf.
		$wi_connect_compact = true;
		// Tobias 2026-11-11: steht die Installation schon, ist der naechste Schritt das erneute
		// Senden an eine waehlbare Adresse, nicht ein zweiter Opt-in.
		$wi_connect_mode = ( function_exists( 'wi_agent_site_connection_state' ) && 'pending' === wi_agent_site_connection_state() ) ? 'pending' : 'capture';
		// OPTIN-49 (Tobias 2026-11-23): der Widerruf ist ein eigener Kartenkopf. Die Karte
		// erzwingt damit die Variante `fallback`, haelt den Intro-Knoten sichtbar und sperrt den
		// Kopf gegen die Nachzieher. Bei 3 von 3 verbrauchten Antworten behauptete der
		// Kontingent-Kopf sonst eine gemerkte Frage, die es nach einem Opt-out nicht gibt.
		$wi_connect_opted_out = ( function_exists( 'wi_agent_site_connection_state' ) && 'opted_out' === wi_agent_site_connection_state() );
		ob_start();
		include WEBINARIGNITION_PATH . 'UI/opt-in/wi-optin-connect-card.php';
		$wi_agent_connect_card = (string) ob_get_clean();
		$wi_connect_compact    = false;
	}
	// Plan 39 (Tobias 2026-11-17): die Karte steht im HTML, sobald sie gebraucht wird, offen ist
	// sie erst, wenn der Opt-in der naechste Schritt ist. Ein gemerktes `connect` allein deckte
	// sie beim ersten Aufbau einer frischen Seite auf, vor der ersten freien Antwort. Dieselbe
	// Funktion entscheidet hier ueber `hidden` und oben ueber `cfg.connectCardOpen`.
	$wi_agent_connect_revealed = function_exists( 'wi_agent_connect_card_reveal' ) && wi_agent_connect_card_reveal();
	// §5.9, Schritt 3 (Tobias 2026-11-23): bei freiem Kontingent steht statt nichts eine Zeile,
	// die die Karte aufdeckt. Sie traegt den bestehenden Satz aus wi_agent_connect_card_line(),
	// keinen zweiten Wortlaut, und verschwindet mit der sichtbaren Karte
	// (assets/wi-agent-admin.js, wiSyncConnectPrompt).
	$wi_agent_connect_prompt = function_exists( 'wi_agent_connect_card_prompt' ) ? (string) wi_agent_connect_card_prompt() : '';
	?>
	<div class="wrap wi-agent-wrap">
		<?php $wi_agent_consent = wi_agent_learn_consent_given(); ?>
		<div class="wi-agent-layout" data-wi-focus-root>
		<div class="wi-agent-shell">
			<?php
			// #Create-Seite = KI-Agent (Tobias 2026-09-08): Kopfzeile nur auf der STANDALONE-Seite
			// (admin.php?page=webinarignition_agent ohne wi_embed=1). Im Editor-Embed (tabAgent)
			// bleibt die Seite chromelos — dort gehört die Zeile nicht hin. Der Satz ist der alte
			// Agent-Strip-Text, jetzt als lesbare Kopfzeile der Create-Seite (default = KI), mit
			// dezenter "Manual create"-Verlinkung zum klassischen Wizard (dashboard&create).
			// Als erstes flex:0-0-auto-Kind der Shell über der Toolbar, damit es den Chat nicht
			// aus dem Viewport drängt (Shell = column flex, Stream = flex:1).
			if ( ! wi_agent_is_embed() ) :
				$wi_manual_create_url = admin_url( 'admin.php?page=webinarignition-dashboard&create' );
				$wi_show_manual_create = wi_agent_manual_create_allowed();
				?>
			<style>
				/* #Create-Seite = KI-Agent (Tobias 2026-09-08): Kopfzeile inline statt Asset-CSS —
				   wp-admin wird nie gecacht, damit ist der Look stabil (kein "schwarz auf grau",
				   sondern dunkle Schrift auf weiss). */
				.wi-create-agent-head {
					flex: 0 0 auto;
					display: flex;
					flex-wrap: wrap;
					align-items: baseline;
					justify-content: space-between;
					gap: 4px 16px;
					padding: 10px 16px 8px;
					background: #ffffff;
					border-bottom: 1px solid #dcdcde;
				}
				.wi-create-agent-head h1.wi-create-agent-head__title {
					margin: 0 !important;
					padding: 0 !important;
					font-size: 15px !important;
					font-weight: 600 !important;
					line-height: 1.4 !important;
					color: #1d2327 !important;
					box-shadow: none;
					border: 0;
				}
				.wi-create-agent-head__classic {
					margin: 0;
					font-size: 12px;
					line-height: 1.4;
					color: #50575e;
				}
				.wi-create-agent-head__classic a {
					color: #2271b1;
					text-decoration: none;
					font-weight: 600;
				}
				.wi-create-agent-head__classic a:hover,
				.wi-create-agent-head__classic a:focus {
					color: #135e96;
					text-decoration: underline;
				}
			</style>
			<div class="wi-create-agent-head" data-wi-focus-hide>
				<h1 class="wi-create-agent-head__title"><?php esc_html_e( 'Build a new webinar or improve an existing one — just tell the AI Agent in your own words.', 'webinar-ignition' ); ?></h1>
				<?php if ( $wi_show_manual_create ) : ?>
				<p class="wi-create-agent-head__classic" id="wi-create-agent-manual"><?php echo esc_html_x( 'Full AI or manual create — your webinar dreams.', 'create page header', 'webinar-ignition' ); ?>
					<a href="<?php echo esc_url( $wi_manual_create_url ); ?>"><?php esc_html_e( 'Manual create', 'webinar-ignition' ); ?> &rarr;</a>
				</p>
				<?php endif; ?>
			</div>
			<?php endif; ?>
			<div class="wi-agent-toolbar" role="toolbar" aria-label="<?php esc_attr_e( 'Agent tools', 'webinar-ignition' ); ?>">
				<div class="wi-agent-toolbar-start">
					<span id="wi-agent-session-title" class="wi-agent-session-title" hidden></span>
				</div>
				<div class="wi-agent-toolbar-end">
					<button type="button" class="wi-agent-toolbar-btn wi-agent-toolbar-btn--icon" id="wi-agent-focus-toggle" data-wi-focus-toggle title="<?php esc_attr_e( 'Focus mode', 'webinar-ignition' ); ?>" aria-label="<?php esc_attr_e( 'Focus mode', 'webinar-ignition' ); ?>">
						<span class="wi-agent-focus-icon--on" aria-hidden="true">&#9974;</span>
						<span class="wi-agent-focus-icon--off" aria-hidden="true" hidden>&#10005;</span>
						<span class="screen-reader-text"><?php esc_html_e( 'Focus mode', 'webinar-ignition' ); ?></span>
					</button>
					<button type="button" class="wi-agent-toolbar-btn wi-agent-toolbar-btn--icon wi-agent-toolbar-btn--new" id="wi-agent-toolbar-new" title="<?php esc_attr_e( 'New webinar', 'webinar-ignition' ); ?>">
						<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php esc_html_e( 'New webinar', 'webinar-ignition' ); ?></span>
					</button>
					<button type="button" class="wi-agent-toolbar-btn wi-agent-toolbar-btn--icon wi-agent-toolbar-btn--history" id="wi-agent-toolbar-history" aria-haspopup="true" aria-expanded="false" aria-controls="wi-agent-popover-history" title="<?php esc_attr_e( 'History', 'webinar-ignition' ); ?>">
						<span class="dashicons dashicons-backup" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php esc_html_e( 'History', 'webinar-ignition' ); ?></span>
					</button>
					<button type="button" class="wi-agent-toolbar-btn wi-agent-toolbar-btn--icon wi-agent-toolbar-btn--settings" id="wi-agent-toolbar-settings" title="<?php esc_attr_e( 'Settings', 'webinar-ignition' ); ?>">
						<span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php esc_html_e( 'Settings', 'webinar-ignition' ); ?></span>
					</button>
					<button type="button" class="wi-agent-toolbar-btn wi-agent-toolbar-btn--icon" id="wi-agent-toolbar-help" aria-haspopup="true" aria-expanded="false" aria-controls="wi-agent-popover-help" title="<?php esc_attr_e( 'Help', 'webinar-ignition' ); ?>">
						<span aria-hidden="true">?</span>
						<span class="screen-reader-text"><?php esc_html_e( 'Help', 'webinar-ignition' ); ?></span>
					</button>
					<button type="button" class="wi-agent-toolbar-btn wi-agent-toolbar-btn--icon" id="wi-agent-toolbar-more" aria-haspopup="true" aria-expanded="false" aria-controls="wi-agent-popover-more" title="<?php esc_attr_e( 'More', 'webinar-ignition' ); ?>">
						<span aria-hidden="true">⋯</span>
						<span class="screen-reader-text"><?php esc_html_e( 'More', 'webinar-ignition' ); ?></span>
					</button>
				</div>
			</div>

			<div id="wi-agent-popover-status" class="wi-agent-popover" role="dialog" aria-labelledby="wi-agent-popover-status-title" hidden>
				<p class="wi-agent-popover-title" id="wi-agent-popover-status-title"><?php esc_html_e( 'AI status', 'webinar-ignition' ); ?></p>
				<div id="wi-agent-popover-status-body"></div>
			</div>
			<div id="wi-agent-popover-consent" class="wi-agent-popover" role="dialog" aria-labelledby="wi-agent-popover-consent-title" hidden>
				<p class="wi-agent-popover-title" id="wi-agent-popover-consent-title"><?php esc_html_e( 'Learning notice', 'webinar-ignition' ); ?></p>
				<div id="wi-agent-consent-popover-slot">
					<?php
					// 4.27.4 Nachbesserung (Tobias 2026-11-09): das Haekchen steht immer da, nur
					// gesetzt, wenn das Lernen an ist. Es ist die einzige Stelle, an der ein
					// Gastgeber das Lernen wieder einschalten kann, wenn er es abgeschaltet hat.
					?>
					<label for="wi-agent-learn-consent" class="wi-agent-consent-popover-label">
						<input type="checkbox" id="wi-agent-learn-consent" value="1"<?php echo $wi_agent_consent ? ' checked="checked"' : ''; ?> />
						<span id="wi-agent-consent-label">
							<?php esc_html_e( 'The assistant learns from how you build, never from participant data. You can turn this off anytime in settings.', 'webinar-ignition' ); ?>
						</span>
					</label>
					<?php if ( $docs_url ) : ?>
						<p class="description"><a href="<?php echo esc_url( $docs_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Agent docs (llms.txt)', 'webinar-ignition' ); ?></a></p>
					<?php endif; ?>
				</div>
			</div>
			<div id="wi-agent-popover-ideas" class="wi-agent-popover wi-agent-popover--wide" role="dialog" aria-labelledby="wi-agent-popover-ideas-title" hidden>
				<p class="wi-agent-popover-title" id="wi-agent-popover-ideas-title"><?php esc_html_e( 'Ideas to try', 'webinar-ignition' ); ?></p>
				<div id="wi-agent-ideas" class="wi-agent-ideas"></div>
			</div>
			<div id="wi-agent-popover-help" class="wi-agent-popover" role="dialog" aria-labelledby="wi-agent-popover-help-title" hidden>
				<p class="wi-agent-popover-title" id="wi-agent-popover-help-title"><?php esc_html_e( 'How it works', 'webinar-ignition' ); ?></p>
				<ol class="wi-agent-help-steps">
					<li><?php esc_html_e( 'Type or speak', 'webinar-ignition' ); ?></li>
					<li><?php esc_html_e( 'View draft', 'webinar-ignition' ); ?></li>
					<li><?php esc_html_e( 'Confirm & apply', 'webinar-ignition' ); ?></li>
				</ol>
				<p class="description"><?php esc_html_e( 'Speak auto-detects language. Pause ~1 s to switch language in one recording.', 'webinar-ignition' ); ?></p>
				<p class="description"><?php esc_html_e( 'Reload keeps your draft, chat, and plan. Reset clears everything.', 'webinar-ignition' ); ?></p>
			</div>
			<div id="wi-agent-popover-history" class="wi-agent-popover wi-agent-popover--history" role="dialog" aria-labelledby="wi-agent-popover-history-title" hidden>
				<div class="wi-agent-history-head">
					<p class="wi-agent-popover-title" id="wi-agent-popover-history-title"><?php esc_html_e( 'History', 'webinar-ignition' ); ?></p>
					<button type="button" class="wi-agent-history-clear" id="wi-agent-history-clear" title="<?php esc_attr_e( 'Delete all sessions you created', 'webinar-ignition' ); ?>" aria-label="<?php esc_attr_e( 'Delete all sessions you created', 'webinar-ignition' ); ?>">
						<span class="dashicons dashicons-trash" aria-hidden="true"></span>
					</button>
				</div>
				<p class="wi-agent-popover-hint description"><?php esc_html_e( 'Saved for 30 days on this site. Pick a session to continue where you left off.', 'webinar-ignition' ); ?></p>
				<ul id="wi-agent-history-list" class="wi-agent-history-list" aria-live="polite"></ul>
			</div>
			<div id="wi-agent-popover-more" class="wi-agent-popover" role="dialog" aria-labelledby="wi-agent-popover-more-title" hidden>
				<p class="wi-agent-popover-title" id="wi-agent-popover-more-title"><?php esc_html_e( 'More', 'webinar-ignition' ); ?></p>
				<?php
				// 4.27.4 Nachbesserung (Tobias 2026-11-09): der Eintrag steht immer da. Ohne ihn
				// haette ein Gastgeber mit abgeschaltetem Lernen keinen Weg zurueck zum Haekchen.
				?>
				<p><button type="button" class="button-link" id="wi-agent-consent-shield" aria-haspopup="true" aria-expanded="false" aria-controls="wi-agent-popover-consent"><span class="dashicons dashicons-shield" aria-hidden="true" style="vertical-align:middle"></span> <?php esc_html_e( 'Learning notice', 'webinar-ignition' ); ?></button></p>
				<p><button type="button" class="button-link wi-agent-reset-link" id="wi-agent-reset"><?php esc_html_e( 'Reset session', 'webinar-ignition' ); ?></button></p>
				<?php if ( $docs_url ) : ?>
					<p><a href="<?php echo esc_url( $docs_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Agent docs (llms.txt)', 'webinar-ignition' ); ?></a></p>
				<?php endif; ?>
			</div>
			<div id="wi-agent-popover-target" class="wi-agent-popover wi-agent-popover--target" role="dialog" aria-labelledby="wi-agent-popover-target-title" hidden>
				<p class="wi-agent-popover-title" id="wi-agent-popover-target-title"><?php esc_html_e( 'Create new or improve existing', 'webinar-ignition' ); ?></p>
				<p class="wi-agent-popover-hint description"><?php esc_html_e( 'Leave empty to create a new webinar. Search and pick one to improve an existing campaign.', 'webinar-ignition' ); ?></p>
				<label for="wi-agent-target" class="screen-reader-text"><?php esc_html_e( 'Create new or improve existing webinar', 'webinar-ignition' ); ?></label>
				<select id="wi-agent-target">
					<option value=""><?php esc_html_e( 'Create new webinar: ', 'webinar-ignition' ); ?></option>
				</select>
			</div>

			<div class="wi-agent-stream">
				<?php /* Versions-Gate (Tobias 2026-10-15): eigener Container AUSSERHALB des Threads und
				        VOR der Start-Flaeche. Der Banner darf nicht als Nachricht zaehlen (sonst sperrt er
				        den Ziel-Knopf und versteckt die Start-Flaeche) und muss beim Neuaufbau des Verlaufs
				        ueberleben. Vor der Start-Flaeche, damit er auch im leeren Zustand OBEN steht
				        (Pruefer-Fund §NEU 4: dahinter schob ihn der Auto-Abstand an die Unterkante).
				        Gefuellt von wiRenderVersionBanner() im JS. */ ?>
				<div id="wi-agent-version-banner" class="wi-agent-version-banner-slot" aria-live="polite"></div>
				<?php
				// E2 (Tobias 2026-11-09): die Startkarte im Chat. Fuenf Quellen, die der Agent
				// WIRKLICH lesen kann, als erste Nachricht: Datei, Link, eigene Seite, bestehendes
				// Webinar, Sprache. Die Seitenliste steht serverseitig hier, damit der Klick ohne
				// Netzwerk auskommt (gleiche Liste wie die Startseite: 8 zuletzt geaenderte Seiten).
				$wi_start_pages = array();
				if ( function_exists( 'get_pages' ) ) {
					$wi_start_pages = get_pages(
						array(
							'post_status' => 'publish',
							'number'      => 8,
							'sort_column' => 'post_modified',
							'sort_order'  => 'DESC',
						)
					);
					$wi_start_pages = is_array( $wi_start_pages ) ? $wi_start_pages : array();
				}
				$wi_start_flame = ( defined( 'WEBINARIGNITION_URL' ) ? WEBINARIGNITION_URL : plugin_dir_url( dirname( __FILE__ ) ) ) . 'images/logo-avatar.png';
				?>
				<div id="wi-agent-empty" class="wi-agent-empty">
					<div class="wi-agent-startcard">
					<div class="wi-agent-startcard__head">
						<img class="wi-agent-startcard__avatar" src="<?php echo esc_url( $wi_start_flame ); ?>" alt="" width="26" height="26" />
						<p class="wi-agent-empty-kicker"><?php esc_html_e( 'WI Agent', 'webinar-ignition' ); ?></p>
					</div>
					<h2 class="wi-agent-empty-title"><?php esc_html_e( 'What should we shape?', 'webinar-ignition' ); ?></h2>
					<p class="wi-agent-empty-lead" id="wi-agent-empty-lead"><?php esc_html_e( 'Improve an existing webinar or describe a new one. One clear change at a time works best.', 'webinar-ignition' ); ?></p>
					<div class="wi-agent-startcard__sources" id="wi-agent-startcard-sources">
						<p class="wi-agent-startcard__sources-head"><?php esc_html_e( 'Hand me what you already have:', 'webinar-ignition' ); ?></p>
						<div class="wi-agent-startcard__row">
							<button type="button" class="wi-agent-src" id="wi-agent-src-file" title="<?php esc_attr_e( 'Attach a file or drop it here. Read into the context below.', 'webinar-ignition' ); ?>">
								<span class="dashicons dashicons-paperclip" aria-hidden="true"></span><?php esc_html_e( 'File', 'webinar-ignition' ); ?>
							</button>
							<button type="button" class="wi-agent-src" id="wi-agent-src-link" title="<?php esc_attr_e( 'Paste a link to your own page', 'webinar-ignition' ); ?>">
								<span class="dashicons dashicons-admin-links" aria-hidden="true"></span><?php esc_html_e( 'Link', 'webinar-ignition' ); ?>
							</button>
							<?php if ( ! empty( $wi_start_pages ) ) : ?>
							<button type="button" class="wi-agent-src" id="wi-agent-src-page" aria-expanded="false" aria-controls="wi-agent-src-pages" title="<?php esc_attr_e( 'Pick one of your pages and I read it with you', 'webinar-ignition' ); ?>">
								<span class="dashicons dashicons-admin-page" aria-hidden="true"></span><?php esc_html_e( 'Own page', 'webinar-ignition' ); ?>
							</button>
							<?php endif; ?>
							<button type="button" class="wi-agent-src" id="wi-agent-src-past" aria-haspopup="true" aria-expanded="false" aria-controls="wi-agent-popover-target" title="<?php esc_attr_e( 'Pick a webinar you already run, and I read it as the example.', 'webinar-ignition' ); ?>">
								<span class="dashicons dashicons-list-view" aria-hidden="true"></span><?php esc_html_e( 'Existing webinar', 'webinar-ignition' ); ?>
							</button>
							<button type="button" class="wi-agent-src" id="wi-agent-src-speak" title="<?php esc_attr_e( 'Speak: record now, then it is written into the box.', 'webinar-ignition' ); ?>">
								<span class="dashicons dashicons-microphone" aria-hidden="true"></span><?php esc_html_e( 'Speak', 'webinar-ignition' ); ?>
							</button>
						</div>
						<?php if ( ! empty( $wi_start_pages ) ) : ?>
						<div class="wi-agent-startcard__pages" id="wi-agent-src-pages" hidden>
							<p class="wi-agent-startcard__pages-title"><?php esc_html_e( 'Pick a page, I read it with you:', 'webinar-ignition' ); ?></p>
							<?php foreach ( $wi_start_pages as $wi_start_page ) : ?>
								<?php
								$wi_start_page_url = get_permalink( $wi_start_page );
								if ( ! is_string( $wi_start_page_url ) || '' === $wi_start_page_url ) {
									continue;
								}
								?>
								<button type="button" class="wi-agent-startcard__page" data-url="<?php echo esc_url( $wi_start_page_url ); ?>"><?php echo esc_html( get_the_title( $wi_start_page ) ); ?></button>
							<?php endforeach; ?>
						</div>
						<?php endif; ?>
						<p class="wi-agent-startcard__drop"><?php esc_html_e( 'Or drag a file anywhere into this window.', 'webinar-ignition' ); ?></p>
					</div>
					<details class="wi-agent-startcard__scope">
						<summary class="wi-agent-startcard__scope-summary"><?php esc_html_e( 'What I build, and what stays yours', 'webinar-ignition' ); ?></summary>
						<div class="wi-agent-empty-scope">
							<div class="wi-agent-empty-scope__col">
								<p class="wi-agent-empty-scope__head"><?php esc_html_e( 'I take care of', 'webinar-ignition' ); ?></p>
								<p class="wi-agent-empty-scope__body"><?php esc_html_e( 'Registration page, thank-you page and every reminder email. Written, not templated. Plus times, links and the technical wiring.', 'webinar-ignition' ); ?></p>
							</div>
							<div class="wi-agent-empty-scope__col">
								<p class="wi-agent-empty-scope__head"><?php esc_html_e( 'Stays with you', 'webinar-ignition' ); ?></p>
								<p class="wi-agent-empty-scope__body"><?php esc_html_e( 'Your voice, your video, and what you actually teach. I suggest the flow, you record it.', 'webinar-ignition' ); ?></p>
							</div>
						</div>
					</details>
					<div id="wi-agent-choice" class="wi-agent-choice" hidden>
						<p class="wi-agent-choice__text"><?php esc_html_e( 'First things first: create a brand new webinar, or improve one you already have?', 'webinar-ignition' ); ?></p>
						<div class="wi-agent-choice__actions">
							<button type="button" class="button button-primary wi-agent-choice__btn" id="wi-agent-choice-new"><?php esc_html_e( 'Create a new webinar', 'webinar-ignition' ); ?></button>
							<button type="button" class="button button-primary wi-agent-choice__btn" id="wi-agent-choice-existing"><?php esc_html_e( 'Improve an existing one', 'webinar-ignition' ); ?></button>
						</div>
					</div>
					<?php /* B1 (Tobias 2026-10-05): "Schnellstart / Kurz und heute erledigt" entfernt — der Knopf hatte
					        nichts dahinter und drehte sich im Kreis mit den Fragen. Es gibt keinen Shortcut-Knopf.
					        Der einzige Schnellstart ist: die Daten sind fertig, dann geht es schnell. Beweis:
					        im Backend-Agent sichtbar gemacht. Siehe syncShortPath()-Entfernung in wi-agent-admin.js. */ ?>
					<p class="wi-agent-empty-start" id="wi-agent-empty-start"><?php esc_html_e( 'Easiest start: tell me what your webinar is about and who you help. Or hand me something you already wrote.', 'webinar-ignition' ); ?></p>
					<div id="wi-agent-empty-openers" class="wi-agent-empty-openers" aria-label="<?php esc_attr_e( 'Ways to start', 'webinar-ignition' ); ?>"></div>
					<div id="wi-agent-empty-chips" class="wi-agent-empty-chips" aria-label="<?php esc_attr_e( 'Example prompts', 'webinar-ignition' ); ?>"></div>
					<?php
					// E4 (Tobias 2026-11-09): der eigene KI-Chat gehoert UNTEN hin, mit einem Satz
					// Grund, nicht als Hauptweg. Wer dort schon schreibt, hat Material; fuer alle
					// anderen waere der Link hier oben eine Ablenkung. Keine Behauptung zur
					// Anmeldung (OAuth-Huerde nicht gemessen). Tracking an jedem ausgehenden Link.
					$wi_agent_connect_url = add_query_arg(
						array(
							'utm_source'   => 'plugin',
							'utm_medium'   => 'in_app',
							'utm_campaign' => 'chatgpt_connect',
							'src'          => 'agent-startcard',
						),
						'https://mcp.webinarignition.com/ways'
					);
					?>
					<p class="wi-agent-startcard__connect">
						<?php esc_html_e( 'If you already write in ChatGPT or Claude, connect it, then your material comes along.', 'webinar-ignition' ); ?>
						<a href="<?php echo esc_url( $wi_agent_connect_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'How the connection works', 'webinar-ignition' ); ?></a>
					</p>
					</div>
				</div>
				<div id="wi-agent-thread" aria-live="polite"></div>
				<?php /* Verbinden-Karte (Tobias 2026-11-09, Stelle korrigiert 2026-11-16, B1):
				        derselbe Slot-Gedanke wie beim Banner: AUSSERHALB des Threads, damit ein
				        Verlaufs-Neuaufbau sie nicht wegwirft. Sie steht aber HINTER dem Thread,
				        nicht davor: vorher lag sie im DOM ueber Startkarte und Verlauf, und die
				        Zeile der vierten Frage erschien damit ueber Frage 1 statt unter der
				        letzten Antwort. Gefuellt und aufgedeckt wird sie im JS. */ ?>
				<div id="wi-agent-connect-card-slot" class="wi-agent-connect-card-slot"<?php echo $wi_agent_connect_revealed ? "" : " hidden"; ?>><?php echo $wi_agent_connect_card; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bereits gerendertes, escaped Markup aus UI/opt-in/wi-optin-connect-card.php. ?></div>
				<div id="wi-agent-draft-cart" class="wi-agent-draft-cart" hidden></div>
				<div id="wi-agent-plan"></div>
				<div id="wi-agent-clarify" class="wi-agent-clarify" aria-live="polite"></div>
				<div id="wi-agent-result"></div>
				<div id="wi-agent-status"></div>
				<div id="wi-agent-mic-progress" hidden role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
					<span class="wi-agent-mic-progress-label"></span>
					<span class="wi-agent-mic-progress-track"><span class="wi-agent-mic-progress-bar"></span></span>
				</div>
			</div>

			<?php // §5.9, Schritt 3 (Tobias 2026-11-23): bei freiem Kontingent die Zeile statt nichts. Das Markup ist in wi_agent_connect_card_prompt() escaped. ?>
			<?php if ( '' !== $wi_agent_connect_prompt ) : ?>
				<?php echo $wi_agent_connect_prompt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in wi_agent_connect_card_prompt(). ?>
			<?php endif; ?>

			<div class="wi-agent-dock">
				<div id="wi-agent-actionbar" class="wi-agent-actionbar" hidden aria-label="<?php esc_attr_e( 'Review your webinar', 'webinar-ignition' ); ?>"></div>
				<div class="wi-agent-composer" id="wi-agent-composer">
					<div class="wi-agent-dropzone" id="wi-agent-dropzone" aria-hidden="true"><span class="dashicons dashicons-upload" aria-hidden="true"></span><span class="wi-agent-dropzone__text"><?php esc_html_e( 'Drop your text or file to add it to the context', 'webinar-ignition' ); ?></span></div>
					<div class="wi-agent-composer-target" id="wi-agent-composer-target" hidden aria-live="polite"></div>
					<!-- Pending image thumbnails (THEMA-agent-bilder): rendered by wiRenderPendingImages()
						 in assets/wi-agent-admin.js. Lives over the textarea so the host SEES what rides
						 along when he sends. -->
					<div id="wi-agent-attachments" class="wi-agent-attachments" hidden aria-live="polite"></div>
					<label for="wi-agent-intent" class="screen-reader-text"><?php esc_html_e( 'Your request', 'webinar-ignition' ); ?></label>
					<textarea id="wi-agent-intent" rows="2" data-wi-focus-composer placeholder="<?php esc_attr_e( 'Ask anything about your webinar…', 'webinar-ignition' ); ?>"></textarea>
					<?php if ( wi_agent_stt_compare_enabled() ) : ?>
					<div id="wi-agent-stt-compare" class="wi-agent-stt-compare" hidden>
						<div class="wi-agent-stt-compare-col">
							<div class="wi-agent-stt-compare-head">
								<strong><?php esc_html_e( 'Web Speech API (live)', 'webinar-ignition' ); ?></strong>
								<button type="button" class="button-link" id="wi-agent-stt-use-webspeech"><?php esc_html_e( 'Use Web Speech result', 'webinar-ignition' ); ?></button>
							</div>
							<div id="wi-agent-stt-compare-webspeech" class="wi-agent-stt-compare-out" aria-live="polite"></div>
						</div>
						<div class="wi-agent-stt-compare-col">
							<div class="wi-agent-stt-compare-head">
								<strong><?php esc_html_e( 'Whisper.js (after stop)', 'webinar-ignition' ); ?></strong>
								<button type="button" class="button-link" id="wi-agent-stt-use-whisper"><?php esc_html_e( 'Use Whisper result', 'webinar-ignition' ); ?></button>
							</div>
							<div id="wi-agent-stt-compare-whisper" class="wi-agent-stt-compare-out" aria-live="polite"></div>
						</div>
					</div>
					<?php endif; ?>
					<div class="wi-agent-composer-bar">
						<div class="wi-agent-composer-pills">
							<button type="button" class="wi-agent-pill" id="wi-agent-ideas-pill" aria-haspopup="true" aria-expanded="false" aria-controls="wi-agent-popover-ideas"><?php esc_html_e( 'Ideas', 'webinar-ignition' ); ?></button>
							<div class="wi-agent-target-pill-wrap">
								<button type="button" class="wi-agent-pill wi-agent-pill--target" id="wi-agent-target-pill" aria-haspopup="true" aria-expanded="false" aria-controls="wi-agent-popover-target">
									<span class="wi-agent-pill__prefix"><?php esc_html_e( 'Target', 'webinar-ignition' ); ?>:</span>
									<span id="wi-agent-target-pill-label"><?php esc_html_e( 'Create new', 'webinar-ignition' ); ?></span>
								</button>
							</div>
						</div>
						<div class="wi-agent-composer-actions">
							<input type="file" id="wi-agent-upload-input" class="wi-agent-upload-input" accept=".txt,.md,.markdown,.csv,.tsv,.json,.log,.rtf,.html,.htm,.xml,.yml,.yaml,text/*,image/png,image/jpeg,image/webp,image/gif,.png,.jpg,.jpeg,.webp,.gif,.pdf,.docx,.pptx,.xlsx,.odt,.ods,.odp,application/pdf,text/plain,text/csv,text/markdown,text/html,application/rtf" hidden />
							<button type="button" class="wi-agent-pill wi-agent-pill--upload" id="wi-agent-upload" title="<?php esc_attr_e( 'Attach a file or drop it here. Read into the context below.', 'webinar-ignition' ); ?>">
								<span class="dashicons dashicons-paperclip" aria-hidden="true"></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Attach a file', 'webinar-ignition' ); ?></span>
							</button>
							<!--
							ENTFURNT (Tobias 2026-09-13): der Workflow-Knopf #wi-agent-preview
							("Entwurf erstellen" / "Entwurf ansehen" / "Entwurf aktualisieren" /
							"Webinar aktualisieren") ist weg. Der Agent führt das Gespräch und sagt
							selbst, wann er das Webinar erstellen kann — der Host braucht daneben
							keinen zweiten, manuellen Bau-Knopf. Der Senden-Knopf (#wi-agent-send)
							und Enter bleiben der eine Weg. Alle JS-Zugriffe auf #wi-agent-preview
							sind null-sicher (if (previewBtn) / wiSetOneBtnBusy-Guard), deshalb
							bricht nichts, wenn das Element fehlt.
							-->
							<button type="button" class="button" id="wi-agent-confirm" disabled hidden><?php esc_html_e( 'Create', 'webinar-ignition' ); ?></button>
							<button type="button" class="wi-agent-send" id="wi-agent-send" hidden title="<?php esc_attr_e( 'Send: or press Enter', 'webinar-ignition' ); ?>">
								<span class="dashicons dashicons-arrow-up-alt" aria-hidden="true"></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Send', 'webinar-ignition' ); ?></span>
							</button>
							<!-- E-030/E-032/E-039 rebuild (2026-08-27, Tobias: "Spracherkennung auf ein
								 Icon reduzieren", "alles in einem Icon", "in einer Linie"): the whole
								 dictation surface is now ONE compact control — a round mic icon that
								 starts recording immediately (with the saved method + language) and a
								 tiny caret next to it that opens a small dropdown with exactly the two
								 available methods ("Web Speech" / "Record, then write it down"), each
								 with its own language submenu (Automatic first, then the full
								 wi_agent_mic_lang_choices() list). The method/language choices are
								 rendered HERE in PHP so there is a single source of truth; the JS in
								 wi-agent-admin.js only wires clicks and persists the selection. -->
							<span class="wi-agent-mic" id="wi-agent-mic-wrap">
								<button type="button" class="wi-agent-pill wi-agent-pill--mic wi-agent-mic__go" id="wi-agent-mic-go" title="<?php esc_attr_e( 'Speak: record now, then it is written into the box.', 'webinar-ignition' ); ?>" aria-label="<?php esc_attr_e( 'Speak', 'webinar-ignition' ); ?>" aria-pressed="false">
									<span class="dashicons dashicons-microphone" aria-hidden="true"></span>
								</button>
								<button type="button" class="wi-agent-mic__caret" id="wi-agent-mic-caret" aria-haspopup="true" aria-expanded="false" aria-controls="wi-agent-mic-menu" title="<?php esc_attr_e( 'Dictation method and language', 'webinar-ignition' ); ?>" aria-label="<?php esc_attr_e( 'Dictation method and language', 'webinar-ignition' ); ?>">
									<span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
								</button>
								<div class="wi-agent-mic-menu" id="wi-agent-mic-menu" hidden>
									<p class="wi-agent-mic-menu__head"><?php esc_html_e( 'Dictate with', 'webinar-ignition' ); ?></p>
<?php foreach ( wi_agent_mic_method_choices() as $wi_mic_method_id => $wi_mic_method ) : ?>
									<?php $wi_mic_method_server_locked = ( false === $wi_mic_method['available'] ); ?>
									<div class="wi-agent-mic-menu__method<?php echo $wi_mic_method_server_locked ? ' is-disabled' : ''; ?>" data-method="<?php echo esc_attr( $wi_mic_method_id ); ?>"<?php echo $wi_mic_method_server_locked ? '' : ' data-voice-gated="1"'; ?>>
<?php if ( ! $wi_mic_method_server_locked ) : ?>
										<button type="button" class="wi-agent-mic-menu__method-btn" data-method="<?php echo esc_attr( $wi_mic_method_id ); ?>" aria-expanded="false" title="<?php echo esc_attr( $wi_mic_method['hint'] ); ?>">
											<span class="wi-agent-mic-menu__check" aria-hidden="true"></span>
											<span class="wi-agent-mic-menu__label"><?php echo esc_html( $wi_mic_method['label'] ); ?></span>
											<span class="wi-agent-mic-menu__caret" aria-hidden="true">&#9656;</span>
										</button>
										<div class="wi-agent-mic-menu__langs" data-method="<?php echo esc_attr( $wi_mic_method_id ); ?>" hidden>
											<button type="button" class="wi-agent-mic-menu__lang" data-lang="" title="<?php esc_attr_e( 'Uses your browser\'s own language, or the closest one it understands.', 'webinar-ignition' ); ?>">
												<span class="wi-agent-mic-menu__check" aria-hidden="true"></span><?php esc_html_e( 'Automatic', 'webinar-ignition' ); ?>
											</button>
<?php foreach ( wi_agent_mic_lang_choices() as $wi_mic_lang_code => $wi_mic_lang_label ) : ?>
											<button type="button" class="wi-agent-mic-menu__lang" data-lang="<?php echo esc_attr( $wi_mic_lang_code ); ?>">
												<span class="wi-agent-mic-menu__check" aria-hidden="true"></span><?php echo esc_html( strtoupper( $wi_mic_lang_code ) . ' — ' . $wi_mic_lang_label ); ?>
											</button>
<?php endforeach; ?>
										</div>
										<?php /* S3: Grund und Handgriff der gesperrten Methode, VOR dem Klick gefuellt von assets/wi-agent-admin.js (wiMicApplyVoiceGuide) aus wiVoice.guide(). */ ?>
										<span class="wi-agent-mic-menu__reason" role="status" hidden></span>
<?php else : ?>
										<span class="wi-agent-mic-menu__check" aria-hidden="true"></span>
										<span class="wi-agent-mic-menu__label"><?php echo esc_html( $wi_mic_method['label'] . ' — ' . $wi_mic_method['unavailable_reason'] ); ?></span>
<?php endif; ?>
									</div>
<?php endforeach; ?>
								</div>
							</span>
						</div>
					</div>
				</div>
			</div>
			<?php
			// E2 (Tobias 2026-11-09): der Drop-Schleier liegt ueber dem GANZEN Chat, nicht nur
			// ueber dem Feld. Er ist ein Kind der Shell (position: relative), liegt also ueber
			// Verlauf und Dock, und wird nur waehrend eines echten Datei-Ziehens aufgedeckt
			// (initAgentUpload in assets/wi-agent-admin.js). aria-hidden bleibt, weil er nichts
			// anklickbares enthaelt: die Datei faellt auf den Chat, nicht auf einen Knopf.
			?>
			<div class="wi-agent-dropveil" id="wi-agent-dropveil" hidden aria-hidden="true">
				<div class="wi-agent-dropveil__box">
					<span class="dashicons dashicons-upload" aria-hidden="true"></span>
					<p class="wi-agent-dropveil__title"><?php esc_html_e( 'Drop it. I read it with you.', 'webinar-ignition' ); ?></p>
					<p class="wi-agent-dropveil__hint"><?php esc_html_e( 'Text, PDF, Word, a table or a picture. It becomes material, not a finished webinar.', 'webinar-ignition' ); ?></p>
				</div>
			</div>
		</div>
		<aside class="wi-agent-facts-panel" id="wi-agent-facts-panel" aria-label="<?php esc_attr_e( 'Your webinar so far', 'webinar-ignition' ); ?>">
			<div class="wi-agent-facts-panel__head">
				<h2 class="wi-agent-facts-panel__title"><?php esc_html_e( 'Your webinar', 'webinar-ignition' ); ?></h2>
			</div>
			<?php
			/*
			 * ACCORDION (Tobias 2026-08-27, "Das muss zugeklappt sein … Fakten und To-do-Liste
			 * als Akkordeons wechseln"): the panel body is now two <details> sections you switch
			 * between — the to-do list ("To finish your webinar") on TOP, the facts below. The
			 * to-do section starts COLLAPSED (only its header + open-task count shows), so on a
			 * low screen the facts stay readable; opening one section closes the other, so the
			 * to-dos never shove the facts out of view again (the exact failure the old stacked
			 * layout caused). The to-do section is hidden entirely when there is nothing to do.
			 */
			?>
			<div class="wi-agent-facts-accordion">
				<!-- DIE TEILE (Tobias 2026-11-09): der laufende Auftrag, oben und aufgeklappt,
				     solange es Teile gibt. Anders als die To-do-Liste darunter verschwindet
				     ein erledigter Teil nicht, er bleibt als Fortschritt stehen. -->
				<details class="wi-agent-facts-acc wi-agent-facts-acc--pieces" id="wi-agent-pieces-acc" open hidden>
					<summary class="wi-agent-facts-acc__head">
						<?php /* translators: heading of the panel that lists the steps of the running job. */ ?>
						<span class="wi-agent-facts-acc__label"><?php esc_html_e( 'Your plan, step by step', 'webinar-ignition' ); ?></span>
						<span class="wi-agent-facts-acc__count" id="wi-agent-pieces-count" hidden></span>
						<span class="wi-agent-facts-acc__caret" aria-hidden="true"></span>
					</summary>
					<div class="wi-agent-facts-acc__body">
						<div class="wi-agent-facts-panel__pieces" id="wi-agent-pieces" hidden aria-label="<?php /* translators: accessible name of the list of the running job's steps (screen readers only). */ esc_attr_e( 'Steps of this job', 'webinar-ignition' ); ?>"></div>
					</div>
				</details>
				<!-- To-do list accordion — top, collapsed by default, count badge, hidden when empty. -->
				<details class="wi-agent-facts-acc wi-agent-facts-acc--tasks" id="wi-agent-tasks-acc">
					<summary class="wi-agent-facts-acc__head">
						<span class="wi-agent-facts-acc__label"><?php esc_html_e( 'To finish your webinar', 'webinar-ignition' ); ?></span>
						<span class="wi-agent-facts-acc__count" id="wi-agent-tasks-count" hidden></span>
						<span class="wi-agent-facts-acc__caret" aria-hidden="true"></span>
					</summary>
					<div class="wi-agent-facts-acc__body">
						<div class="wi-agent-facts-panel__tasks" id="wi-agent-tasks" hidden aria-label="<?php esc_attr_e( 'Open tasks for this webinar', 'webinar-ignition' ); ?>"></div>
					</div>
				</details>
				<!-- Facts accordion — primary content, expanded by default. -->
				<details class="wi-agent-facts-acc wi-agent-facts-acc--facts" id="wi-agent-facts-acc" open>
					<summary class="wi-agent-facts-acc__head">
						<span class="wi-agent-facts-acc__label"><?php esc_html_e( 'Facts', 'webinar-ignition' ); ?></span>
						<span class="wi-agent-facts-acc__caret" aria-hidden="true"></span>
					</summary>
					<div class="wi-agent-facts-acc__body">
						<?php
						/*
						 * BAROMETER (Tobias 2026-08-13: "es gab auch kein barometer test. also ran und promter ins
						 * plugin"). Four calm stages instead of a percentage - Tobias 2026-07-30 on why it exists at
						 * all: "ein Grund weiterzumachen mit den nervigen Fragen". It sits ABOVE the facts, because it
						 * is about the texts those facts will produce, not about the facts themselves.
						 *
						 * Hidden until the first real estimate arrives (wiRenderQualityBarometer() in
						 * assets/wi-agent-admin.js) - an empty scale on a fresh page would read like a zero score.
						 * The stages are clickable: Tobias 2026-07-30, "er bewertet, bis er selbst waehlt" - one click
						 * freezes the host's own judgement and stops the automatic estimate, the button underneath
						 * hands it back. Same four stage keys as the public workshop page, so one conversation means
						 * the same thing on both surfaces.
						 */
						?>
						<div class="wi-agent-quality" id="wi-agent-quality" hidden>
 							<p class="wi-agent-quality__title">
 								<?php esc_html_e( 'Barometer: how much do your texts already sound like you?', 'webinar-ignition' ); ?>
 								<span class="wi-agent-quality__help" tabindex="0" title="<?php esc_attr_e( 'I estimate this automatically. If you see it differently, just pick a stage yourself. Then your judgment counts.', 'webinar-ignition' ); ?>" aria-label="<?php esc_attr_e( 'I estimate this automatically. If you see it differently, just pick a stage yourself. Then your judgment counts.', 'webinar-ignition' ); ?>">?</span>
 							</p>
 							<!-- G6 (2026-09-08, Pruefer-Befund, Diktat Tobias): die kollabierte Einzeile zeigt
 							     Titel + den AKTUELLEN Status als Badge, nicht erst bei Hover. Gefuellt von
 							     wiRenderQualityBarometer() (assets/wi-agent-admin.js). -->
 							<span class="wi-agent-quality__current" id="wi-agent-quality-current" hidden></span>
							<div class="wi-agent-quality__stages" id="wi-agent-quality-stages" role="group" aria-label="<?php esc_attr_e( 'Text quality stages', 'webinar-ignition' ); ?>">
								<span class="wi-agent-quality__stage" data-stage="grundgeruest" role="button" tabindex="0"><?php esc_html_e( 'Foundation', 'webinar-ignition' ); ?></span>
								<span class="wi-agent-quality__stage" data-stage="brauchbar" role="button" tabindex="0"><?php esc_html_e( 'Usable', 'webinar-ignition' ); ?></span>
								<span class="wi-agent-quality__stage" data-stage="persoenlich" role="button" tabindex="0"><?php esc_html_e( 'Personal', 'webinar-ignition' ); ?></span>
								<span class="wi-agent-quality__stage" data-stage="trifft" role="button" tabindex="0"><?php esc_html_e( 'Sounds like you', 'webinar-ignition' ); ?></span>
							</div>
							<p class="wi-agent-quality__mode" id="wi-agent-quality-mode" hidden><?php esc_html_e( 'You picked this stage yourself. It will not change on its own anymore.', 'webinar-ignition' ); ?></p>
							<p class="wi-agent-quality__next" id="wi-agent-quality-next"></p>
							<button type="button" class="wi-agent-quality__auto" id="wi-agent-quality-auto" hidden><?php esc_html_e( 'Let it estimate automatically again', 'webinar-ignition' ); ?></button>
						</div>
						<div class="wi-agent-facts-panel__body" id="wi-agent-facts-body" aria-live="polite">
							<p class="wi-agent-facts-empty"><?php esc_html_e( 'Nothing collected yet. Start chatting and the facts appear here.', 'webinar-ignition' ); ?></p>
						</div>
						<div class="wi-agent-facts-panel__instinct" id="wi-agent-instinct" hidden></div>
					</div>
				</details>
				<!--
				Einladungstexte accordion (P6, 2026-09-08, Tobias UX-Runde): der im Prompter
				freigegebene Einladungstext (facts.accepted_invitation) ist hier sichtbar —
				als eigenes Akkordeon, gefuellt von wiRenderInviteAccordion() in
				assets/wi-agent-admin.js. Startet hidden, bis ein Text ankommt.
				-->
				<details class="wi-agent-facts-acc wi-agent-facts-acc--invites" id="wi-agent-invites-acc">
					<summary class="wi-agent-facts-acc__head">
						<span class="wi-agent-facts-acc__label"><?php esc_html_e( 'Invitation texts', 'webinar-ignition' ); ?></span>
						<span class="wi-agent-facts-acc__caret" aria-hidden="true"></span>
					</summary>
					<div class="wi-agent-facts-acc__body">
						<div class="wi-agent-facts-panel__invites" id="wi-agent-invites" hidden></div>
					</div>
				</details>
				<!--
				THEMA-wi-approved-texts (Tobias 2026-10-05): die FERTIGEN, ABGESEGNETEN Texte der
				Kampagne (facts.approved_texts) als eigenes Akkordeon, gefuellt von
				renderApprovedTexts() in assets/wi-agent-admin.js. Startet hidden, bis Texte da sind.
				Nachbar des Einladungs-Akkordeons, gleiches Muster.
				-->
				<details class="wi-agent-facts-acc wi-agent-facts-acc--approved" id="wi-agent-approved-acc">
					<summary class="wi-agent-facts-acc__head">
						<span class="wi-agent-facts-acc__label"><?php esc_html_e( 'Approved texts', 'webinar-ignition' ); ?></span>
						<span class="wi-agent-facts-acc__caret" aria-hidden="true"></span>
					</summary>
					<div class="wi-agent-facts-acc__body">
						<div class="wi-agent-facts-panel__approved" id="wi-agent-approved" hidden></div>
					</div>
				</details>
			</div>
			<div class="wi-agent-facts-panel__ready" id="wi-agent-facts-ready" hidden></div>
		</aside>
		</div>
	</div>

	<div class="wi-agent-settings-modal" id="wi-agent-settings-modal" role="dialog" aria-modal="true" aria-labelledby="wi-agent-settings-modal-title" hidden>
		<div class="wi-agent-settings-modal__backdrop" data-wi-settings-close></div>
		<div class="wi-agent-settings-modal__box">
			<div class="wi-agent-settings-modal__head">
				<h2 class="wi-agent-settings-modal__title" id="wi-agent-settings-modal-title"><?php esc_html_e( 'WebinarIgnition Settings', 'webinar-ignition' ); ?></h2>
				<button type="button" class="wi-agent-settings-modal__close button-link" data-wi-settings-close aria-label="<?php esc_attr_e( 'Close settings', 'webinar-ignition' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
			</div>
			<?php // P9: DER EINE LERN-SCHALTER. Hier, im Zahnrad des Agenten, auf der Seite des Gastgebers. ?>
			<?php // Das Frontend zeigt nur den Hinweistext und KEINEN zweiten Schalter — zwei Schalter waeren zwei Wahrheiten. ?>
			<div class="wi-agent-settings-module wi-agent-learning-switch">
				<div class="wi-agent-settings-module__head">
					<h3 class="wi-agent-settings-module__title"><?php echo esc_html_x( 'A webinar assistant that gets better', 'admin_marketing', 'webinar-ignition' ); ?></h3>
					<label class="wi-agent-learning-switch__toggle">
						<input type="checkbox" id="wi-agent-learning-toggle" <?php checked( wi_agent_learn_enabled() ); ?> />
						<span><?php echo esc_html_x( 'Keep learning', 'admin_ui', 'webinar-ignition' ); ?></span>
					</label>
				</div>
				<p class="description wi-agent-learning-switch__hint"><?php echo esc_html( wi_agent_learn_notice_text() ); ?></p>
				<p class="description wi-agent-learning-switch__state" id="wi-agent-learning-state" role="status" aria-live="polite"></p>
			</div>
			<div class="wi-agent-settings-modal__body" id="wi-agent-settings-modal-body"></div>
		</div>
	</div>
	<?php
}

/**
 * Verbindungszustand fuer den Assistenten (Tobias 2026-11-11).
 *
 * @return array
 */
function wi_agent_rest_status() {
	$state = function_exists( 'wi_agent_site_connection_state' ) ? wi_agent_site_connection_state() : 'none';
	// Tobias 2026-11-11: der lokale Stand springt nur, wenn der Bestaetigungsklick auf dieser
	// Seite landet. Wer am Handy klickt, ist hier sonst bis zum naechsten Freemius-Abgleich
	// 'pending'. Deshalb fragt die Abfrage bei der Quelle nach, gedrosselt (15 s).
	if ( 'pending' === $state && function_exists( 'wi_agent_site_verification_refresh' ) ) {
		$state = wi_agent_site_verification_refresh();
	}
	return array(
		'connected' => ( 'verified' === $state ),
		'state'     => $state,
	);
}
