<?php
/**
 * WebinarIgnition Agent — Übergabe von der öffentlichen Einladungstexte-Seite (P4 v4.0).
 *
 * Ein Gastgeber plant sein Webinar auf webinarignition.com/einladungstexte/, bekommt dort
 * Titel und erste Einladungsmail, bewertet sie und kommt danach hierher. Diese Datei ist die
 * eine Stelle, an der sein Stand ankommt — damit er nicht alles ein zweites Mal tippt.
 *
 * DIE RECHTE-FRAGE, DIE VOR DEM BAUEN ZU KLÄREN WAR
 *
 * Alle Agenten-Endpunkte verlangen `manage_options` per Cookie (wi_agent_rest_permission()
 * in wi-agent-rest.php). Die öffentliche Seite darf dort nicht hinein — und sie muss auch
 * nicht: die Richtung ist umgekehrt gebaut. Nicht die öffentliche Seite schreibt ins Backend,
 * sondern DIESES WordPress holt sich den Stand dort ab, serverseitig, nachdem ein Mensch mit
 * `manage_options` hier einen Link geöffnet hat. Deshalb ändert diese Datei KEINE einzige
 * Capability-Prüfung und legt KEINE neue öffentliche Fläche an.
 *
 * DREI SCHUTZSCHICHTEN, JEDE FÜR EINEN ANDEREN ANGRIFF
 *
 * 1. `manage_options` — nur ein Administrator kann diese Seite überhaupt öffnen. Der Link
 *    kommt von außen, deshalb gibt es hier keine WordPress-Nonce; die Rechteprüfung ist die
 *    Tür, und das Ergebnis ist reines Vorbefüllen: es wird nichts angelegt und nichts
 *    geändert, weder Kampagne noch Einstellung.
 * 2. HERKUNFTS-LISTE — `wi_handoff_from` steht in der Adresszeile und ist damit von außen
 *    bestimmbar. Ohne Riegel könnte ein Administrator per untergeschobenem Link seinen eigenen
 *    Server dazu bringen, eine beliebige Adresse anzurufen (SSRF). Deshalb: nur https, und der
 *    Host muss eine öffentliche Quelle sein. `wi_agent_handoff_allowed_sources()` bleibt als
 *    ausdrückliche Übersteuerung (Liste schlägt die Prüfung); ohne Listeneintrag entscheidet
 *    wi_agent_handoff_host_is_public(): nur echte Domainnamen (mindestens ein Punkt, Buchstaben
 *    in der TLD) oder öffentliche IPv4-Literale, und ALLE aufgelösten A- UND AAAA-Adressen
 *    müssen öffentlich sein. Getarnte Zahlen-Hosts (0x7f000001, 2130706433, 017700000001,
 *    0x7f.1) fallen dabei genauso durch wie private/reservierte Adressen (10/8, 127/8,
 *    169.254/16, 100.64/10, 224/4, ::1, fc00::/7, ::ffff:…). Ehrlich benannter Rest: zwischen
 *    Prüfung und Abruf liegen zwei getrennte DNS-Auflösungen (DNS-Rebinding) — ganz dicht ist
 *    das nicht; der Abruf holt aber nur den festen Pfad /wp-json/wi-prompter/v1/handoff und
 *    folgt keiner Umleitung (redirection => 0).
 * 3. KURZLEBIGER SCHLÜSSEL — die Quelle stellt ihn aus und begrenzt seine Lebensdauer
 *    (wi_prompter_rest_handoff() drüben). Hier wird er nur weitergereicht, nie gespeichert.
 *    ACHTUNG, hier stand bis 11.08. „genau einmal, 15 Minuten lang": seit wi-prompter 2.8.06 ist
 *    er 7 Tage gültig und MEHRFACH einlösbar — bewusst so, weil der Normalweg „WordPress öffnen →
 *    WebinarIgnition installieren → aktivieren → dann der Agent" länger dauert als eine
 *    Viertelstunde. Wer nur diesen Kopf las, hielt doppelte Einlösungen für unmöglich.
 *
 * WAS ANKOMMT: Webinar-Inhalt, den der Gastgeber selbst geschrieben hat. Keine Adresse,
 * keine Teilnehmerdaten. Die Liste steht in wi_agent_handoff_fact_keys() und ist
 * abschließend — was nicht daraufsteht, wird verworfen, egal was die Quelle schickt.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Von welchen Adressen ein Stand überhaupt geholt werden darf.
 *
 * Das ist der SSRF-Riegel. Der Wert aus der Adresszeile wird nicht benutzt, um irgendetwas
 * anzurufen, bevor er hier durchgekommen ist.
 *
 * @return string[] Kleingeschriebene Hostnamen.
 */
function wi_agent_handoff_allowed_sources() {
	$list = array(
		'webinarignition.com',
		'www.webinarignition.com',
	);
	// DIE EIGENE ADRESSE — und damit jede Prüfumgebung, ohne dass ein fremder Rechnername im
	// ausgelieferten Code steht (Prüferbefund 04.08.). Hier stand bis eben der Hostname unseres
	// QA-Servers fest verdrahtet: ein Vertrauensanker für eine Maschine, die keine der rund 90
	// Installationen kennt, den dort niemand braucht und niemand bemerkt.
	// Warum der eigene Host die richtige Verallgemeinerung ist: der Prompter läuft ausdrücklich
	// auf DERSELBEN WordPress-Installation wie das Plugin (so ist er gebaut, siehe Kopf von
	// wi-prompter.php) — auf Staging genauso wie auf webinarignition.com. Und als SSRF-Ziel gibt
	// die eigene Adresse nichts her: angerufen wird ausschließlich der feste Pfad
	// /wp-json/wi-prompter/v1/handoff auf dem Server, der die Anfrage ohnehin gerade ausführt.
	// Wo es diese Route nicht gibt, kommt eine ehrliche Fehlermeldung statt eines Ergebnisses.
	$own_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	if ( '' !== $own_host ) {
		$list[] = $own_host;
	}
	/**
	 * Erlaubte Herkunfts-Hosts für die Übergabe.
	 *
	 * @param string[] $list Hostnamen, klein geschrieben.
	 */
	return array_map( 'strtolower', (array) apply_filters( 'wi_agent_handoff_allowed_sources', $list ) );
}

/**
 * Herkunft prüfen und auf Schema+Host eindampfen.
 *
 * Ein mitkopierter Pfad oder eine Suchanfrage fällt weg — angerufen wird ausschließlich der
 * bekannte Endpunkt unter diesem Host.
 *
 * @param string $raw Rohwert aus der Adresszeile.
 * @return string Saubere Basis-Adresse oder '' wenn nicht erlaubt.
 */
function wi_agent_handoff_sanitize_source( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return '';
	}
	$parts = wp_parse_url( $raw );
	if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
		return '';
	}
	$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '';
	if ( 'https' !== $scheme ) {
		return '';
	}
	$host = strtolower( $parts['host'] );
	// JEDE öffentliche Website ist eine erlaubte Quelle (Tobias 2026-09-12): der Frontend-Agent
	// kann auf jeder Seite eingebaut sein, also darf die Übergabe von jeder Seite kommen. Der
	// SSRF-Riegel bleibt aber: nur ÖFFENTLICHE Hosts, keine internen/privaten Adressen — sonst
	// könnte ein Link den Server des Opfers eine interne Adresse abrufen lassen (z. B. die
	// Cloud-Metadaten-Adresse 169.254.169.254). Die explizite Liste bleibt als Übersteuerung.
	if ( in_array( $host, wi_agent_handoff_allowed_sources(), true ) || wi_agent_handoff_host_is_public( $host ) ) {
		return 'https://' . $host;
	}
	return '';
}

/**
 * Ist dieser Host eine öffentliche Adresse? (SSRF-Riegel für die Übergabe-Quelle.)
 *
 * Zugelassen sind ausschließlich:
 *  - öffentliche IPv4-Literale (z. B. 93.184.216.34), und
 *  - echte Domainnamen: mindestens ein Punkt, je Label nur [a-z0-9-], die TLD enthält mindestens
 *    einen Buchstaben.
 *
 * Damit fallen getarnte Zahlen-Hosts durch, die filter_var nicht als IPv4 erkennt, cURL aber
 * sehr wohl auflöst: 0x7f000001, 2130706433, 017700000001, 0x7f.1, 127.0.0.1, localhost …
 * Von einem echten Namen werden A- UND AAAA-Adressen aufgelöst; jede einzelne muss öffentlich
 * sein (sonst ginge ein nur-AAAA-Name oder ein Name mit privatem AAAA durch). Ein Name ohne
 * Auflösung wird durchgelassen: der Abruf scheitert dann ehrlich, ein nicht existierender Name
 * ist kein SSRF-Ziel.
 *
 * Bewusst offen bleibt das DNS-Rebinding-Fenster: zwischen dieser Prüfung und dem Abruf
 * (wi_agent_handoff_fetch, redirection => 0) liegen zwei getrennte Auflösungen. Ganz dicht ist
 * das nicht — der Abruf holt aber nur den festen Pfad /wp-json/wi-prompter/v1/handoff und folgt
 * keiner Umleitung.
 *
 * @param string $host Hostname.
 * @return bool
 */
function wi_agent_handoff_host_is_public( $host ) {
	$host = strtolower( trim( (string) $host, '[] .' ) );
	if ( '' === $host ) {
		return false;
	}
	if ( false !== strpos( $host, ':' ) ) {
		return false; // rohes IPv6: hier nie ein echtes Ziel
	}
	// Numerisches IPv4-Literal zuerst — öffentlich oder abgelehnt.
	if ( false !== filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
		return wi_agent_handoff_ip_is_public( $host );
	}
	// Alles, was kein echter Domainname ist, ist kein erlaubter Host.
	if ( ! wi_agent_handoff_host_is_domain_name( $host ) ) {
		return false;
	}
	$ips      = array();
	$resolved = @gethostbynamel( $host ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	if ( is_array( $resolved ) ) {
		$ips = $resolved;
	}
	$aaaa = @dns_get_record( $host, DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	if ( is_array( $aaaa ) ) {
		foreach ( $aaaa as $record ) {
			if ( ! empty( $record['ipv6'] ) ) {
				$ips[] = $record['ipv6'];
			}
		}
	}
	if ( ! $ips ) {
		return true; // nicht auflösbar → der Abruf scheitert ehrlich
	}
	foreach ( $ips as $ip ) {
		if ( ! wi_agent_handoff_ip_is_public( $ip ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Ist das ein echter Domainname (und keine getarnte Zahl)?
 *
 * Mindestens ein Punkt · je Label nur [a-z0-9-] (nicht mit Bindestrich beginnend/endend) · die
 * TLD muss mindestens einen Buchstaben enthalten. Damit fallen 0x7f000001, 2130706433,
 * 017700000001, 0x7f.1, 127.0.0.1 und localhost durch.
 *
 * @param string $host Hostname (bereits kleingeschrieben).
 * @return bool
 */
function wi_agent_handoff_host_is_domain_name( $host ) {
	$host = strtolower( trim( (string) $host, '. ' ) );
	if ( '' === $host || strlen( $host ) > 253 || false === strpos( $host, '.' ) ) {
		return false;
	}
	$labels = explode( '.', $host );
	$last   = count( $labels ) - 1;
	foreach ( $labels as $label ) {
		if ( '' === $label || strlen( $label ) > 63 || ! preg_match( '/^[a-z0-9-]+$/', $label ) ) {
			return false;
		}
		if ( 0 === strpos( $label, '-' ) || '-' === substr( $label, -1 ) ) {
			return false;
		}
	}
	// Ohne Buchstaben in der TLD ist es eine getarnte Zahl (z. B. 0x7f.1).
	if ( ! preg_match( '/[a-z]/', $labels[ $last ] ) ) {
		return false;
	}
	// Getarnte Zahl in JEDEM Label ablehnen (dotted-hex/-oktal, z. B. 127.0.0.0x1 oder
	// 0x7f.0.0.0x1). cURL/librcurl löst solche Formen auf, PHPs gethostbynamel auf glibc NICHT —
	// ohne diese Zeile rutschte die Adresse an der Auflösung vorbei bis zu Loopback/Interna
	// (Prueferbefund 2026-09-12). Sind ALLE Labels numerisch oder hex, ist es keine Domain.
	$all_numeric = true;
	foreach ( $labels as $label ) {
		if ( ! preg_match( '/^(0x[0-9a-f]+|[0-9]+)$/i', $label ) ) {
			$all_numeric = false;
			break;
		}
	}
	if ( $all_numeric ) {
		return false;
	}
	return true;
}

/**
 * Ist diese Adresse öffentlich (nicht privat/reserviert)? IPv4 oder IPv6.
 *
 * IPv4: FILTER_FLAG_NO_PRIV_RANGE|NO_RES_RANGE plus ausdrückliche Sperren für Bereiche, die der
 * Filter nicht kennt (CGNAT 100.64/10, Multicast 224/4). IPv6: Loopback ::1, Unspecified ::,
 * Unique-Local fc00::/7, Link-Local fe80::/10, Multicast ff00::/8 — und IPv4-mapped ::ffff:…
 * prüft den eingebetteten IPv4-Teil.
 *
 * @param string $ip IP-Adresse.
 * @return bool
 */
function wi_agent_handoff_ip_is_public( $ip ) {
	$ip = (string) $ip;
	if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
		return wi_agent_handoff_ipv4_is_public( $ip );
	}
	$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	if ( false === $bin || 16 !== strlen( $bin ) ) {
		return false;
	}
	// IPv4-mapped ::ffff:0:0/96 — eingebettete IPv4-Adresse prüfen.
	if ( str_repeat( "\0", 10 ) === substr( $bin, 0, 10 ) && "\xff\xff" === substr( $bin, 10, 2 ) ) {
		$packed = unpack( 'N', substr( $bin, 12, 4 ) );
		return wi_agent_handoff_ipv4_is_public( long2ip( $packed[1] ) );
	}
	// IPv4-KOMPATIBEL ::x.y.z.w (veraltet, z. B. ::7f00:1 = 127.0.0.1): eingebettete IPv4
	// prüfen. Deckt zugleich :: (0.0.0.0) und ::1 (0.0.0.1) ab — beide sind nicht öffentlich.
	if ( str_repeat( "\0", 12 ) === substr( $bin, 0, 12 ) ) {
		$packed = unpack( 'N', substr( $bin, 12, 4 ) );
		return wi_agent_handoff_ipv4_is_public( long2ip( $packed[1] ) );
	}
	if ( str_repeat( "\0", 16 ) === $bin ) { // ::
		return false;
	}
	if ( str_repeat( "\0", 15 ) . "\x01" === $bin ) { // ::1
		return false;
	}
	if ( 0xfc === ( ord( $bin[0] ) & 0xfe ) ) { // fc00::/7
		return false;
	}
	if ( 0xfe === ord( $bin[0] ) && 0x80 === ( ord( $bin[1] ) & 0xc0 ) ) { // fe80::/10
		return false;
	}
	if ( 0xff === ord( $bin[0] ) ) { // ff00::/8
		return false;
	}
	// IPv6-Übergangsmechanismen, die eine eingebettete IPv4 verstecken (Prueferbefund 2026-09-12):
	//   NAT64 64:ff9b::/96 — IPv4 in den letzten 4 Bytes.
	if ( "\x00\x64\xff\x9b" === substr( $bin, 0, 4 ) && str_repeat( "\0", 8 ) === substr( $bin, 4, 8 ) ) {
		$packed = unpack( 'N', substr( $bin, 12, 4 ) );
		return wi_agent_handoff_ipv4_is_public( long2ip( $packed[1] ) );
	}
	//   6to4 2002::/16 — IPv4 in Bytes 2..5.
	if ( "\x20\x02" === substr( $bin, 0, 2 ) ) {
		$packed = unpack( 'N', substr( $bin, 2, 4 ) );
		return wi_agent_handoff_ipv4_is_public( long2ip( $packed[1] ) );
	}
	//   Teredo 2001:0000::/32 — Client-IPv4 verschleiert; ganz ablehnen.
	if ( "\x20\x01\x00\x00" === substr( $bin, 0, 4 ) ) {
		return false;
	}
	return true;
}

/**
 * Ist diese IPv4-Adresse öffentlich (nicht privat/reserviert)?
 *
 * @param string $ip IPv4-Adresse.
 * @return bool
 */
function wi_agent_handoff_ipv4_is_public( $ip ) {
	if ( false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
		return false;
	}
	$long = wi_agent_handoff_ipv4_to_long( $ip );
	if ( null === $long ) {
		return false;
	}
	// Bereiche, die FILTER_FLAG_NO_RES_RANGE nicht abdeckt (CGNAT 100.64/10, Multicast 224/4) —
	// plus die Standard-Sperren, damit die Regel an einer Stelle vollständig lesbar ist.
	$deny = array(
		array( '0.0.0.0', 8 ),
		array( '10.0.0.0', 8 ),
		array( '100.64.0.0', 10 ),
		array( '127.0.0.0', 8 ),
		array( '169.254.0.0', 16 ),
		array( '172.16.0.0', 12 ),
		array( '192.168.0.0', 16 ),
		array( '224.0.0.0', 4 ),
		array( '240.0.0.0', 4 ),
		array( '255.255.255.255', 32 ),
	);
	foreach ( $deny as $range ) {
		$base = wi_agent_handoff_ipv4_to_long( $range[0] );
		$bits = (int) $range[1];
		$mask = ( 32 === $bits ) ? 0xFFFFFFFF : ( ( 0xFFFFFFFF << ( 32 - $bits ) ) & 0xFFFFFFFF );
		if ( ( $long & $mask ) === ( $base & $mask ) ) {
			return false;
		}
	}
	return true;
}

/**
 * IPv4-Adresse als vorzeichenloser 32-Bit-Wert (64-Bit-sicher).
 *
 * @param string $ip IPv4-Adresse.
 * @return int|null
 */
function wi_agent_handoff_ipv4_to_long( $ip ) {
	$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	if ( false === $bin || 4 !== strlen( $bin ) ) {
		return null;
	}
	$packed = unpack( 'N', $bin );
	return (int) $packed[1];
}

/**
 * Welche Faktenfelder übernommen werden dürfen — abschließend, kein Filter.
 *
 * Eine Positivliste, die sich von außen erweitern lässt, ist keine Grenze mehr. Alles hier
 * ist Webinar-Inhalt aus der Feder des Gastgebers; gelesene Fremdseiten und jede Form von
 * Adresse stehen bewusst NICHT darauf.
 *
 * ZWEI NAMEN REISEN MIT (Tobias 2026-08-05, Entscheidung zu Befund 1d)
 *
 * Bis eben stand hier „Namen, Kundennamen … stehen bewusst NICHT darauf". Das ist aufgehoben —
 * für genau diese zwei Felder und für kein weiteres.
 *
 * Der Grund, der den Ausschlag gab, ist der Widerspruch in der alten Regel: der Name kommt in
 * den übergebenen TEXTEN ohnehin an („Bis bald, Tobias" steht mitten in der Einladung, die als
 * $bundle['text'] herüberkommt). Ihn als Feld zu blockieren, während er als Prosa durchgeht,
 * schützt nichts — es kostet nur, dass der Gastgeber ihn ein zweites Mal tippt, und es hat den
 * falschen Namen auf eine echte Anmeldeseite gebracht (siehe unten, „WER HÄLT DAS WEBINAR").
 *
 * @return string[]
 */
function wi_agent_handoff_fact_keys() {
	// Phase 1 (2026-08-31): die Liste kommt aus wi_agent_fact_registry() (inc/wi-agent-facts.php)
	// — der EINEN Quelle. Nur die Facts mit 'handoff' => true reisen mit.
	return wi_agent_handoff_fact_names();
}

/**
 * Den Stand bei der Quelle abholen.
 *
 * @param string $source Geprüfte Basis-Adresse.
 * @param string $key    Einmal-Schlüssel, 32 Hex-Zeichen.
 * @return array|WP_Error
 */
function wi_agent_handoff_fetch( $source, $key ) {
	$url = $source . '/wp-json/wi-prompter/v1/handoff?key=' . rawurlencode( $key );

	$res = wp_remote_get(
		$url,
		array(
			'timeout'     => 12,
			'redirection' => 0,
			'headers'     => array( 'Accept' => 'application/json' ),
		)
	);
	if ( is_wp_error( $res ) ) {
		// DIE WAHRSCHEINLICHSTE STÖRUNG ÜBERHAUPT — und bis eben stand ausgerechnet hier
		// englischer Maschinentext vor dem Gastgeber: `cURL error 28: Operation timed out after
		// 12001 milliseconds with 0 bytes received` (am Server gemessen, 04.08., mit ungestörter
		// Gegenprobe). Der Abruf geht vom WordPress des Kunden nach draußen, mit 12 Sekunden
		// Geduld; ausgehende Verbindungen gesperrt, langsamer Server oder hakendes DNS treffen
		// genau diesen Zweig. Dasselbe Prinzip wie eine Ebene tiefer (E-042): was von außen
		// kommt, bekommt der Gastgeber nicht zu lesen.
		//
		// NICHT nach Fehlerart unterschieden: „Zeitüberschreitung", „Name nicht auflösbar" und
		// „Verbindung abgelehnt" führen für ihn zur selben Handlung — es nochmal versuchen. Der
		// technische Wortlaut gehört ins Fehlerprotokoll, nicht auf den Bildschirm; der Präfix
		// beginnt mit `wi_`, damit ihn der Fehlerbericht mitliest
		// (wi_agent_error_report_php_log_excerpt() filtert genau darauf).
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( 'wi_agent_handoff_fetch: ' . $res->get_error_code() . ' — ' . $res->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
		$host = wp_parse_url( $source, PHP_URL_HOST );
		return new WP_Error(
			'wi_agent_handoff_unreachable',
			sprintf(
				/* translators: %s: website the plan was created on, e.g. webinarignition.com */
				__( 'Your website could not reach %s just now. Open the assistant there again to get a fresh handover link and try once more.', 'webinar-ignition' ),
				$host ? $host : __( 'the assistant website', 'webinar-ignition' )
			),
			array( 'status' => 0 )
		);
	}

	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );

	if ( 200 !== $code || ! is_array( $body ) || empty( $body['v'] ) ) {
		// Was die Gegenstelle schreibt, bekommt der Gastgeber NICHT zu lesen. Zwei Gründe, beide
		// am Server gemessen (E-042):
		//   1. JEDE WordPress-Fehlerantwort trägt ein `message`-Feld. Damit gewann hier bisher
		//      auch der Kernsatz „No route was found matching the URL and request method." —
		//      englischer Innereien-Jargon mitten im sonst deutschen Assistenten. Genau das ist
		//      heute der Normalfall, denn auf webinarignition.com gibt es die Route noch nicht.
		//   2. Selbst die drei GUTEN Sätze der Gegenstelle werden dort mit der Sprache JENER
		//      Seite und der Textdomäne `wi-prompter` übersetzt — eine Domäne, die auf dieser
		//      Installation niemand hat. Ein englischer Gastgeber bekäme sonst einen deutschen
		//      Satz, und Loco erreicht diese Texte hier nie.
		//
		// Unterschieden wird am `code`, NICHT am Status: „abgelaufen" antwortet mit 404 — genau
		// dem Status von WordPress' eigenem `rest_no_route`. Der Status taugt also nicht.
		$remote_code = ( is_array( $body ) && ! empty( $body['code'] ) ) ? (string) $body['code'] : '';
		switch ( $remote_code ) {
			case 'wi_prompter_handoff_used':
				$msg = __( 'That handover link was already used. Open the assistant on the website again to get a fresh one.', 'webinar-ignition' );
				break;
			case 'wi_prompter_handoff_expired':
				$msg = __( 'That handover link has expired. It stays valid for 15 minutes. Open the assistant on the website again to get a fresh one.', 'webinar-ignition' );
				break;
			case 'wi_prompter_handoff_bad_key':
				$msg = __( 'Something is wrong with that handover link. Open the assistant on the website again to get a fresh one.', 'webinar-ignition' );
				break;
			default:
				$msg = __( 'That handover link is no longer valid. Open the assistant on the website again to get a fresh one.', 'webinar-ignition' );
				break;
		}
		return new WP_Error( 'wi_agent_handoff_failed', $msg, array( 'status' => $code ) );
	}

	return $body;
}

/**
 * Der Quelle best-effort melden, dass ihr Bündel hier NICHT angewendet wurde.
 *
 * WARUM (Prüferbefund 2026-09-12): `picked` auf der Quell-Seite meldet nur, dass dieses Ziel das
 * Bündel GEHOLT hat — nicht, dass es die Übergabe übernommen hat. Verwirft das Ziel es danach
 * (zu alte Installation über `requires` oder ein Bündel ohne Inhalt), darf die Quelle keinen
 * Erfolg zeigen. Diese Meldung setzt drüben die Marke `rejected`, die der Abhol-Poll der Quelle
 * ausliest.
 *
 * BEST-EFFORT, WIE ALLES HIER: Der Aufruf geht vom WordPress des Kunden nach draußen. Ist die
 * Quelle nicht erreichbar, ist das ohne Folge — die Quelle fällt dann nach dem Poll auf die
 * manuelle Frage zurück, bei der der Gastgeber „Ja" sagen kann. Fehler werden deshalb bewusst
 * nicht einmal angesehen.
 *
 * @param string $source Geprüfte Basis-Adresse.
 * @param string $key    Schlüssel aus der Adresszeile.
 * @return void
 */
function wi_agent_handoff_mark_rejected( $source, $key ) {
	if ( '' === (string) $source || ! preg_match( '/^[a-f0-9]{32}$/', (string) $key ) ) {
		return;
	}
	wp_remote_get(
		$source . '/wp-json/wi-prompter/v1/handoff-rejected?key=' . rawurlencode( $key ),
		array(
			'timeout'     => 5,
			'redirection' => 0,
		)
	);
}

/**
 * Den Evergreen-Zeitplan aus dem Übergabe-Bündel in die Form bringen, die der Agent kennt.
 *
 * `schedule` ist der EINE verschachtelte Fakt: {instant_access:bool, blocks:[{time,weekdays:[]}]}
 * — dieselbe Form, die wi_create_webinar im Fähigkeiten-Kern erwartet und die die
 * Backend-Seitenleiste bereits anzeigt (assets/wi-agent-admin.js). Was ihr nicht entspricht,
 * fällt weg: lieber kein Zeitplan als ein geratener. Höchstens 3 Blöcke (wie im Kern).
 *
 * @param array $raw Rohwert aus dem Bündel.
 * @return array Aufbereiteter Zeitplan; leer, wenn nichts Brauchbares dabei ist.
 */
function wi_agent_handoff_sanitize_schedule( $raw ) {
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$out = array();
	if ( ! empty( $raw['instant_access'] ) ) {
		$out['instant_access'] = true;
	}
	$valid_days = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );
	$blocks     = array();
	$raw_blocks = ( isset( $raw['blocks'] ) && is_array( $raw['blocks'] ) ) ? $raw['blocks'] : array();
	foreach ( $raw_blocks as $block ) {
		if ( count( $blocks ) >= 3 ) {
			break;
		}
		if ( ! is_array( $block ) || empty( $block['time'] ) || ! preg_match( '/^([01][0-9]|2[0-3]):[0-5][0-9]$/', (string) $block['time'] ) ) {
			continue;
		}
		$days = array();
		foreach ( (array) ( isset( $block['weekdays'] ) ? $block['weekdays'] : array() ) as $day ) {
			$day = strtolower( trim( (string) $day ) );
			if ( in_array( $day, $valid_days, true ) && ! in_array( $day, $days, true ) ) {
				$days[] = $day;
			}
		}
		if ( empty( $days ) ) {
			continue;
		}
		$blocks[] = array(
			'time'     => (string) $block['time'],
			'weekdays' => $days,
		);
	}
	if ( ! empty( $blocks ) ) {
		$out['blocks'] = $blocks;
	}
	return $out;
}

/**
 * Das Empfangene auf das reduzieren, was gebraucht wird — und in die Form bringen, die der
 * Agent im Browser ohnehin schon kennt.
 *
 * Bewusst KEIN neuer Speicherweg: der Agent stellt eine unterbrochene Sitzung längst aus
 * `sessionStorage` wieder her (applySavedSessionBlob() in assets/wi-agent-admin.js). Ein
 * ankommender Stand ist genau das — eine Sitzung, die woanders angefangen hat. Deshalb wird
 * er in dieselbe Form geschrieben, statt einen zweiten Mechanismus danebenzustellen, den
 * niemand pflegt.
 *
 * @param array  $bundle Antwort der Quelle.
 * @param string $source Geprüfte Basis-Adresse (für den Satz im Gesprächsverlauf).
 * @return array Sitzungs-Abbild in der Form von captureAgentSession().
 */
function wi_agent_handoff_to_session( $bundle, $source ) {
	$facts = array();
	$in    = isset( $bundle['facts'] ) && is_array( $bundle['facts'] ) ? $bundle['facts'] : array();

	// Der Titel reist im Bündel eine Ebene höher, gehört im Agenten aber zu den Fakten.
	if ( ! empty( $bundle['title'] ) ) {
		$in['title'] = $bundle['title'];
	}

	// FORMAT UND SENDEEZEITEN (Tobias 2026-09-11, Entscheidung 1): der Scalar-Zweig ist
	// unverändert die Grenze für ALLE Fakten. Einzige Ausnahme ist 'schedule', der eine
	// verschachtelte Fakt — er reist als Objekt weiter, in genau der Form, die die
	// Backend-Seitenleiste schon anzeigt (assets/wi-agent-admin.js, wiFactDisplayValue).
	foreach ( wi_agent_handoff_fact_keys() as $key ) {
		if ( ! isset( $in[ $key ] ) ) {
			continue;
		}
		$val = $in[ $key ];
		if ( is_scalar( $val ) ) {
			if ( '' !== (string) $val ) {
				$facts[ $key ] = sanitize_text_field( (string) $val );
			}
			continue;
		}
		if ( 'schedule' === $key && is_array( $val ) ) {
			$wi_ho_schedule = wi_agent_handoff_sanitize_schedule( $val );
			if ( ! empty( $wi_ho_schedule ) ) {
				$facts[ $key ] = $wi_ho_schedule;
			}
		}
		// AUFGABENLISTE (Tobias 2026-09-11): der zweite verschachtelte Fakt. Sie reist als
		// Array {label,done,confirmed,as_id,...} weiter, in genau der Form, die BEIDE
		// Seitenleisten anzeigen (wi-prompter + assets/wi-agent-admin.js) — damit der
		// Backend-Agent weiss, was noch offen ist. Derselbe Sanitizer wie im Chat (kappt auf 8
		// Posten, 120 Zeichen, dedupliziert) — und er traegt die neuen Felder mit: done und
		// confirmed zusammen streichen einen Posten, as_id wird unveraendert durchgereicht.
		if ( 'tasks' === $key && is_array( $val ) && function_exists( 'wi_agent_chat_sanitize_tasks' ) ) {
			$wi_ho_tasks = wi_agent_chat_sanitize_tasks( $val );
			if ( ! empty( $wi_ho_tasks ) ) {
				$facts[ $key ] = $wi_ho_tasks;
			}
		}
	}

	$text = isset( $bundle['text'] ) ? wp_strip_all_tags( (string) $bundle['text'] ) : '';
	if ( function_exists( 'wi_agent_safe_cut' ) ) {
		$text = wi_agent_safe_cut( $text, 12000 );
	}
	// Der Einladungstext steht nicht mehr doppelt im Chat: er reist als Fakt
	// (accepted_invitation) und erscheint im rechten Panel. Fehlt der Fakt im Bündel, hier
	// nachtragen, damit der Text durch die kürzere Übergabe nicht verloren geht.
	if ( '' !== $text && empty( $facts['accepted_invitation'] ) ) {
		$facts['accepted_invitation'] = $text;
	}

	$host = wp_parse_url( $source, PHP_URL_HOST );

	// E-MAIL-RÜCKFRAGE ENTFÄLLT (Tobias 2026-09-09, O3): „welche Adresse zählt" wird nur
	// gefragt, wenn ein Versand konkret ansteht. Beim Handoff steht ausschliesslich der Text-Bau
	// an — noch keine Teilnehmer, keine Liste, und das Bündel trägt kein Feld, das einen
	// anstehenden Versand anzeigen würde. Die Frage würde den Gastgeber nur belasten, ohne dass
	// die Antwort irgendetwas ändert. Deshalb wird hier nicht mehr gefragt.
	$current = wp_get_current_user();

	// WER HÄLT DAS WEBINAR? (Tobias 2026-08-05, Befund 1d)
	//
	// An einer echten Anmeldeseite belegt: dort stand „Deine Trainerin — Tobias." Das Webinar hält
	// eine Frau, eingeloggt war der Techniker. Sein Satz dazu: „auch ein eingeloggter User kann
	// ein Techniker sein, der für jemand anders ein Webinar erstellt … das bitte beachten bei der
	// Übergabe."
	//
	// ZWEI SCHRITTE, IN DIESER REIHENFOLGE:
	//
	// 1. Der Name reist jetzt als Feld mit (wi_agent_handoff_fact_keys() oben), und beim Anlegen
	//    gewinnt er über den eingeloggten Benutzer (inc/wi-capability-kernel.php). Ist er also
	//    schon da, wird hier NICHTS gefragt — ein Werkzeug, das fragt was man ihm gerade gesagt
	//    hat, wirkt kaputt. Genau das ist Tobias' Regel „erst nachsehen, dann fragen".
	// 2. Ist er NICHT da, wird gefragt statt angenommen — und zwar als richtige Frage. Der
	//    WordPress-Anzeigename ist oft ein Kürzel („admin", „TC"), nicht der Name, unter dem
	//    jemand vor Publikum auftritt. Antwortet niemand, bleibt das Feld leer: lieber eine Zeile
	//    ohne Namen als der falsche.
	$wi_ho_host = '';
	foreach ( array( 'client_name', 'host' ) as $wi_ho_key ) {
		if ( ! empty( $facts[ $wi_ho_key ] ) ) {
			$wi_ho_host = (string) $facts[ $wi_ho_key ];
			break;
		}
	}
	$wi_ho_question = '';
	if ( '' === $wi_ho_host && $current && ! empty( $current->display_name ) ) {
		$wi_ho_question = sprintf(
			/* translators: %s: display name of the current WordPress user */
			__( 'One more thing before you create your webinar: is %s the person holding this webinar? That is the name on this WordPress account, and it is the only name I have. If someone else is presenting, tell me their name.', 'webinar-ignition' ),
			(string) $current->display_name
		);
	}

	// EINE KURZE ÜBERGABE, DANN FÜHRT DER AGENT (Tobias 2026-09-13): die Übergabe zeigt nur die
	// Einordnung ("das hast du ausgearbeitet, alles steht rechts") und überlässt das Gespräch dem
	// Agenten. KEINE Bau-Anweisung mehr im Text und KEIN vorbefüllter Bau-Auftrag im Eingabefeld —
	// sonst stehen Frage und Erstellen gleichzeitig da, und ein Absenden beantwortet die Frage nie.
	// Der Agent sammelt erst alle Fakten und erstellt das Webinar, wenn alles steht. Die
	// Einladungstexte reisen als Fakt (accepted_invitation) mit und stehen im rechten Panel, nicht
	// mehr doppelt im Chat.
	$lead = sprintf(
		/* translators: %s: website the plan was created on, e.g. webinarignition.com */
		__( 'Here is what you worked out on %s. All the webinar facts are on the right, and your invitation texts too.', 'webinar-ignition' ),
		(string) $host
	);

	$thread = array(
		array(
			'kind' => 'chat',
			'role' => 'agent',
			'text' => $lead,
		),
	);
	if ( '' !== $wi_ho_question ) {
		$thread[] = array(
			'kind' => 'chat',
			'role' => 'agent',
			'text' => $wi_ho_question,
		);
	}

	// KEIN VORBEFÜLLTER BAU-AUFTRAG MEHR (Tobias 2026-09-13): früher stand hier der fertige
	// Auftrag im Eingabefeld, damit ein Klick alles baut. Genau das kollidierte mit der Frage
	// nach dem Host-Namen und ließ den Host ein Webinar auslösen, bevor die Fakten komplett
	// waren. Jetzt führt der Agent: er fragt, sammelt, und erstellt das Webinar erst, wenn alle
	// Fakten stehen. Das Eingabefeld bleibt deshalb leer.
	$intent = '';

	return array(
		'v'          => 1,
		'savedAt'    => (int) round( microtime( true ) * 1000 ),
		'pluginVer'  => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '',
		'targetId'   => '',
		'intent'     => $intent,
		'thread'     => $thread,
		'fluidFacts' => $facts,
		'fluidRecent' => array(),
	);
}

/**
 * Die Übergabe auf der Agenten-Seite ausführen.
 *
 * Läuft an `admin_enqueue_scripts` hinter wi_agent_admin_enqueue() (Priorität 20), damit das
 * Handle `wi-agent-admin` schon angemeldet ist und der Startwert per wp_add_inline_script()
 * VOR dem Hauptskript im Seitenquelltext steht. Das ist der ganze Trick: restoreAgentSession()
 * findet die Sitzung dann beim Start vor und stellt sie her wie jede andere.
 *
 * @param string $hook Aktuelle Admin-Seite.
 * @return void
 */
function wi_agent_handoff_maybe_apply( $hook ) {
	if ( false === strpos( (string) $hook, 'webinarignition_agent' ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- link comes from an
	// external site, so there is no WordPress nonce to check; the gate is manage_options
	// above plus the single-use key, and the result is read-only prefill.
	if ( empty( $_GET['wi_handoff'] ) || empty( $_GET['wi_handoff_from'] ) ) {
		return;
	}
	$key    = sanitize_text_field( wp_unslash( $_GET['wi_handoff'] ) );
	$source = wi_agent_handoff_sanitize_source( wp_unslash( $_GET['wi_handoff_from'] ) );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	if ( ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
		wi_agent_handoff_note( __( 'That handover link is malformed. Open the assistant on the website again to get a fresh one.', 'webinar-ignition' ) );
		return;
	}
	if ( '' === $source ) {
		wi_agent_handoff_note( __( 'That handover link points at a site WebinarIgnition does not accept plans from.', 'webinar-ignition' ) );
		return;
	}

	$bundle = wi_agent_handoff_fetch( $source, $key );
	if ( is_wp_error( $bundle ) ) {
		wi_agent_handoff_note( $bundle->get_error_message() );
		return;
	}

	// ZU ALTE ZIEL-INSTALLATION (Tobias 2026-09-12, Zukunftssicherung).
	//
	// Die Quelle schreibt in ihr Bündel, ab welcher WebinarIgnition-Fassung es überhaupt lesbar
	// ist (`requires`, siehe wi_prompter_handoff_issue() drüben). Das Bündel ist privat — nur
	// über den 128-Bit-Schlüssel erreichbar —, deshalb ist dieser Wert KEIN öffentlicher
	// Fingerabdruck und die Prüfung läuft hier LOKAL, ohne dass irgendein Signal nach außen geht.
	//
	// Heute feuert der Zweig NICHT: `requires` ist 4.17.197, und jede Installation, die diesen
	// Code überhaupt enthält, ist >= 4.19.x. Er steht bereit, damit ein zu altes Ziel nicht still
	// nichts tut, sondern dem Gastgeber in seiner Sprache sagt, was zu tun ist.
	//
	// LIZENZ-BEWUSST: Läuft die Lizenz, ist der Weg ein Update. Läuft sie nicht, kann die
	// bezahlte Fassung nicht aktualisieren — dann ist der ehrliche Weg die kostenlose
	// WebinarIgnition, die den Assistenten mitbringt. In beiden Fällen wird NICHTS angewendet
	// (kein to_session, kein Inline-Skript) — nur der Hinweis gesetzt.
	if ( ! empty( $bundle['requires'] ) && defined( 'WEBINARIGNITION_VERSION' )
		&& version_compare( WEBINARIGNITION_VERSION, (string) $bundle['requires'], '<' ) ) {
		if ( function_exists( 'webinarignition_fs' ) && webinarignition_fs()->can_use_premium_code() ) {
			$wi_ho_outdated = __( 'WebinarIgnition is out of date on this site. Update it once, then open this link again.', 'webinar-ignition' );
		} else {
			$wi_ho_outdated = __( 'Your licence has run out, so the paid version cannot update. Switch it off and activate the free WebinarIgnition — it is current and brings the assistant.', 'webinar-ignition' );
		}
		wi_agent_handoff_note( $wi_ho_outdated, admin_url( 'plugins.php' ), __( 'Open the plugin page', 'webinar-ignition' ) );
		// Der Quelle sagen, dass ihr Buendel GEHOLT, aber VERWORFEN wurde (Prueferbefund
		// 2026-09-12) — sonst meldete die Quell-Seite faelschlich Erfolg.
		wi_agent_handoff_mark_rejected( $source, $key );
		return;
	}

	// EIN LEERES BÜNDEL IST KEINE ÜBERGABE (Tobias 2026-08-05, Befund 1).
	// Er hat den Link auf einer echten Seite eingelöst und bekam dort „Noch nichts gesammelt" —
	// den Satz, den der Agent zeigt, wenn niemand etwas übergeben hat. Genau das ist die Falle:
	// dieser Satz beschreibt einen leeren Anfang, nicht eine gescheiterte Übergabe, und wer den
	// Link gerade geöffnet hat, liest ihn als „mein Werkzeug hat nichts gemerkt".
	//
	// Der Abruf kann erfolgreich sein und trotzdem nichts tragen: die Quelle schickt ihre
	// Feldliste inzwischen VOLLSTÄNDIG, auch die leeren Felder (siehe wi_prompter_handoff_issue()
	// dort). Kommt weder ein Fakt noch ein Text an, wird hier deshalb KEINE Sitzung geschrieben —
	// sonst überschriebe ein leeres Bündel den Stand, den der Gastgeber vielleicht schon hat.
	// Stattdessen ein ehrlicher Satz, der sagt, was er tun kann.
	$session = wi_agent_handoff_to_session( $bundle, $source );

	// Die Übergabe hat getragen (der Gastgeber hat seinen Plan wirklich hergebracht): ab hier ist
	// gesichert, dass er über die KI auf dieser Installation angekommen ist. Nur beim ersten Mal
	// merken — siehe wi_agent_handoff_remember_first_source().
	wi_agent_handoff_remember_first_source();

	// Und dem Opt-in sagen, dass es seine frühere Meldung (Impression/Connect) jetzt ERNEUT
	// schicken soll — mit der Herkunft. So wird der erste Opt-in dieser Installation RÜCKWIRKEND
	// zuordenbar, obwohl er vor der MCP-Berührung lag (Tobias 2026-10-02). Die Site wiederholt nur,
	// was sie ohnehin schon gemeldet hatte.
	if ( function_exists( 'wi_optin_ab_first_source_sync' ) ) {
		wi_optin_ab_first_source_sync( 'impression' );
		wi_optin_ab_first_source_sync( 'connect' );
	}

	$wi_ho_has_facts = ! empty( $session['fluidFacts'] ) && is_array( $session['fluidFacts'] );
	$wi_ho_has_text  = ( isset( $bundle['text'] ) && '' !== trim( (string) $bundle['text'] ) );
	if ( ! $wi_ho_has_facts && ! $wi_ho_has_text ) {
		wi_agent_handoff_note( __( 'That handover link arrived, but it carried no webinar content. Open the assistant on the website again, make sure your notes are still on screen there, and use the link once more.', 'webinar-ignition' ) );
		// Leeres Buendel = nicht angewendet: die Quelle darf keinen Erfolg zeigen (Prueferbefund
		// 2026-09-12).
		wi_agent_handoff_mark_rejected( $source, $key );
		return;
	}

	$json = wp_json_encode( $session );
	if ( ! $json ) {
		return;
	}

	// Eine frische Sitzungsnummer, damit ein laufendes Gespräch nicht überschrieben wird —
	// dasselbe Verhalten wie der "+"-Knopf oben in der Leiste. Das bisherige Gespräch bleibt
	// im Verlauf erreichbar.
	$sid = wp_generate_password( 16, false, false );

	$inline = 'try{var wiHoU=' . (int) get_current_user_id() . ';'
		. 'sessionStorage.setItem("wiAgentActiveSessionId_u"+wiHoU,' . wp_json_encode( $sid ) . ');'
		. 'localStorage.setItem("wiAgentActiveSessionId_u"+wiHoU,' . wp_json_encode( $sid ) . ');'
		. 'sessionStorage.setItem("wiAgentSession_v1_u"+wiHoU,' . wp_json_encode( $json ) . ');'
		. 'localStorage.removeItem("wiAgentSession_v1_u"+wiHoU);'
		// Den Schlüssel aus der Adresszeile nehmen: er ist verbraucht, und ein Neuladen soll
		// nicht in eine Fehlermeldung laufen, die nach einem Defekt aussieht.
		. 'if(window.history&&history.replaceState){var wiHoUrl=new URL(window.location.href);'
		. 'wiHoUrl.searchParams.delete("wi_handoff");wiHoUrl.searchParams.delete("wi_handoff_from");'
		. 'history.replaceState({},"",wiHoUrl.toString());}'
		. '}catch(e){}';

	wp_add_inline_script( 'wi-agent-admin', $inline, 'before' );

	// GANZ ZUM SCHLUSS, nicht vorher (Prüferbefund 11.08.). Jede Lernbuch-Notiz wartet auf dem
	// WordPress-Stapel bis zu 2 Sekunden, auch mit `blocking => false` — gemessen an einem toten
	// Ziel: 2013 ms. Stand der Aufruf vor wp_add_inline_script(), dann kostete ein nicht
	// erreichbares Lernbuch dem Gastgeber genau auf der Ankunftsseite 2 Sekunden, BEVOR sein
	// vorbefüllter Stand im Seitenquelltext stand. Jetzt ist die Übergabe fertig, wenn die Notiz
	// beginnt: was hier noch schiefgeht, kann sie nicht mehr beschädigen.
	wi_agent_handoff_record_arrival( $session, $bundle, $source, $key );
}
add_action( 'admin_enqueue_scripts', 'wi_agent_handoff_maybe_apply', 20 );

/**
 * Notieren, dass eine Übergabe hier wirklich angekommen ist (E-108 Teil 2).
 *
 * WARUM ES DAS BRAUCHT: Bis eben schwiegen beide Enden. Die öffentliche Seite stellt einen
 * Schlüssel aus und weiß danach nichts mehr; diese Datei nahm ihn entgegen und schrieb nirgends
 * auf, dass etwas ankam. Deshalb war sechs Tage lang nicht zu sehen, dass eine Gastgeberin längst
 * umgestiegen war — man wusste es nur, weil sie es drüben getippt hat.
 *
 * WAS REIST — und was ausdrücklich nicht:
 *
 * | Feld              | Inhalt                                          |
 * |-------------------|-------------------------------------------------|
 * | `event`           | `handoff_arrived`                                |
 * | `outcome`         | `handoff`                                        |
 * | `funnel_stage`    | `handoff`                                        |
 * | `tools`           | die NAMEN der gefüllten Felder, nie ihre Werte   |
 * | `chars_returned`  | wie viele Zeichen Text ankamen — eine Zahl       |
 * | `provider`        | die Herkunft, also der geprüfte Host             |
 *
 * Kein Titel, kein Kundenname, kein Satz aus der Einladung. Die Feldnamen sind der Bauplan, nicht
 * der Inhalt — und sie beantworten genau die Frage, die zählt: welche der sechzehn Angaben aus
 * wi_agent_handoff_fact_keys() ein Gastgeber mitbringt und welche jedes Mal fehlen. Die Zustimmungsprüfung liegt unverändert eine
 * Ebene tiefer in wi_agent_learn_emit(); hier wird sie nicht wiederholt und nicht umgangen.
 *
 * KEINE ZWEITE ZEILE PRO SCHLÜSSEL — und das ist heikler, als es aussieht. Der Schlüssel wird beim
 * Abholen bewusst nicht gelöscht und lebt 7 Tage; ein zweiter Aufruf derselben Adresse ist kein
 * zweiter Übergang. Zwei Prüferbefunde vom 11.08. stecken deshalb in der Reihenfolge unten:
 *
 * 1. Der Riegel wurde VOR der Zustimmungsprüfung gesetzt — und die liegt in wi_agent_learn_emit().
 *    Wer zum ersten Mal ankommt, hat noch nicht zugestimmt (das Häkchen setzt er erst drüben im
 *    Agenten). Er wurde also nicht notiert, aber für 7 Tage als „schon notiert" abgehakt. Genau
 *    die Gruppe, für die das hier gebaut wurde, wäre die einzige gewesen, die nie im Buch steht.
 *    Deshalb: erst zustimmen lassen, dann schreiben, und **erst nach dem Schreiben** abhaken.
 * 2. Ein Transient liegt auf Cloudways im Objekt-Cache und überlebt kein `wp cache flush` — den
 *    macht unsere eigene Ausliefer-Kette nach jedem Deploy. Der Riegel war also weg, wenn man ihn
 *    brauchte. Jetzt eine Option (`autoload` aus), die bei jedem Schreiben ihre eigenen Einträge
 *    älter als 7 Tage vergisst — beschränkt und trotzdem dauerhaft.
 *
 * Gemerkt wird nur der Fingerabdruck des Schlüssels, nie er selbst.
 *
 * @param array  $session Sitzungs-Abbild aus wi_agent_handoff_to_session().
 * @param array  $bundle  Antwort der Quelle.
 * @param string $source  Geprüfte Basis-Adresse.
 * @param string $key     Schlüssel aus der Adresszeile.
 * @return void
 */
function wi_agent_handoff_record_arrival( $session, $bundle, $source, $key ) {
	if ( ! function_exists( 'wi_agent_learn_emit' ) || ! function_exists( 'wi_agent_learn_consent_given' ) ) {
		return;
	}
	// Ohne Zustimmung wird nichts geschrieben — und deshalb auch nichts abgehakt. Stimmt derselbe
	// Gastgeber später zu und öffnet seinen Link erneut, wird die Ankunft dann notiert.
	if ( ! wi_agent_learn_consent_given() ) {
		return;
	}

	$hash = md5( (string) $key );
	$seen = get_option( 'wi_agent_handoff_seen', array() );
	$seen = is_array( $seen ) ? $seen : array();
	$now  = time();
	foreach ( $seen as $seen_hash => $seen_at ) {
		if ( (int) $seen_at < $now - ( 7 * DAY_IN_SECONDS ) ) {
			unset( $seen[ $seen_hash ] );
		}
	}
	if ( isset( $seen[ $hash ] ) ) {
		return;
	}

	$facts = ( isset( $session['fluidFacts'] ) && is_array( $session['fluidFacts'] ) ) ? $session['fluidFacts'] : array();
	$host  = (string) wp_parse_url( $source, PHP_URL_HOST );
	// Zeichen, nicht Bytes, und ohne Auszeichnung — sonst zählt jeder Umlaut doppelt und jedes
	// <p> mit. Gemessen werden soll, wie viel Text der Gastgeber mitbringt, nicht wie schwer er wiegt.
	$text = wp_strip_all_tags( isset( $bundle['text'] ) ? (string) $bundle['text'] : '' );

	wi_agent_learn_emit(
		'handoff_arrived',
		array(
			'outcome'        => 'handoff',
			'funnel_stage'   => 'handoff',
			'tools'          => array_keys( $facts ),
			'chars_returned' => function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text ),
			// Punkte überleben sanitize_key() nicht, Unterstriche schon — sonst stünde dort
			// `webinarignitioncom` und niemand liest den Host auf Anhieb.
			'provider'       => str_replace( '.', '_', $host ),
		)
	);

	$seen[ $hash ] = $now;
	update_option( 'wi_agent_handoff_seen', $seen, false );
}

/**
 * Erste-Herkunft-Spur (Teil B, Tobias wählte „Token + Abgleich" 2026-10-02).
 *
 * Wenn diese Installation per Handoff vom MCP-Server angekommen ist, wissen wir EINMALIG, woher
 * der Gastgeber kam. Das merken wir uns still in einer Option — nur beim ERSTEN Mal, damit der
 * ehrliche „erste Kontakt" stehen bleibt und nicht von späteren Aufrufen überschrieben wird.
 *
 * Es wird NICHTS übertragen: kein Kanal, keine Domain, keine Kennung. Nur der Grund („kam über
 * die KI") und der Installations-Abdruck (`wi_node_get_site_key`, sha256 der Home-URL) — der
 * denselben Wert hat wie auf dem Server, damit der Abgleich installationsscharf ist.
 *
 * @return void
 */
function wi_agent_handoff_remember_first_source() {
	if ( '' !== (string) get_option( 'wi_first_source', '' ) ) {
		return; // schon gesetzt — der erste Kontakt bleibt der erste.
	}
	update_option( 'wi_first_source', 'mcp', false );
	if ( function_exists( 'wi_node_get_site_key' ) ) {
		$sk = (string) wi_node_get_site_key();
		if ( '' !== $sk ) {
			update_option( 'wi_first_source_site_key', $sk, false );

			// Zuerst SCHAUEN, ob der Server die Herkunft schon kennt: dann ist die Site nicht die
			// einzige Quelle, und wir können uns den Melde-Aufruf sparen (Teil B, 2026-10-02).
			$already = false;
			$server  = (string) apply_filters( 'wi_optin_ab_first_source_server', 'https://mcp.webinarignition.com' );
			if ( '' !== $server && 0 === strpos( $server, 'https://' ) ) {
				$probe = wp_remote_get(
					trailingslashit( $server ) . 'api/funnel/source?sk=' . rawurlencode( preg_replace( '/[^a-z0-9:]/', '', strtolower( $sk ) ) ),
					array( 'timeout' => 2 )
				);
				if ( ! is_wp_error( $probe ) && 200 === (int) wp_remote_retrieve_response_code( $probe ) ) {
					$body = json_decode( (string) wp_remote_retrieve_body( $probe ), true );
					$already = ( is_array( $body ) && ! empty( $body['ok'] ) && ! empty( $body['via'] ) );
				}
			}

			// Dem Server sagen: „diese Installation kam über die KI". Er merkt sich das je Abdruck
			// und ordnet damit die früheren Opt-ins dieser Installation RÜCKWIRKEND zu.
			// Fire-and-forget — scheitert es, bleibt es bei der lokalen Spur.
			if ( ! $already ) {
				wp_remote_post(
					trailingslashit( $server ) . 'api/funnel/source',
					array(
						'timeout'  => 2,
						'blocking' => false,
						'headers'  => array( 'Content-Type' => 'application/json' ),
						'body'     => wp_json_encode(
							array(
								'sk'    => substr( preg_replace( '/[^a-z0-9:]/', '', strtolower( $sk ) ), 0, 40 ),
								'via'   => 'mcp',
								'event' => 'handoff',
							)
						),
					)
				);
			}
		}
	}
	update_option( 'wi_first_source_at', time(), false );
}

/**
 * Einen Hinweis über der Seite zeigen, wenn die Übergabe nicht geklappt hat.
 *
 * Ehrlich und ohne Technik-Kauderwelsch: der Gastgeber soll wissen, was er tun kann, nicht
 * welcher HTTP-Code zurückkam.
 *
 * MIT OPTIONALEM LINK (Tobias 2026-09-12): Für den Fall „diese Installation ist zu alt" reicht
 * ein Satz nicht — der Gastgeber muss die Plugin-Seite SEINER Installation öffnen können. Der
 * Link wird deshalb als esc_url() gesetzt und bekommt einen eigenen Linktext; kein Roh-URL im
 * Fließtext. Ohne $url bleibt der Aufruf Zeichen für Zeichen der alte — alle bisherigen
 * Aufrufstellen funktionieren unverändert.
 *
 * @param string $message   Text.
 * @param string $url       Optional: Ziel-Adresse (z. B. admin_url('plugins.php')).
 * @param string $link_text Optional: sichtbarer Linktext, nur wenn $url gesetzt ist.
 * @return void
 */
function wi_agent_handoff_note( $message, $url = '', $link_text = '' ) {
	$message = (string) $message;
	if ( '' === $message ) {
		return;
	}
	$url       = (string) $url;
	$link_text = (string) $link_text;
	add_action(
		'admin_notices',
		static function () use ( $message, $url, $link_text ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( $message );
			if ( '' !== $url ) {
				echo ' <a href="' . esc_url( $url ) . '">' . esc_html( $link_text ) . '</a>';
			}
			echo '</p></div>';
		}
	);
}
