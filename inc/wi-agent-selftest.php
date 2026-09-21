<?php
/**
 * WI Agent Selbsttest — der laut scheitern muss (P10).
 *
 * Vier Dinge sind an einem Tag kaputtgegangen, ohne dass irgendetwas Alarm schlug:
 *
 *   1. Die Quellen-Auswahl hing an einem lokalen Schlüssel, den längst das Relay
 *      ersetzt hatte — `key_len=0` bei jedem Relay-Nutzer, die Auswahl also tot.
 *   2. Rückfälle liefen an 63 Stellen vorbei, jede mit eigenem Verhalten.
 *   3. Ein Deckel lag unter dem gemessenen Verbrauch, eine Frist unter der Schreibzeit
 *      — der Wiederholversuch lief in den Abbruch, bevor er fertig sein konnte.
 *   4. Das Lernbuch bekam von dieser Installation seit jeher nichts: die Einträge
 *      gingen an den Echtzeit-Server statt ans KI-Relay und wurden dort mit 401
 *      abgewiesen — 0 von 1.044.
 *
 * Alle vier waren still. Nichts davon war ein Absturz, nichts stand in einem
 * Protokoll, und alle vier kosteten den Gastgeber Textqualität, ohne dass er es
 * je erfahren hätte. Deshalb dieser Selbsttest: er prüft genau diese vier Dinge
 * und sagt laut, wenn eines wieder wegbricht.
 *
 * Aufruf:  wp eval 'print_r( wi_agent_selftest() );'
 * Oder:    die Ausgabe von wi_agent_selftest_report() lesen.
 *
 * Bewusst ohne eigene Oberfläche und ohne Zeitplan: ein Selbsttest, der von selbst
 * läuft und niemanden erreicht, ist der nächste stille Rückfall.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Alle Prüfungen laufen lassen.
 *
 * @return array<int,array{name:string,ok:bool,detail:string}>
 */
function wi_agent_selftest() {
	$out = array();

	$out[] = wi_agent_selftest_sources();
	$out[] = wi_agent_selftest_one_door();
	$out[] = wi_agent_selftest_caps();
	$out[] = wi_agent_selftest_learnbook();

	return $out;
}

/**
 * 1. Kein Wächter mehr an einem lokalen Schlüssel, den das Relay ersetzt hat.
 *
 * @return array{name:string,ok:bool,detail:string}
 */
function wi_agent_selftest_sources() {
	$name = 'Quellen-Auswahl lebt';

	if ( ! function_exists( 'wi_ai_resolve_credentials' ) ) {
		return array(
			'name'   => $name,
			'ok'     => false,
			'detail' => 'wi_ai_resolve_credentials() fehlt — die Auswahl kann gar nicht funktionieren.',
		);
	}

	$c   = wi_ai_resolve_credentials();
	$key = isset( $c['key'] ) ? (string) $c['key'] : '';
	$via = isset( $c['via'] ) ? (string) $c['via'] : ( isset( $c['source'] ) ? (string) $c['source'] : '' );

	// Ein leerer Schlüssel ist genau dann in Ordnung, wenn der Weg über das Relay
	// läuft — dort sitzt der Schlüssel serverseitig. Ist der Weg NICHT das Relay und
	// der Schlüssel leer, ist die Auswahl tot: exakt der Fall vom 28.08.
	$relay_path = ( '' !== $via && false !== stripos( $via, 'relay' ) )
		|| ( function_exists( 'wi_ai_node_relay_base_url' ) && '' !== (string) wi_ai_node_relay_base_url() );

	$ok = ( '' !== $key ) || $relay_path;

	return array(
		'name'   => $name,
		'ok'     => $ok,
		'detail' => $ok
			? sprintf( 'Schlüssel %s, Weg %s.', '' !== $key ? 'lokal vorhanden' : 'über das Relay', '' !== $via ? $via : 'relay' )
			: 'Schlüssellänge 0 UND kein Relay-Weg — die Quellen-Auswahl läuft ins Leere (Befund 28.08.).',
	);
}

/**
 * 2. Jeder Rückfall geht durch die eine Tür.
 *
 * @return array{name:string,ok:bool,detail:string}
 */
function wi_agent_selftest_one_door() {
	$name = 'Eine Rückfall-Tür';

	if ( ! function_exists( 'wi_degrade' ) || ! function_exists( 'wi_build_receipt_open' ) ) {
		return array(
			'name'   => $name,
			'ok'     => false,
			'detail' => 'wi_degrade() oder die Bau-Quittung fehlt — Rückfälle wären wieder still.',
		);
	}

	// Wirklich durchlaufen lassen, nicht nur nachsehen ob es die Funktion gibt.
	wi_build_receipt_open( array( 'kind' => 'selftest' ) );
	wi_degrade( 'selftest', 'probe', array() );
	$receipt = wi_build_receipt_close( 'done' );

	$ok = is_array( $receipt ) && ! empty( $receipt['degradings_n'] ) && 1 === (int) $receipt['degradings_n'];

	return array(
		'name'   => $name,
		'ok'     => $ok,
		'detail' => $ok
			? 'Ein Probe-Rückfall ging durch die Tür und steht in der Quittung.'
			: 'Ein Probe-Rückfall kam in der Quittung NICHT an — Rückfälle verschwinden wieder.',
	);
}

/**
 * 3. Jeder Deckel liegt über dem gemessenen Verbrauch, jede Frist über der Schreibzeit.
 *
 * Der Durchsatz ist gemessen: ~105 Token/s. Ein Deckel von N Token braucht also
 * mindestens N/105 Sekunden Schreibzeit — plus Reserve fürs Aufwärmen und die
 * Warteschlange. Wo Frist < Schreibzeit steht, kann der Aufruf nicht fertig werden.
 *
 * @return array{name:string,ok:bool,detail:string}
 */
function wi_agent_selftest_caps() {
	$name = 'Deckel und Fristen passen zusammen';

	// Die Paare, die im Bau wirklich verwendet werden (Token, Sekunden, Bezeichnung).
	$pairs = apply_filters(
		'wi_agent_selftest_cap_pairs',
		array(
			array( 9000, 150, 'Einladungs-Paket, erster Versuch' ),
			array( 12000, 240, 'Einladungs-Paket, Wiederholung' ),
			array( 700, 20, 'Web-Recherche' ),
			array( 400, 15, 'Quellen-Auswahl' ),
		)
	);

	$throughput = (int) apply_filters( 'wi_agent_selftest_tokens_per_second', 105 );
	$bad        = array();

	foreach ( $pairs as $pair ) {
		$tokens  = (int) $pair[0];
		$seconds = (int) $pair[1];
		$label   = (string) $pair[2];
		$needed  = $throughput > 0 ? ( $tokens / $throughput ) : 0;

		if ( $seconds <= $needed ) {
			$bad[] = sprintf( '%s: %d Token brauchen ~%ds, Frist ist %ds', $label, $tokens, (int) ceil( $needed ), $seconds );
		}
	}

	return array(
		'name'   => $name,
		'ok'     => empty( $bad ),
		'detail' => empty( $bad )
			? sprintf( '%d Paare geprüft, jede Frist über der Schreibzeit (%d Token/s).', count( $pairs ), $throughput )
			: 'Frist kürzer als Schreibzeit: ' . implode( ' · ', $bad ),
	);
}

/**
 * 4. Das Lernbuch hat von dieser Installation kürzlich etwas bekommen.
 *
 * Prüft die Strecke, nicht nur den Schalter: geht die Adresse ans KI-Relay (nicht
 * an den Echtzeit-Server), und nimmt das Relay einen Eintrag an?
 *
 * @return array{name:string,ok:bool,detail:string}
 */
function wi_agent_selftest_learnbook() {
	$name = 'Lernbuch bekommt etwas von hier';

	if ( ! function_exists( 'wi_agent_learn_node_ingest_url' ) || ! function_exists( 'wi_node_json_headers' ) ) {
		return array(
			'name'   => $name,
			'ok'     => false,
			'detail' => 'Die Funktionen für den Lernbuch-Weg fehlen.',
		);
	}

	if ( function_exists( 'wi_agent_learn_enabled' ) && ! wi_agent_learn_enabled() ) {
		return array(
			'name'   => $name,
			'ok'     => true,
			'detail' => 'Lernen ist bewusst ausgeschaltet — nichts zu prüfen.',
		);
	}

	$url = (string) wi_agent_learn_node_ingest_url();
	if ( '' === $url ) {
		return array(
			'name'   => $name,
			'ok'     => false,
			'detail' => 'Keine Adresse für das Lernbuch.',
		);
	}

	// Die Falle von 4.18.164: die Adresse zeigte auf den Echtzeit-Server (Socket.IO),
	// der `/v1/agent-learn` nicht kennt und mit 401 antwortet.
	$relay = function_exists( 'wi_ai_node_relay_base_url' ) ? rtrim( (string) wi_ai_node_relay_base_url(), '/' ) : '';
	if ( '' !== $relay && 0 !== strpos( $url, $relay ) ) {
		return array(
			'name'   => $name,
			'ok'     => false,
			'detail' => sprintf( 'Die Adresse zeigt nicht auf das KI-Relay: %s (erwartet %s).', $url, $relay ),
		);
	}

	$headers = wi_node_json_headers();
	// AI-Relay braucht den Token (Prüfer-Befund F4, 2026-09-12): der geteilte Schluessel allein
	// reicht nach dem Key-Cutover nicht — der Selbsttest fiele still auf 401.
	if ( function_exists( 'wi_ai_relay_auth_headers' ) ) {
		$headers = array_merge( $headers, wi_ai_relay_auth_headers() );
	}
	// Site-Bindung fuer den Token-Pfad (F4-Nachkontrolle, 2026-09-12): ohne site_key/site_url
	// lehnt der Relay den gueltigen Token als blind request mit site_mismatch ab.
	$body = array(
		'event'    => 'agent_selftest',
		'ts'       => time(),
		'summary'  => 'selftest probe',
		'feature'  => 'wi-plugin',
		'site_url' => untrailingslashit( (string) home_url() ),
	);
	if ( function_exists( 'wi_node_get_site_key' ) && '' !== (string) wi_node_get_site_key() ) {
		$body['site_key'] = (string) wi_node_get_site_key();
	}
	$res = wp_remote_post(
		$url,
		array(
			'timeout'  => 8,
			'blocking' => true,
			'headers'  => $headers,
			'body'     => wp_json_encode( $body ),
		)
	);

	if ( is_wp_error( $res ) ) {
		return array(
			'name'   => $name,
			'ok'     => false,
			'detail' => 'Der Eintrag kam nicht durch: ' . $res->get_error_message(),
		);
	}

	$code = (int) wp_remote_retrieve_response_code( $res );

	return array(
		'name'   => $name,
		'ok'     => ( $code >= 200 && $code < 300 ),
		'detail' => sprintf( 'Antwort %d von %s.', $code, $url ),
	);
}

/**
 * Der Bericht in Klartext — für die Zeile, die ein Mensch liest.
 *
 * @return string
 */
function wi_agent_selftest_report() {
	$rows = wi_agent_selftest();
	$out  = '';
	$bad  = 0;

	foreach ( $rows as $row ) {
		$ok   = ! empty( $row['ok'] );
		$bad += $ok ? 0 : 1;
		$out .= ( $ok ? '  OK   ' : '  FEHLT' ) . '  ' . $row['name'] . "\n";
		$out .= '         ' . $row['detail'] . "\n";
	}

	$out .= "\n" . ( 0 === $bad
		? 'Alle vier Prüfungen bestanden.'
		: sprintf( '%d von %d Prüfungen gescheitert — laut, damit es nicht wieder still passiert.', $bad, count( $rows ) ) ) . "\n";

	return $out;
}
