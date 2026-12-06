<?php
/**
 * WebinarIgnition — Launch-Kit (P6 v4.0): Einladungsserie, Teleprompter-Skript, Einladungs-Konsole.
 *
 * WAS HIER ENTSTEHT UND WARUM ES HIER ENTSTEHT
 *
 * Der Gastgeber klickt im Agenten einmal auf Senden. Danach steht sein Webinar: Kampagne,
 * Registrierungsseite, Danke-Seite und die Mails, die WebinarIgnition selbst verschickt. Was
 * ihm bis heute fehlte, ist alles, womit er ueberhaupt jemanden HINEIN bekommt — und der Text,
 * den er am Webinartag spricht. Ein fertig gebautes Webinar ohne eine einzige verschickte
 * Einladung hat null Teilnehmer.
 *
 * Deshalb haengt sich diese Datei an `wi_capability_invoked` (der Haken existiert seit
 * wi-capability-kernel.php:733) und laeuft, NACHDEM `wi_create_webinar` erfolgreich war. Das
 * ist bewusst so herum: schlaegt der Aufruf hier fehl, steht die Kampagne trotzdem. Es gibt
 * keinen Weg, auf dem dieser Zusatz einen Bau kaputtmachen kann.
 *
 * ZWEI DINGE, DIE NICHT ANGEFASST WERDEN
 *
 * 1. KEINE zweite Bau-Strecke. Der Kern (`WI_Capability_Kernel`) bleibt unveraendert; hier
 *    haengt nur ein Zuhoerer an einem Haken, den er selbst schon feuert.
 * 2. KEINE Feld-Erlaubnisliste im alten Manager. Gespeichert wird direkt auf dem
 *    Kampagnen-Objekt, genauso wie persist_agent_thread_on_campaign() es fuer den
 *    Gespraechsverlauf tut — ein Feld, ein update_option, keine Migration.
 *
 * DIE VIERER-KETTE FUER DIE DREI BONUS-ANTWORTEN
 *
 * `opening_hook`, `usp` und `testimonial_line` werden auf der oeffentlichen Seite gefragt (1),
 * stehen auf der Erlaubnisliste in wi-agent-chat.php (2) und in der Faktenleiste (3). Gelesen
 * hat sie bis 4.17.203 NICHTS (gemessen: null Treffer ausserhalb dieser drei Stellen). Der
 * Bauauftrag traegt sie seit #A1466 als eigene Saetze mit — hier werden sie daraus wieder
 * herausgelesen und wirklich benutzt: der Hook ist der erste Satz des Teleprompters, das
 * Ergebnis traegt die Einladungsserie, die Staerke steht in jeder der vier Mails.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Die vier Einladungssorten, in der Reihenfolge, in der sie verschickt werden.
 *
 * Dieselbe Serie, die der Chat-Prompt seit P134 beschreibt (wi-agent-chat.php, Abschnitt
 * INVITATION EMAILS) — dort aber nur als Gespraechstext, der mit dem Verlauf verschwindet.
 *
 * @return array<string,string> Schluessel => Bezeichnung fuer den Gastgeber.
 */
function wi_launch_kit_invitation_kinds() {
	return array(
		'announcement' => __( 'Announcement', 'webinar-ignition' ),
		'curiosity'    => __( 'Curiosity', 'webinar-ignition' ),
		'last_call'    => __( 'Last call', 'webinar-ignition' ),
		'missed_it'    => __( 'Missed it', 'webinar-ignition' ),
	);
}

/**
 * Die Kanal-Schluessel, die der Schreib-Prompt versteht.
 *
 * KANAL-ACHSE (2026-08-25, THEMA-einladungstexte-und-buzzer.md): derselbe Wortschatz wie im
 * Prompter (wi_prompter_invite_section_spec). 'list' ist die E-Mail-Liste — der bisherige
 * und weiterhin der Standard-Fall.
 *
 * @return array<string,string>
 */
function wi_launch_kit_channels() {
	return array(
		'list'      => __( 'Email list', 'webinar-ignition' ),
		'personal'  => __( 'A direct message to one person', 'webinar-ignition' ),
		'facebook'  => __( 'Facebook group/post', 'webinar-ignition' ),
		'whatsapp'  => __( 'WhatsApp', 'webinar-ignition' ),
		'instagram' => __( 'Instagram', 'webinar-ignition' ),
		'linkedin'  => __( 'LinkedIn', 'webinar-ignition' ),
		'telegram'  => __( 'Telegram', 'webinar-ignition' ),
		'youtube'   => __( 'YouTube community', 'webinar-ignition' ),
	);
}

/**
 * Einen rohen Kanal-Begriff auf einen bekannten Schluessel normalisieren.
 *
 * @param mixed $raw Rohwert (z. B. "email", "E-Mail", "facebook group").
 * @return string Bekannter Schluessel oder '' wenn unerkannt.
 */
function wi_launch_kit_normalize_channel( $raw ) {
	if ( ! is_string( $raw ) ) {
		return '';
	}
	$c = strtolower( trim( $raw ) );
	if ( in_array( $c, array( 'email', 'emails', 'e-mail', 'mail', 'liste', 'list', 'newsletter' ), true ) ) {
		return 'list';
	}
	if ( in_array( $c, array( 'personal', 'direct', 'ein freund', 'one person' ), true ) ) {
		return 'personal';
	}
	$known = wi_launch_kit_channels();
	if ( isset( $known[ $c ] ) ) {
		return $c;
	}
	// Teilwort-Matching fuer zusammengesetzte Angaben wie "facebook group" oder "youtube community".
	foreach ( array_keys( $known ) as $key ) {
		if ( false !== strpos( $c, $key ) ) {
			return $key;
		}
	}
	return '';
}

/**
 * Aus dem Bauauftrag/Thread den Kanal erkennen, auf dem der Gastgeber seine Leute erreicht.
 *
 * KANAL-ACHSE: der Gastgeber hat im Gespraech gesagt, wen er auf Knopfdruck erreichen kann
 * (Facebook-Gruppe, WhatsApp-Runde, Mailwerkzeug, ...). Das muss das Launch-Kit wissen, damit
 * die vier Zeitpunkte fuer DIESEN Kanal geschrieben werden statt immer als E-Mail.
 *
 * PRIMÄRQUELLE ist der bestätigte facts.channel-Wert aus dem Gespräch (Prompter): der Host hat
 * die Kanalfrage ausdrücklich beantwortet, da wird nichts geraten. Der Freitext-Rückfall
 * (wi_launch_kit_detect_channel_from_text) rät nur, wenn kein bestätigter Wert vorliegt — und
 * dann bewusst konservativ, damit die vier Zeitpunkte NICHT im falschen Kanal landen, wenn der
 * Host keinen Kanal nannte (Standard bleibt 'list' = E-Mail).
 *
 * @param string $intent Der Gespraechsfaden / Bauauftrag des Gastgebers.
 * @param array  $args   Create-Argumente (koennen ein facts.channel tragen).
 * @return string Kanal-Schluessel, Standard 'list'.
 */
function wi_launch_kit_detect_channel( $intent, $args ) {
	$args = is_array( $args ) ? $args : array();
	// Primär: der bestätigte facts.channel-Wert. Er liegt im Create-Schritt entweder direkt
	// (args['channel']) oder als Teil eines facts-Objekts (args['facts']['channel']).
	$confirmed = '';
	if ( ! empty( $args['channel'] ) ) {
		$confirmed = $args['channel'];
	} elseif ( isset( $args['facts'] ) && is_array( $args['facts'] ) && ! empty( $args['facts']['channel'] ) ) {
		$confirmed = $args['facts']['channel'];
	}
	if ( '' !== $confirmed ) {
		$c = wi_launch_kit_normalize_channel( $confirmed );
		if ( '' !== $c ) {
			return $c;
		}
	}
	// Rückfall: konservativ aus dem Wortlaut raten.
	return wi_launch_kit_detect_channel_from_text( (string) $intent );
}

/**
 * Kanal konservativ aus dem Gesprächsfaden raten — nur der letzte Ausweg, wenn kein
 * bestätigter facts.channel-Wert vorliegt.
 *
 * Drei bewusste Absicherungen gegen False-Positives (Prüfer-Befund, 2026-08-25):
 *  1. NUR die Gastgeber-Zeilen ("Host: ") werden durchsucht. Der Faden enthält auch
 *     Agent-Antworten ("Agent: "), und der Agent erwähnt früh "their YouTube channel, a social
 *     or LinkedIn profile" — das würde sonst einen Kanal erzeugen, den der Host nie nannte.
 *  2. Wortgrenzen statt Teilwort-Matching: strpos($hay,'personal') traf "personal development"
 *     — deshalb wird 'personal' hier GAR NICHT mehr aus Freitext erkannt (zu mehrdeutig,
 *     siehe unten). Die übrigen Kanäle werden nur als ganze Wörter erkannt.
 *  3. Negations-Guard: "kein/keine/no/... facebook" nennt den Kanal NICHT, es verneint ihn.
 *     Eine Verneinung direkt vor dem Kanalwort (bis zu zwei Wörter davor) annulliert den Treffer.
 *
 * 'personal' (direkte Nachricht an eine Person) kommt ausschließlich über den bestätigten
 * facts.channel-Wert der Primärquelle — "personal development/growth/brand/finance/trainer"
 * sind extrem häufige Themen und würden im Freitext sonst ständig einen falschen Kanal erzeugen.
 *
 * @param string $intent Gesprächsfaden / Bauauftrag.
 * @return string Kanal-Schluessel, Standard 'list'.
 */
function wi_launch_kit_detect_channel_from_text( $intent ) {
	$hay = strtolower( (string) $intent );
	if ( '' === $hay ) {
		return 'list';
	}
	// Nur die Host-Zeilen durchsuchen; fehlt das "Host:"-Präfix (reiner Bauauftrag ohne
	// Dialogblock), fällt auf den ganzen Text zurück — der Bauauftrag enthält nur Host-Worte.
	$host_lines = array();
	foreach ( preg_split( '/\R/', $hay ) as $line ) {
		if ( 0 === strpos( ltrim( $line ), 'host:' ) ) {
			$host_lines[] = $line;
		}
	}
	$host = ( '' !== $host_lines ) ? implode( ' ', $host_lines ) : $hay;

	$negations = array( 'kein', 'keine', 'keinen', 'keiner', 'keinem', 'no', 'not', 'nicht', 'nie', 'ohne' );
	// 'personal' bewusst NICHT hier: nur über den bestätigten facts.channel-Wert (siehe oben).
	$channel_words = array( 'whatsapp', 'facebook', 'instagram', 'linkedin', 'telegram', 'youtube' );
	foreach ( $channel_words as $word ) {
		if ( ! preg_match( '/\b' . preg_quote( $word, '/' ) . '\b/u', $host, $m, PREG_OFFSET_CAPTURE ) ) {
			continue;
		}
		// Negations-Guard: die letzten bis zu zwei Wörter vor dem Kanalwort. Bewusst kurz —
		// "keine Liste, nur eine facebook gruppe" verneint die LISTE, nicht facebook; ein längerer
		// Rückblick würde das "keine" als Negation von facebook fehldeuten (Prüfer-Befund-Test).
		$before = trim( substr( $host, 0, $m[0][1] ) );
		$trail  = preg_split( '/\s+/', $before );
		$trail  = array_slice( $trail, -2 );
		$negated = false;
		foreach ( $trail as $w ) {
			$w = strtolower( preg_replace( '/[^a-zäöüß-]/u', '', (string) $w ) );
			if ( in_array( $w, $negations, true ) ) {
				$negated = true;
				break;
			}
		}
		if ( ! $negated ) {
			return $word;
		}
	}
	// E-Mail zuletzt — und nur, wenn sie klar genannt wird. Sonst Standard 'list'.
	foreach ( array( 'e-mail', 'email', 'mailingliste', 'mail liste', 'newsletter', 'liste' ) as $needle ) {
		if ( false !== strpos( $host, $needle ) ) {
			return 'list';
		}
	}
	return 'list';
}

/**
 * Die Schreib-Spezifikation fuer einen Kanal — der Teil des System-Prompts, der die vier
 * Zeitpunkte in die Form des KANALS bringt statt immer in eine Mail.
 *
 * Spiegelbild von wi_prompter_invite_section_spec() im Prompter. Bei 'list' (E-Mail, der
 * bisherige und Standard-Fall) wird NICHTS angehaengt — das bestehende Mail-Verhalten bleibt
 * unveraendert.
 *
 * @param string $channel Kanal-Schluessel aus wi_launch_kit_channels().
 * @return string Leer bei 'list', sonst ein Instruktionsblock.
 */
function wi_launch_kit_channel_spec( $channel ) {
	// WISSEN ZUM RELAY (Tobias 2026-09-12): Kanal-Spezialtexte kommen vom Relay
	// (Feld 'launch_kit', Section 'channel-<kanal>'). Ohne Relay bleibt der E-Mail-Standard.
	$channel = sanitize_key( (string) $channel );
	if ( '' === $channel || 'list' === $channel ) {
		return '';
	}
	$relay = function_exists( 'wi_agent_chat_prompt_section' ) ? wi_agent_chat_prompt_section( 'launch_kit', 'channel-' . $channel ) : '';
	return ( '' !== $relay ) ? $relay : '';
}

/**
 * WISSEN ZUM RELAY: schlanke Offline-Fassung der Launch-Material-Prompts.
 *
 * Bewusst ohne die ausfuehrlichen Regeln; die Launch-Materialien bleiben benutzbar, aber
 * das Wissen reist nicht mit.
 *
 * @param string $part 'invitations'|'teleprompter'|'slides'.
 * @param string $lang Sprache.
 * @return string
 */
function wi_launch_kit_fallback_prompt( $part, $lang = '' ) {
	$lang  = ( '' !== (string) $lang ) ? (string) $lang : 'the language of the topic below';
	$intro = "You write the launch material a webinar host needs to fill the room and to hold it (offline short version: the full guidance could not be loaded from the server right now). Return ONE JSON object and nothing else. Shape:\n";
	$close = 'Write everything in ' . $lang . '. Never invent a price, a number, a testimonial or a claim the host did not make.';
	if ( 'teleprompter' === $part ) {
		return $intro . '{"teleprompter":{"opening":"…","sections":[{"minute":"0-1","heading":"…","script":"…"}]}}' . "\n\n"
			. "TELEPROMPTER — a spoken 10-minute script (an opening plus six to eight short sections with minute ranges and a heading). Natural spoken sentences, no bullets, no stage directions. If an opening hook is given below, use it as the opening.\n\n" . $close;
	}
	if ( 'slides' === $part ) {
		return $intro . '{"slides":{"slide name":"<svg …>…</svg>"}}' . "\n\n"
			. "SLIDES — one self-contained animated visual per given slide name, keys matching exactly. Minimal legible text.\n\n" . $close;
	}
	return $intro . '{"invitations":[{"kind":"announcement","subject":"…","body":"…"},{"kind":"curiosity",…},{"kind":"last_call",…},{"kind":"missed_it",…}]}' . "\n\n"
		. "INVITATIONS — write the four messages (announcement, curiosity, last call, missed it) as one JSON object. No merge tags; use the real title, the date and the full registration URL.\n\n" . $close;
}

/**
 * WISSEN ZUM RELAY: schlanke Offline-Fassung des interaktiven Marker-Blocks.
 *
 * @return string
 */
function wi_launch_kit_fallback_interactive() {
	return "INTERACTIVE TRIGGER MARKERS — embed these as their OWN line inside the 'script' of the section whose spoken words they belong to: [TRIGGER:CTA \"label:URL\"], [TRIGGER:POLL \"question\"], [TRIGGER:THUMBS], [TRIGGER:SLIDE \"slide name\"], [TRIGGER:SKIP \"section name\"]. One CTA near the offer moment, at most two other markers. Do NOT write any slide HTML here.";
}

/**
 * Kampagnen-Objekt lesen.
 *
 * @param int $campaign_id Kampagne.
 * @return object|null
 */
function wi_launch_kit_campaign( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return null;
	}
	$data = get_option( 'webinarignition_campaign_' . $campaign_id );
	return is_object( $data ) ? $data : null;
}

/**
 * Kampagnen-Objekt frisch aus der Datenbank lesen, an jedem Zwischenspeicher vorbei.
 *
 * `get_option()` beantwortet einen zweiten Aufruf im selben Prozess aus dem
 * Arbeitsspeicher. Das ist normalerweise richtig und schnell — hier ist es falsch: zwischen
 * dem ersten und dem zweiten Lesen liegt der Modellaufruf, also 64 bis 72 Sekunden, in denen
 * der Gastgeber in einem anderen Prozess seine Kampagne aendert. Wer dann die eigene alte
 * Kopie zurueckschreibt, loescht dessen Arbeit.
 *
 * @param int $campaign_id Kampagne.
 * @return object|null
 */
function wi_launch_kit_campaign_fresh( $campaign_id ) {
	global $wpdb;
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return null;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", 'webinarignition_campaign_' . $campaign_id ) );
	if ( null === $raw ) {
		return null;
	}
	$data = maybe_unserialize( $raw );
	return is_object( $data ) ? $data : null;
}

/**
 * Alle Zwischenspeicher zu dieser Kampagne vergessen.
 *
 * Dieselbe Dreier-Kette wie wi_sc_update_campaign_option_raw() in wi-page-mode-admin.php:
 * der Eintrag selbst, `alloptions` (dort liegt er, wenn die Zeile noch autoload=yes traegt)
 * und `notoptions`. Dazu der statische Kampagnen-Zwischenspeicher des Managers, der sonst
 * bis zum Ende des Requests den alten Stand ausliefert.
 *
 * @param string $option_name Optionsname.
 * @return void
 */
function wi_launch_kit_forget_campaign_caches( $option_name ) {
	if ( function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( $option_name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}
	if ( class_exists( 'WebinarignitionManager' ) ) {
		WebinarignitionManager::webinarignition_flush_webinar_data_cache( $option_name );
	}
}

/**
 * EIN Feld auf der Kampagne setzen — und sonst nichts anfassen.
 *
 * WARUM NICHT EINFACH "FRISCH LESEN UND SCHREIBEN"
 *
 * Zwischen Lesen und Schreiben passt immer ein anderer. Frisch zu lesen verkuerzt das
 * Fenster von 72 Sekunden auf Sekundenbruchteile, schliesst es aber nicht. Deshalb traegt
 * das UPDATE den alten Stand als Bedingung mit: `WHERE option_value = <was ich gelesen
 * habe>`. Hat in der Zwischenzeit jemand geschrieben, trifft die Bedingung nicht mehr, die
 * Zeile bleibt unberuehrt — und der Versuch laeuft mit dessen Stand noch einmal.
 *
 * WARUM DER VERGLEICH BYTEWEISE SEIN MUSS
 *
 * `wp_options.option_value` steht auf einer Kollation, die Gross- und Kleinschreibung
 * ignoriert (auf Staging gemessen: `utf8mb4_unicode_520_ci`; WordPress legt die Spalte
 * immer mit einer `_ci`-Variante an). Ein gewoehnliches `=` haelt damit "gastgeber webinar"
 * und "Gastgeber Webinar" fuer denselben Wert: der Waechter greift nicht, und der Lauf
 * schreibt seinen alten Stand darueber. Nachgestellt am 04.08.2026 — Titel mitten im Lauf
 * nur in der Schreibweise geaendert, danach stand er wieder klein da. Deshalb werden beide
 * Seiten des Vergleichs als Bytefolge gelesen (`CAST( … AS BINARY )`). Erst damit gibt es
 * keinen Moment mehr, in dem dieser Lauf etwas ueberschreibt, das er nicht gesehen hat.
 *
 * `option_name` traegt weiterhin den eindeutigen Schluessel der Tabelle, die Bedingung
 * trifft also hoechstens eine Zeile — der Bytevergleich kostet keinen Index.
 *
 * @param int    $campaign_id Kampagne.
 * @param string $field       Feldname auf dem Kampagnen-Objekt.
 * @param mixed  $value       Neuer Wert (bei $remove egal).
 * @param bool   $remove      True = Feld entfernen statt setzen.
 * @return bool
 */
function wi_launch_kit_write_campaign_field( $campaign_id, $field, $value, $remove = false ) {
	global $wpdb;
	$campaign_id = absint( $campaign_id );
	$field       = (string) $field;
	if ( $campaign_id < 1 || '' === $field ) {
		return false;
	}
	$name = 'webinarignition_campaign_' . $campaign_id;

	for ( $attempt = 0; $attempt < 3; $attempt++ ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) );
		if ( null === $raw ) {
			return false;
		}
		$data = maybe_unserialize( $raw );
		if ( ! is_object( $data ) ) {
			return false;
		}
		$old = clone $data;
		if ( $remove ) {
			if ( ! isset( $data->$field ) ) {
				return true;
			}
			unset( $data->$field );
		} else {
			$data->$field = $value;
		}
		$new = maybe_serialize( $data );
		if ( (string) $new === (string) $raw ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST( option_value AS BINARY ) = CAST( %s AS BINARY )",
				$new,
				$name,
				$raw
			)
		);
		if ( $rows ) {
			wi_launch_kit_forget_campaign_caches( $name );
			do_action( 'updated_option', $name, $old, $data );
			return true;
		}
	}
	return false;
}

/**
 * Das gespeicherte Kit einer Kampagne.
 *
 * @param int $campaign_id Kampagne.
 * @return array|null Kit oder null, wenn noch keins gebaut wurde.
 */
function wi_launch_kit_get( $campaign_id ) {
	$data = wi_launch_kit_campaign( $campaign_id );
	if ( ! $data || empty( $data->wi_launch_kit_json ) ) {
		return null;
	}
	$kit = json_decode( (string) $data->wi_launch_kit_json, true );
	return is_array( $kit ) ? $kit : null;
}

/**
 * Kit auf der Kampagne ablegen.
 *
 * @param int   $campaign_id Kampagne.
 * @param array $kit         Geprueftes Kit.
 * @return bool
 */
function wi_launch_kit_store( $campaign_id, $kit ) {
	if ( ! is_array( $kit ) ) {
		return false;
	}
	// Hier lagen bis 4.17.208 Titel und Status des Gastgebers begraben: gelesen wurde vor dem
	// Modellaufruf, geschrieben 72 Sekunden danach — mit der eigenen alten Kopie des ganzen
	// Objekts. Jetzt wandert nur noch dieses eine Feld in die Zeile.
	return wi_launch_kit_write_campaign_field( $campaign_id, 'wi_launch_kit_json', wp_json_encode( $kit ) );
}

/**
 * Steht ein Teil des Kits — hat er Inhalt, den der Gastgeber sehen kann?
 *
 * "Steht" ist eine Inhalts-Frage, keine Quittungs-Frage. `parts` (die Bau-Quittung) sagt, ob
 * der LETZTE Versuch fuer den Teil geklappt hat; hier zaehlt nur, ob etwas da ist. Ein alter
 * guter Teil steht weiter, auch wenn der letzte Neubau-Versuch scheiterte — genau das ist die
 * Grundlage fuer "ein gescheiterter Teil laesst den alten stehen" (Befund 1+2).
 *
 * @param array  $kit  Kit.
 * @param string $part 'invitations' | 'teleprompter'.
 * @return bool
 */
function wi_launch_kit_part_stands( $kit, $part ) {
	if ( ! is_array( $kit ) ) {
		return false;
	}
	if ( 'invitations' === $part ) {
		return ! empty( $kit['invitations'] ) && is_array( $kit['invitations'] );
	}
	if ( 'teleprompter' === $part ) {
		return ! empty( $kit['teleprompter'] ) && is_array( $kit['teleprompter'] ) && ! empty( $kit['teleprompter']['sections'] );
	}
	return false;
}

/**
 * Stehen beide Teile — erst dann ist ein Lauf ein voller Erfolg.
 *
 * Befund 1+2, Regel 4: scheitert ein Teil, aber der andere steht, wird gespeichert (Fortschritt
 * geht nicht verloren), aber die Fehlermeldung fuer den Gastgeber bleibt stehen statt geloescht
 * zu werden. Aufgeraeumt wird die Meldung nur, wenn BEIDE Teile stehen.
 *
 * @param array $kit Kit.
 * @return bool
 */
function wi_launch_kit_all_parts_ok( $kit ) {
	return wi_launch_kit_part_stands( $kit, 'invitations' ) && wi_launch_kit_part_stands( $kit, 'teleprompter' );
}

/**
 * Den doppelten Anfang entfernen (Tobias 2026-10-06).
 *
 * BEOBACHTET: Das Modell schreibt den `opening`-Satz noch einmal als ersten Satz von section[0].
 * Der Gastgeber liest den Einstieg dann zweimal, bevor der Vortrag überhaupt losgeht — gemessen
 * an Kampagne 9403 ("Der Cursor blinkt in der LinkedIn-Nachricht. … Kennst du das?" stand wörtlich
 * im opening UND als erster Blocksatz von Abschnitt 1).
 *
 * Die Normalform: `opening` trägt den Einstieg, section[0] beginnt mit dem NÄCHSTEN Satz. Steht
 * der opening-Text (oder sein erster Satz) wörtlich am Anfang von section[0], wird er dort
 * abgeschnitten. Reine Textpflege auf dem fertigen Kit — keine Inhalte gehen verloren, nur die
 * Wiederholung. Nur der ERSTE Abschnitt wird angefasst.
 *
 * @param array $kit Kit.
 * @return array Kit mit entdoppeltem Anfang.
 */
function wi_launch_kit_dedupe_opening( $kit ) {
	if ( ! is_array( $kit ) || empty( $kit['teleprompter'] ) || ! is_array( $kit['teleprompter'] ) ) {
		return $kit;
	}
	$tele    = $kit['teleprompter'];
	$opening = isset( $tele['opening'] ) ? trim( (string) $tele['opening'] ) : '';
	if ( '' === $opening || empty( $tele['sections'][0]['script'] ) ) {
		return $kit;
	}
	$first = (string) $tele['sections'][0]['script'];

	// Ein Präfix-Finder: liefert die BYTE-Länge des Vorkommens von $needle am Anfang von $hay,
	// wenn sie sich nur in Whitespace unterscheiden — sonst 0.
	//
	// ZWEI HARTE GRENZEN (Prüfer-Fund 1+2, 2026-10-06): Der Vergleich endet an einer WORT-GRENZE.
	// Ohne die Grenze matchte "Kennst du das" auch "Kennst du das Buch?" und der Schnitt fraß
	// "das Buch" mit (Über-Schnitt). Und preg_quote MUSS den Delimiter '/' kennen, sonst bricht
	// jedes "/" im Text (z. B. "1/3") die Regex und der Fix fällt still aus.
	$prefix_len = static function ( $hay, $needle ) {
		$needle = trim( (string) $needle );
		if ( '' === $needle || '' === trim( (string) $hay ) ) {
			return 0;
		}
		$parts = preg_split( '/\s+/u', $needle );
		$parts = array_map(
			static function ( $p ) {
				return preg_quote( $p, '/' );
			},
			$parts
		);
		// Nach dem letzten Wort MUSS eine Wort-Grenze liegen (Whitespace, Satzzeichen oder Ende).
		$re = '/^\s*' . implode( '\s+', $parts ) . '(?=[\s\.,;:!\?""„“\-—…]|$)/u';
		if ( preg_match( $re, (string) $hay, $m ) ) {
			return strlen( $m[0] );
		}
		return 0;
	};

	// 1) Ganzer opening-Text am Anfang von section[0]? NUR wenn der opening als GANZER Satz endet
	//    (Textende = Satzzeichen, Ellipse oder Doppelpunkt einer Überschrift) — sonst würde ein
	//    Fragment wie "Kennst du das" mitten in einen längeren Satz schneiden ("Kennst du das
	//    Buch?" → "Buch?", Prüfer-Fund 1). Die Zeichenklasse MUSS dieselben Zeichen kennen wie die
	//    Wortgrenze/der Strip unten (Prüfer-Nachfund: `…` fehlte → Dedupe fiel bei "Es ist soweit…" aus).
	$opening_complete = (bool) preg_match( '/[\.\!\?…]\s*$/u', $opening );
	$len = $opening_complete ? $prefix_len( $first, $opening ) : 0;
	// 2) Sonst: nur der erste Satz des opening (Modell kürzt gern) — nur wenn lang genug.
	if ( 0 === $len && preg_match( '/^(.*?[\.\!\?…])(\s|$)/u', $opening, $m ) && mb_strlen( trim( $m[1] ) ) >= 15 ) {
		$len = $prefix_len( $first, $m[1] );
	}
	// 3) Letzter Fall: opening ist GENAU der ganze section-Text (ohne Satzzeichen-Verlust) — nichts
	//    zu kürzen, sonst wäre section[0] leer. Der Guard greift unten ohnehin; hier nur Klarheit.
	if ( $len > 0 ) {
		$cut = substr( $first, $len );
		// Führende Satz-/Whitespace-Zeichen der Wiederholung entfernen — inkl. Komma/Semikolon
		// (Prüfer-Nachfund: "Kennst du das Gefühl, dass …" ließ sonst ein führendes Komma stehen).
		$cut = preg_replace( '/^[\s\.\!\?,;:"“”„“\-—–]+/u', '', (string) $cut );
		if ( '' !== trim( (string) $cut ) ) {
			$kit['teleprompter']['sections'][0]['script'] = trim( $cut );
		}
	}
	return $kit;
}

/**
 * Was der Gastgeber lesen soll, wenn der Lauf nicht durchkam.
 *
 * Bis 4.17.208 verschwand ein Fehlschlag spurlos: der WP_Error wurde weggeworfen, die
 * `error_log`-Zeile daneben feuert nur bei eingeschaltetem WP_DEBUG_LOG (auf Staging und den
 * meisten Kundenseiten: aus). Der Gastgeber sah wieder "not written yet" und den Knopf und
 * erfuhr nie, warum. Der Satz gehoert dorthin, wo er hinsieht.
 *
 * @param int    $campaign_id Kampagne.
 * @param string $message     Fertiger Satz fuer den Gastgeber.
 * @return bool True, wenn der Satz wirklich auf der Kampagne steht.
 */
function wi_launch_kit_store_failure( $campaign_id, $message ) {
	return wi_launch_kit_write_campaign_field(
		$campaign_id,
		'wi_launch_kit_error_json',
		wp_json_encode(
			array(
				'message' => (string) $message,
				'at'      => time(),
			)
		)
	);
}

/**
 * Den Fehlschlag vergessen, sobald es geklappt hat oder ein neuer Lauf startet.
 *
 * @param int $campaign_id Kampagne.
 * @return void
 */
function wi_launch_kit_clear_failure( $campaign_id ) {
	wi_launch_kit_write_campaign_field( $campaign_id, 'wi_launch_kit_error_json', null, true );
}

/**
 * Der zuletzt gescheiterte Lauf, wenn es einen gab.
 *
 * @param int $campaign_id Kampagne.
 * @return string Satz fuer den Gastgeber, sonst ''.
 */
function wi_launch_kit_get_failure( $campaign_id ) {
	$data = wi_launch_kit_campaign( $campaign_id );
	if ( ! $data || empty( $data->wi_launch_kit_error_json ) ) {
		return '';
	}
	$fail = json_decode( (string) $data->wi_launch_kit_error_json, true );
	return ( is_array( $fail ) && ! empty( $fail['message'] ) ) ? (string) $fail['message'] : '';
}

/**
 * Einen beschrifteten, in Anfuehrungszeichen gesetzten Satz aus dem Bauauftrag herausholen.
 *
 * Genau das Gegenstueck zu wiP6FactClauses() in assets/wi-agent-admin.js und dieselbe Machart
 * wie parse_primary_goal_from_intent() im Kern: nur die ausdrueckliche Marke zaehlt, nie geraten.
 *
 * @param string $intent Bauauftrag.
 * @param string $label  Beschriftung, z. B. 'Opening hook'.
 * @return string
 */
function wi_launch_kit_clause( $intent, $label ) {
	$intent = (string) $intent;
	if ( '' === $intent || false === stripos( $intent, $label . ':' ) ) {
		return '';
	}
	$pattern = '/(?<![A-Za-z])' . preg_quote( $label, '/' ) . ':\s*"([^"]{2,400})"/u';
	if ( preg_match( $pattern, $intent, $m ) ) {
		return sanitize_text_field( $m[1] );
	}
	return '';
}

/**
 * Wann das Webinar stattfindet — ausgeschrieben, in der Sprache des Webinars.
 *
 * ZWEI FEHLER, DIE HIER ZUSAMMENLAUFEN
 *
 * 1. Die Uhrzeit stand in `webinar_time`. Dieses Feld gibt es auf einem Kampagnen-Objekt
 *    nicht — es existiert nur auf Lead-/Webhook-Zeilen. Genau derselbe Griff war am
 *    29.07.2026 schon einmal in wi-agent-chat.php zu beheben (#E-008); die richtige Spalte
 *    heisst `webinar_start_time`. Ohne sie stand in keiner der vier Einladungen eine
 *    Uhrzeit — der Empfaenger wusste nicht, wann er kommen soll.
 * 2. Das Datum ging roh als "08-06-2026" ans Modell. Das liest sich als 8. Juni, und genau
 *    so schrieb das Modell es auch: "Monday, June 8, 2026" statt Donnerstag, 6. August.
 *    Betroffen ist jeder Termin mit Tag 1-12, also rund 39 Prozent aller Daten.
 *
 * Statt beides hier neu zu rechnen, laeuft es ueber den kanonischen Weg des Plugins:
 * WiEventSchedule kennt die kanonische UTC-Spalte, die Zeitzone der Kampagne (nicht die des
 * Servers — die oeffentliche Seite rechnet in Panama-Zeit) und schaltet fuer die Ausgabe in
 * die Sprache des Webinars. Der Monatsname steht damit ausgeschrieben da und ist in keiner
 * Leserichtung mehr zu verwechseln.
 *
 * @param object $data Kampagnen-Objekt.
 * @return string Leserlicher Termin, oder eine Ansage bei Evergreen.
 */
function wi_launch_kit_when( $data ) {
	if ( ! is_object( $data ) ) {
		return '';
	}
	$raw_date = isset( $data->webinar_date ) ? trim( (string) $data->webinar_date ) : '';
	if ( '' === $raw_date ) {
		return '';
	}
	if ( 'AUTO' === strtoupper( $raw_date ) ) {
		// Evergreen hat keinen festen Termin. Ein leeres Feld waere eine Einladung an das
		// Modell, sich einen auszudenken — also wird es ausdruecklich gesagt.
		return 'Evergreen: every participant picks their own start time. Never name a fixed date; write "at the time you choose when you register" or the equivalent in the language below.';
	}

	$when = '';
	if ( class_exists( 'WiEventSchedule' ) ) {
		$date = (string) WiEventSchedule::get_live_date_formatted( $data );
		$time = (string) WiEventSchedule::get_live_time_formatted( $data, null, true );
		$when = trim( $date . ( ( '' !== $date && '' !== $time ) ? ', ' . $time : $time ) );
	}
	if ( '' === $when ) {
		// Letzter Anker: ISO statt MM-TT-JJJJ. Auch das ist eine Zahlenfolge, aber eine, die
		// sich nicht verdrehen laesst.
		$parsed = DateTime::createFromFormat( 'm-d-Y', $raw_date );
		if ( $parsed instanceof DateTime ) {
			$when = $parsed->format( 'Y-m-d' );
			if ( ! empty( $data->webinar_start_time ) ) {
				$when .= ' ' . sanitize_text_field( (string) $data->webinar_start_time );
			}
			if ( ! empty( $data->webinar_timezone ) ) {
				$when .= ' (' . sanitize_text_field( (string) $data->webinar_timezone ) . ')';
			}
		}
	}
	return $when;
}

/**
 * Alles zusammentragen, was die Serie und das Skript brauchen.
 *
 * ZWEI WEGE, DIESELBEN FAKTEN
 *
 * Der automatische Weg bekommt die Argumente des Create-Schritts. Der Nachhol-Knopf der
 * Konsole hat sie nicht mehr — er lief bis 4.17.206 mit einem leeren Array, und damit bestand
 * der ganze Auftrag ans Modell aus drei Zeilen: Datum, Laenge, Adresse. Kein Titel, kein
 * Thema, keine Zielgruppe, keine Sprache. Was im ersten Fall in `intent` steht, liegt im
 * zweiten seit #A1245 als Gespraechsfaden auf der Kampagne — dieselben Saetze des
 * Gastgebers, nur eine Speicherstelle weiter. Von dort wird er hier gelesen.
 *
 * @param int                 $campaign_id Kampagne.
 * @param array<string,mixed> $args        Argumente des Create-Schritts (tragen den Bauauftrag).
 * @return array<string,string>
 */
function wi_launch_kit_brief( $campaign_id, $args ) {
	$data   = wi_launch_kit_campaign( $campaign_id );
	$args   = is_array( $args ) ? $args : array();
	$intent = isset( $args['intent'] ) ? (string) $args['intent'] : '';

	if ( '' === $intent && $data && ! empty( $data->wi_agent_thread_json ) && function_exists( 'wi_agent_build_thread_dialog_block' ) ) {
		$thread = json_decode( (string) $data->wi_agent_thread_json, true );
		if ( is_array( $thread ) ) {
			$intent = (string) wi_agent_build_thread_dialog_block( $thread );
		}
	}

	$brief = array(
		'title'            => ( ! empty( $args['title'] ) ) ? sanitize_text_field( (string) $args['title'] ) : '',
		'topic'            => ( is_array( $args ) && ! empty( $args['topic'] ) ) ? sanitize_text_field( (string) $args['topic'] ) : '',
		'audience'         => ( is_array( $args ) && ! empty( $args['target_audience'] ) ) ? sanitize_text_field( (string) $args['target_audience'] ) : '',
		'goal'             => ( is_array( $args ) && ! empty( $args['primary_goal'] ) ) ? sanitize_text_field( (string) $args['primary_goal'] ) : '',
		'host_info'        => ( is_array( $args ) && ! empty( $args['host_info'] ) ) ? sanitize_text_field( (string) $args['host_info'] ) : '',
		'language'         => ( is_array( $args ) && ! empty( $args['language'] ) ) ? sanitize_text_field( (string) $args['language'] ) : '',
		'participant_goal' => wi_launch_kit_clause( $intent, 'Participant goal' ),
		'testimonial_line' => wi_launch_kit_clause( $intent, 'Participant result' ),
		'opening_hook'     => wi_launch_kit_clause( $intent, 'Opening hook' ),
		'usp'              => wi_launch_kit_clause( $intent, 'Unique strength' ),
		// KANAL-ACHSE (2026-08-25): wen der Gastgeber auf Knopfdruck erreichen kann. Standard
		// 'list' (E-Mail) — nur wenn der Thread ein anderes Channel nennt, weicht die Serie ab.
		'channel'          => wi_launch_kit_detect_channel( $intent, $args ),
		'duration'         => '',
		'when'             => '',
		'register_url'     => '',
		'intent'           => '',
		// WAS DER HOST SCHON ABGESEGNET HAT (Befunde B5/B6, 2026-12-02): die Einladungstexte je
		// Kanal (Frontend/Prompter, inc/wi-invite-texts.php) und die freigegebenen Texte der
		// Kampagne (Titel, Anmeldeseite, Mails; inc/wi-approved-texts.php). Bis eben las der
		// Brief nur Kampagne und Gespraechsfaden — deshalb schrieb der Backend-Agent Einladungen
		// NEU, obwohl die abgesegneten danebenlagen. Gelesen wird hier, entschieden beim Bau
		// (wi_launch_kit_build_from_brief): nur leere Sorten werden geschrieben.
		'approved_invites' => array(),
		'approved_texts'   => array(),
	);

	// Die beiden Speicher lesen (Befunde B5/B6). Beide Getter sind weich: fehlt der Speicher
	// oder die Datei, bleibt der Eintrag leer und der Bau verhaelt sich wie vorher.
	if ( $campaign_id > 0 ) {
		// FRISCH LESEN (2026-12-02): im selben Prozess kann der Frontend-Agent die Texte gerade
		// geschrieben haben. `get_option()` beantwortet den zweiten Aufruf aus dem Speicher —
		// dann entschiede der Bau ueber einen veralteten Stand und schriebe neu, was eben erst
		// abgesegnet wurde. Dieselbe Dreier-Kette, die auch die Schreiber benutzen.
		if ( function_exists( 'wi_launch_kit_forget_campaign_caches' ) ) {
			wi_launch_kit_forget_campaign_caches( 'webinarignition_campaign_' . $campaign_id );
		}
		if ( function_exists( 'wi_invite_texts_get' ) ) {
			$wi_lk_invites = wi_invite_texts_get( $campaign_id );
			if ( is_array( $wi_lk_invites ) ) {
				$brief['approved_invites'] = $wi_lk_invites;
			}
		}
		if ( function_exists( 'wi_approved_texts_get' ) ) {
			$wi_lk_approved = wi_approved_texts_get( $campaign_id );
			if ( is_array( $wi_lk_approved ) ) {
				$brief['approved_texts'] = $wi_lk_approved;
			}
		}
		// Der freigegebene Titel schlaegt einen leeren Brief-Titel — nie umgekehrt: was der
		// Gastgeber genannt hat, bleibt stehen.
		if ( '' === $brief['title'] && ! empty( $brief['approved_texts']['title'] ) ) {
			$brief['title'] = sanitize_text_field( (string) $brief['approved_texts']['title'] );
		}
	}

	if ( '' !== $intent ) {
		// Der ganze Auftrag als Hintergrund — gekuerzt, damit ein langes Gespraech den Aufruf
		// nicht aufblaeht. Derselbe Deckel wie _agent_dialog im Kern.
		$brief['intent'] = function_exists( 'wi_agent_safe_cut' )
			? wi_agent_safe_cut( wp_strip_all_tags( $intent ), 4000 )
			: substr( wp_strip_all_tags( $intent ), 0, 4000 );
	}

	if ( $data ) {
		// `webinar_name` und `lp_headline` gibt es auf einer Kampagne nicht — beide waren
		// immer leer, der Titel fehlte also in jeder Einladung. Der Titel steht in
		// `webinarURLName2`; dieselbe Stelle liest wi_agent_snapshot_slice() bereits.
		if ( '' === $brief['title'] && ! empty( $data->webinarURLName2 ) ) {
			$brief['title'] = sanitize_text_field( (string) $data->webinarURLName2 );
		}
		if ( '' === $brief['topic'] && ! empty( $data->webinar_desc ) ) {
			$brief['topic'] = sanitize_text_field( wp_strip_all_tags( (string) $data->webinar_desc ) );
		}
		if ( '' === $brief['language'] && ! empty( $data->webinar_lang ) ) {
			$brief['language'] = sanitize_text_field( (string) $data->webinar_lang );
		}
		if ( '' === $brief['host_info'] && ! empty( $data->webinar_host ) ) {
			$brief['host_info'] = sanitize_text_field( (string) $data->webinar_host );
		}
		// #HostPhoto: the host's own photo (or verified Gravatar) rides along in the brief, so
		// an animated slide can show the real face instead of a stranger. Empty when no photo.
		$brief['host_photo'] = '';
		if ( is_object( $data ) && function_exists( 'webinarignition_get_host_image_url' ) ) {
			$brief['host_photo'] = (string) webinarignition_get_host_image_url( $data, true );
		}
		$brief['when'] = wi_launch_kit_when( $data );
		// Bei Evergreen ist die Aufnahmelaenge die wahre Dauer — dieselbe Rangfolge, die
		// wi_mail_notif_campaign_duration_minutes() beim Versand schon benutzt.
		if ( ! empty( $data->auto_video_length ) && (int) $data->auto_video_length > 0 ) {
			$brief['duration'] = (string) (int) $data->auto_video_length;
		} elseif ( ! empty( $data->webinar_start_duration ) ) {
			$brief['duration'] = sanitize_text_field( (string) $data->webinar_start_duration );
		}
		if ( class_exists( 'WebinarignitionManager' ) ) {
			$url = WebinarignitionManager::webinarignition_get_permalink( $data, 'registration' );
			if ( is_string( $url ) && '' !== $url ) {
				$brief['register_url'] = esc_url_raw( $url );
			}
			// Kurzlink mit UTM: die Einladung traegt eine huebsche, serverseitig messbare URL
			// statt einer langen UTM-Adresse. Ein vorhandener Link des Kanals wird wiederverwendet.
			if ( function_exists( 'wi_short_link_find_for_campaign' ) && function_exists( 'wi_short_link_create' ) ) {
				$campaign_id = ! empty( $data->id ) ? (int) $data->id : 0;
				if ( $campaign_id > 0 ) {
					$short_row = wi_short_link_find_for_campaign( $campaign_id, $brief['channel'] );
					if ( is_object( $short_row ) && ! empty( $short_row->code ) ) {
						$brief['register_url'] = esc_url_raw( home_url( '/' . $short_row->code ) );
					} else {
						$short = wi_short_link_create( $campaign_id, array( 'channel' => $brief['channel'] ) );
						if ( is_array( $short ) && ! empty( $short['short_url'] ) ) {
							$brief['register_url'] = esc_url_raw( $short['short_url'] );
						}
					}
				}
			}
		}
	}

	return $brief;
}

/**
 * Welche Einladungstexte des gebauten Kanals hat der Host schon abgesegnet? (Befunde B5/B6)
 *
 * EINE Regel fuer beide Stellen: der Auftrag an das Modell (nur die fehlenden Sorten schreiben)
 * und der Bau (abgesegnete Sorten nie ueberschreiben). Quelle ist der Kanal-Speicher des
 * Frontend-Agenten (`wi_invite_texts_json`), also genau die Texte, die der Host in seiner
 * eigenen Sprache und fuer seinen Kanal abgesegnet hat.
 *
 * @param array<string,mixed> $brief Aus wi_launch_kit_brief().
 * @return array{channel:string,kinds:array<string,array{subject:string,body:string}>,missing:string[]}
 */
function wi_launch_kit_approved_channel_texts( $brief ) {
	$channel = isset( $brief['channel'] ) ? (string) $brief['channel'] : 'list';
	if ( function_exists( 'wi_launch_kit_normalize_channel' ) ) {
		$channel = wi_launch_kit_normalize_channel( $channel );
	}
	if ( '' === $channel ) {
		$channel = 'list';
	}
	$kinds = wi_launch_kit_invitation_kinds();
	$out   = array();
	$map   = ( isset( $brief['approved_invites'] ) && is_array( $brief['approved_invites'] ) ) ? $brief['approved_invites'] : array();
	if ( ! empty( $map['channels'][ $channel ] ) && is_array( $map['channels'][ $channel ] ) ) {
		foreach ( $map['channels'][ $channel ] as $kind => $entry ) {
			if ( ! isset( $kinds[ $kind ] ) || ! is_array( $entry ) ) {
				continue;
			}
			$subject = isset( $entry['subject'] ) ? trim( (string) $entry['subject'] ) : '';
			$body    = isset( $entry['body'] ) ? trim( (string) $entry['body'] ) : '';
			// Ein leerer Eintrag ist kein abgesegneter Text. Ein fehlender Betreff ist bei
			// WhatsApp, Instagram und Telegram normal — dort zaehlt der Text.
			if ( '' === $body && '' === $subject ) {
				continue;
			}
			$out[ $kind ] = array(
				'subject' => $subject,
				'body'    => $body,
			);
		}
	}
	return array(
		'channel' => $channel,
		'kinds'   => $out,
		'missing' => array_values( array_diff( array_keys( $kinds ), array_keys( $out ) ) ),
	);
}

/**
 * Der Auftrag an das Modell — eine Anfrage pro Teil, nicht mehr fuer beides.
 *
 * Frueher standen Einladungen und Skript in EINEM Aufruf; gemessen auf Staging schlugen
 * 41 % der Laeufe fehl, weil der gemeinsame max_tokens-Deckel zu klein war (siehe
 * wi_launch_kit_build_from_brief). Der Teil hier bestimmt, welches Stueck das Modell baut.
 *
 * @param array<string,string> $brief Aus wi_launch_kit_brief().
 * @param string               $part  'invitations' | 'teleprompter'.
 * @return array<int,array<string,string>> Nachrichten fuer den Relay.
 */
function wi_launch_kit_messages( $brief, $part = 'invitations' ) {
	// Ein Auftrag ohne 'language' warf hier eine PHP-Warnung in jedes Fehlerprotokoll
	// (gefunden 29.08. beim Folien-Test). Fehlt der Schluessel, gilt dasselbe wie bei
	// leerem Wert: die Sprache des Themas.
	$lang = ! empty( $brief['language'] ) ? $brief['language'] : 'the language of the topic below';

	$interactive = ( function_exists( 'wi_host_teleprompter_enabled' ) && wi_host_teleprompter_enabled() );

	/**
	 * Lessons learned from past host ratings (WI-INTERACTIVE). Returns a short instruction list or ''.
	 * Reads the same Node digest the learn book shows, so the next build avoids the last one's pitfalls
	 * (a self-improving loop: webinars keep getting better). Only fires when interactive gating is on.
	 */
	$lessons = '';
	if ( $interactive && function_exists( 'wp_remote_get' ) && function_exists( 'wi_node_realtime_json_headers' ) && function_exists( 'wi_node_get_base_url' ) ) {
		$base  = wi_node_get_base_url();
		$cached = get_transient( 'wi_launch_kit_lessons' );
		if ( false === $cached && '' !== $base ) {
			$resp = wp_remote_get( rtrim( $base, '/' ) . '/v1/agent-learn/digest', array( 'timeout' => 8, 'headers' => wi_node_realtime_json_headers() ) );
			if ( ! is_wp_error( $resp ) && 200 === wp_remote_retrieve_response_code( $resp ) ) {
				$body = json_decode( wp_remote_retrieve_body( $resp ), true );
				if ( is_array( $body ) ) {
					$cached = array();
					foreach ( (array) ( $body['lessons'] ?? array() ) as $l ) {
						if ( isset( $l['kind'], $l['what_to_improve'] ) && is_array( $l['what_to_improve'] ) ) {
							$cached[] = $l;
						}
					}
				}
			}
			set_transient( 'wi_launch_kit_lessons', $cached ? $cached : array(), 6 * HOUR_IN_SECONDS );
		}
		if ( is_array( $cached ) && $cached ) {
			$lines = array();
			foreach ( $cached as $l ) {
				$lines[] = sprintf( '%s (avg %s/10, %d ratings): %s', $l['kind'], (string) $l['avg'], $l['count'], implode( '; ', array_slice( $l['what_to_improve'], 0, 3 ) ) );
			}
			if ( $lines ) {
				$lessons = "\n\nLESSONS FROM PAST WEBINARS (the host rated these outputs low — avoid repeating them):\n- " . implode( "\n- ", $lines );
			}
		}
	}

	// TEILUNG (2026-08-28): statt einem Aufruf fuer beides jetzt einer pro Teil. Gemessen auf
	// Staging: 9 von 22 Laeufen (41 %) schlugen fehl, weil vier Einladungen UND das
	// Teleprompter-Skript zusammen in max_tokens 4000 nicht passen (webinar_content: Median
	// 3.505 Ausgabe-Token, max 13.206). Die Antwort wurde abgeschnitten, kein JSON, nichts
	// gespeichert. Der Gastgeber verlor bei jedem Fehlschlag beides. Ab jetzt scheitert ein
	// Teil nicht mehr den anderen.
	// WISSEN ZUM RELAY (Tobias 2026-09-12): Die System-Prompts der Launch-Materialien kommen
	// vom Relay (Feld 'launch_kit', Section 'part-<teil>'); Kanal-Spezialtexte als
	// 'channel-<kanal>', der interaktive Marker-Block als 'part-teleprompter-interactive'.
	// Reist der Relay nicht, greift eine schlanke Offline-Fassung.
	$system = function_exists( 'wi_agent_chat_prompt_section' ) ? wi_agent_chat_prompt_section( 'launch_kit', 'part-' . $part ) : '';
	// Die Sprache steckt im Relay-Text als Platzhalter; hier mit der echten Sprache fuellen.
	$system = str_replace( '{{LANG}}', $lang, $system );
	if ( '' === $system ) {
		$system = wi_launch_kit_fallback_prompt( $part, $lang );
	}
	if ( 'teleprompter' === $part && $interactive ) {
		$interactive_block = function_exists( 'wi_agent_chat_prompt_section' ) ? wi_agent_chat_prompt_section( 'launch_kit', 'part-teleprompter-interactive' ) : '';
		if ( '' === $interactive_block ) {
			$interactive_block = wi_launch_kit_fallback_interactive();
		}
		$system .= "\n\n" . $interactive_block;
	}
	if ( 'invitations' === $part ) {
		$channel_spec = wi_launch_kit_channel_spec( isset( $brief['channel'] ) ? (string) $brief['channel'] : 'list' );
		if ( '' !== $channel_spec ) {
			$system .= "\n\n" . $channel_spec;
		}
		// ABGESEGNET IST ABGESEGNET (Befunde B5/B6, 2026-12-02): was der Host schon freigegeben
		// hat, wird nicht neu geschrieben. Der Auftrag sagt das ausdruecklich, weil ein Modell
		// sonst aus Gewohnheit vier frische Texte liefert und die abgesegneten verdraengt.
		$wi_lk_approved = wi_launch_kit_approved_channel_texts( $brief );
		if ( ! empty( $wi_lk_approved['kinds'] ) ) {
			$kinds_labels = wi_launch_kit_invitation_kinds();
			$missing_lbl  = array();
			foreach ( $wi_lk_approved['missing'] as $wi_lk_kind ) {
				$missing_lbl[] = isset( $kinds_labels[ $wi_lk_kind ] ) ? $kinds_labels[ $wi_lk_kind ] : $wi_lk_kind;
			}
			$system .= "\n\nALREADY APPROVED BY THE HOST — DO NOT REWRITE.\n"
				. "The host has already approved the texts listed below for this channel. They are final.\n"
				. ( ! empty( $missing_lbl )
					? 'Write ONLY these kinds: ' . implode( ', ', $missing_lbl ) . '. Return no other kind.'
					: 'Nothing is missing. Return the approved texts unchanged.' );
		}
	}
	if ( '' !== $lessons ) {
		// Self-improvement feed: past low ratings guide THIS build. Empty when no lessons yet.
		$system .= $lessons;
	}

	$lines = array();
	foreach ( array(
		'title'            => 'Webinar title',
		'topic'            => 'Topic',
		'audience'         => 'Audience',
		'goal'             => 'Goal of the host',
		'participant_goal' => 'What the participants themselves want',
		'testimonial_line' => 'The one result a participant tells a friend about',
		'opening_hook'     => 'The opening sentence (use it verbatim)',
		'usp'              => 'What this host has that the other webinars do not',
		'host_info'        => 'About the host',
		'host_photo'       => 'HOST PHOTO URL',
		'when'             => 'Date and time',
		'duration'         => 'Length in minutes',
		'register_url'     => 'Registration URL (write it out in full)',
	) as $key => $label ) {
		if ( ! empty( $brief[ $key ] ) ) {
			$lines[] = $label . ': ' . $brief[ $key ];
		}
	}
	if ( ! empty( $brief['intent'] ) ) {
		$lines[] = "\nWhat the host asked for, in their own words:\n" . $brief['intent'];
	}

	// DIE ABGESEGNETEN TEXTE ALS DATEN (Befunde B5/B6): das Modell bekommt sie wortwoertlich,
	// damit es sie unveraendert zurueckgeben kann statt eine neue Fassung zu erfinden. Nur fuer
	// den Teil, der sie braucht — das Skript sieht sie nicht.
	if ( 'invitations' === $part && ! empty( $brief['approved_invites'] ) ) {
		$wi_lk_known = wi_launch_kit_approved_channel_texts( $brief );
		if ( ! empty( $wi_lk_known['kinds'] ) ) {
			$kinds_labels = wi_launch_kit_invitation_kinds();
			$block        = array( "\nALREADY APPROVED FOR THIS CHANNEL (use word for word, do not rewrite):" );
			foreach ( $wi_lk_known['kinds'] as $wi_lk_kind => $wi_lk_text ) {
				$block[] = '- ' . ( isset( $kinds_labels[ $wi_lk_kind ] ) ? $kinds_labels[ $wi_lk_kind ] : $wi_lk_kind )
					. "\n  Subject: " . $wi_lk_text['subject']
					. "\n  Body: " . $wi_lk_text['body'];
			}
			$lines[] = implode( "\n", $block );
		}
	}

	// P6b: der Folien-Nachzuegler braucht genau eines — die Namen aus dem fertigen Skript.
	// Ohne sie gibt es nichts zu zeichnen, deshalb setzt der Aufrufer sie in den Auftrag.
	if ( 'slides' === $part && ! empty( $brief['slide_names'] ) && is_array( $brief['slide_names'] ) ) {
		$lines[] = "\nSLIDE NAMES to draw (one entry each, keys must match exactly):\n- " . implode( "\n- ", $brief['slide_names'] );
	}

	return array(
		array(
			'role'    => 'system',
			'content' => $system,
		),
		array(
			'role'    => 'user',
			'content' => implode( "\n", $lines ),
		),
	);
}

/**
 * Die Antwort des Modells auf das reduzieren, was angezeigt wird.
 *
 * Ein Modell, das statt JSON einen Satz schickt, darf hier nichts hinterlassen: lieber kein Kit
 * als ein halbes, das im Konsolen-Fenster wie ein Defekt aussieht.
 *
 * Seit der Teilung (2026-08-28) parst ein Aufruf nur die Teile, die er auch angefragt hat —
 * eine Einladungs-Antwort traegt kein Teleprompter-Feld und umgekehrt. Die Teilergebnisse
 * fuegt wi_launch_kit_build_from_brief() zu einem Kit zusammen.
 *
 * @param string            $raw   Rohantwort.
 * @param array<int,string> $parts Welche Teile zu lesen sind ('invitations'|'teleprompter').
 * @return array|null
 */
/**
 * Die Folien-Namen aus dem fertigen Skript herausziehen (P6b).
 *
 * Sie stehen als Markierung `[TRIGGER:SLIDE "Name"]` mitten im gesprochenen Text.
 * Ohne Markierung gibt es nichts zu zeichnen — dann läuft der Folien-Aufruf gar
 * nicht erst los und kostet nichts.
 *
 * @param array $kit Das Kit mit fertigem `teleprompter`.
 * @return array<int,string> Namen, ohne Dopplungen, höchstens zehn.
 */
function wi_launch_kit_slide_names( $kit ) {
	if ( empty( $kit['teleprompter']['sections'] ) || ! is_array( $kit['teleprompter']['sections'] ) ) {
		return array();
	}

	$text = '';
	foreach ( $kit['teleprompter']['sections'] as $section ) {
		if ( ! empty( $section['script'] ) ) {
			$text .= "\n" . (string) $section['script'];
		}
	}

	if ( ! preg_match_all( '/\[TRIGGER:SLIDE\s+"([^"]{1,120})"\]/i', $text, $m ) ) {
		return array();
	}

	$names = array();
	foreach ( $m[1] as $raw ) {
		$name = sanitize_text_field( trim( $raw ) );
		if ( '' !== $name && ! in_array( $name, $names, true ) ) {
			$names[] = $name;
		}
	}

	// Zehn deckt ein Skript mit vielen Beats ab (Tobias 13.09.: jeder SLIDE-Marker soll eine
	// Folie bekommen, z. B. 99017 hatte 9 Marker / 5 Folien). Die Grenze bleibt die Notbremse
	// gegen ein Modell, das sich verzaehlt — nicht mehr bei fuenf abschneiden.
	return array_slice( $names, 0, 10 );
}

/**
 * Eine Folie sicher machen, ohne sie kaputt zu machen (P6b).
 *
 * Folien sind SVG/HTML mit Bewegung — sanitize_textarea_field() würde sie in
 * Text verwandeln, wp_kses_post() wirft das halbe SVG weg. Deshalb eine enge,
 * eigene Liste: genau das, was eine Folie braucht, und nichts, womit man etwas
 * anstellen könnte. Kein `<script>`, keine `on*`-Attribute, keine fremden
 * Adressen ausser der Host-Photo-URL, die der Bau selbst mitgegeben hat.
 *
 * @param string $html Rohes HTML aus der Antwort des Modells.
 * @return string Bereinigtes HTML oder '' wenn nichts Brauchbares übrig blieb.
 */
function wi_launch_kit_sanitize_slide_html( $html ) {
	$html = (string) $html;

	// Erst die zwei Dinge weg, die in einer Folie nie etwas zu suchen haben.
	$html = preg_replace( '#<script\b[^>]*>.*?</script>#is', '', $html );
	$html = preg_replace( '#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html );

	$common = array(
		'class' => true,
		'id'    => true,
		'style' => true,
		'fill'  => true,
		'stroke' => true,
		'stroke-width' => true,
		'stroke-linecap' => true,
		'stroke-dasharray' => true,
		'opacity' => true,
		'transform' => true,
		'x' => true,
		'y' => true,
		'width' => true,
		'height' => true,
	);

	$allowed = array(
		'svg'            => array_merge( $common, array( 'viewbox' => true, 'xmlns' => true, 'preserveaspectratio' => true, 'role' => true, 'aria-label' => true ) ),
		'g'              => $common,
		'defs'           => $common,
		'lineargradient' => array_merge( $common, array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'gradientunits' => true ) ),
		'radialgradient' => array_merge( $common, array( 'cx' => true, 'cy' => true, 'r' => true, 'fx' => true, 'fy' => true, 'gradientunits' => true ) ),
		'stop'           => array_merge( $common, array( 'offset' => true, 'stop-color' => true, 'stop-opacity' => true ) ),
		'rect'           => array_merge( $common, array( 'rx' => true, 'ry' => true ) ),
		'circle'         => array_merge( $common, array( 'cx' => true, 'cy' => true, 'r' => true ) ),
		'ellipse'        => array_merge( $common, array( 'cx' => true, 'cy' => true, 'rx' => true, 'ry' => true ) ),
		'line'           => array_merge( $common, array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ) ),
		'polyline'       => array_merge( $common, array( 'points' => true ) ),
		'polygon'        => array_merge( $common, array( 'points' => true ) ),
		'path'           => array_merge( $common, array( 'd' => true, 'fill-rule' => true, 'clip-rule' => true ) ),
		'text'           => array_merge( $common, array( 'font-size' => true, 'font-family' => true, 'font-weight' => true, 'text-anchor' => true, 'dy' => true, 'dx' => true, 'letter-spacing' => true ) ),
		'tspan'          => array_merge( $common, array( 'dy' => true, 'dx' => true, 'font-size' => true, 'font-weight' => true ) ),
		'clippath'       => $common,
		'mask'           => $common,
		'use'            => array_merge( $common, array( 'href' => true, 'xlink:href' => true ) ),
		'animate'        => array_merge( $common, array( 'attributename' => true, 'values' => true, 'dur' => true, 'repeatcount' => true, 'begin' => true, 'from' => true, 'to' => true, 'keytimes' => true, 'calcmode' => true ) ),
		'animatetransform' => array_merge( $common, array( 'attributename' => true, 'type' => true, 'values' => true, 'dur' => true, 'repeatcount' => true, 'begin' => true, 'from' => true, 'to' => true ) ),
		'style'          => array(),
		'div'            => array( 'class' => true, 'id' => true, 'style' => true ),
		'span'           => array( 'class' => true, 'id' => true, 'style' => true ),
		'p'              => array( 'class' => true, 'style' => true ),
		'strong'         => array(),
		'em'             => array(),
		'br'             => array(),
		'ul'             => array( 'class' => true, 'style' => true ),
		'ol'             => array( 'class' => true, 'style' => true ),
		'li'             => array( 'class' => true, 'style' => true ),
		'img'            => array( 'src' => true, 'alt' => true, 'class' => true, 'style' => true, 'width' => true, 'height' => true ),
	);

	$clean = wp_kses( $html, $allowed );

	return trim( $clean );
}

function wi_launch_kit_parse( $raw, $parts = array( 'invitations', 'teleprompter' ) ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return null;
	}
	// Ein Zaun aus ``` kommt trotz Ansage gelegentlich vor.
	$raw = preg_replace( '/^```(?:json)?\s*|\s*```$/m', '', $raw );
	$start = strpos( $raw, '{' );
	$end   = strrpos( $raw, '}' );
	if ( false === $start || false === $end || $end <= $start ) {
		return null;
	}
	$decoded = json_decode( substr( $raw, $start, $end - $start + 1 ), true );
	if ( ! is_array( $decoded ) ) {
		return null;
	}

	$kit = array();

	if ( in_array( 'invitations', $parts, true ) ) {
		$kinds = wi_launch_kit_invitation_kinds();
		$mails = array();
		$in    = isset( $decoded['invitations'] ) && is_array( $decoded['invitations'] ) ? $decoded['invitations'] : array();
		foreach ( $in as $mail ) {
			if ( ! is_array( $mail ) ) {
				continue;
			}
			$kind = isset( $mail['kind'] ) ? sanitize_key( (string) $mail['kind'] ) : '';
			if ( ! isset( $kinds[ $kind ] ) ) {
				continue;
			}
			$subject = isset( $mail['subject'] ) ? sanitize_text_field( (string) $mail['subject'] ) : '';
			$body    = isset( $mail['body'] ) ? sanitize_textarea_field( (string) $mail['body'] ) : '';
			if ( '' === $subject || '' === $body ) {
				continue;
			}
			$mails[ $kind ] = array(
				'subject' => $subject,
				'body'    => $body,
			);
		}
		if ( ! empty( $mails ) ) {
			$kit['invitations'] = $mails;
		}
	}

	if ( in_array( 'teleprompter', $parts, true ) ) {
		$sections = array();
		$tp       = isset( $decoded['teleprompter'] ) && is_array( $decoded['teleprompter'] ) ? $decoded['teleprompter'] : array();
		$in_secs  = isset( $tp['sections'] ) && is_array( $tp['sections'] ) ? $tp['sections'] : array();
		foreach ( $in_secs as $section ) {
			if ( ! is_array( $section ) ) {
				continue;
			}
			$script = isset( $section['script'] ) ? sanitize_textarea_field( (string) $section['script'] ) : '';
			if ( '' === $script ) {
				continue;
			}
			$sections[] = array(
				'minute'  => isset( $section['minute'] ) ? sanitize_text_field( (string) $section['minute'] ) : '',
				'heading' => isset( $section['heading'] ) ? sanitize_text_field( (string) $section['heading'] ) : '',
				'script'  => $script,
			);
		}
		if ( ! empty( $sections ) ) {
			$kit['teleprompter'] = array(
				'opening'  => isset( $tp['opening'] ) ? sanitize_textarea_field( (string) $tp['opening'] ) : '',
				'sections' => $sections,
			);
		}
	}

	// P6b: die Folien kommen aus ihrem eigenen, kleinen Aufruf. Sie sind HTML/SVG und
	// duerfen deshalb NICHT durch die Textbereinigung — wp_kses mit einer engen Liste
	// haelt genau das durch, was eine Folie braucht, und nichts sonst. Kein <script>.
	if ( in_array( 'slides', $parts, true ) ) {
		$in_slides = isset( $decoded['slides'] ) && is_array( $decoded['slides'] ) ? $decoded['slides'] : array();
		$slides    = array();
		foreach ( $in_slides as $name => $html ) {
			$name = sanitize_text_field( (string) $name );
			if ( '' === $name || ! is_string( $html ) || '' === trim( $html ) ) {
				continue;
			}
			$clean = wi_launch_kit_sanitize_slide_html( $html );
			if ( '' !== $clean ) {
				$slides[ $name ] = $clean;
			}
		}
		if ( ! empty( $slides ) ) {
			$kit['slides'] = $slides;
		}
	}

	if ( empty( $kit ) ) {
		return null;
	}

	$kit['v']          = 1;
	$kit['built_at']   = time();
	$kit['plugin_ver'] = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '';
	return $kit;
}

/**
 * Der vorbereitete Auftrag, bis der nachgelagerte Lauf ihn abholt.
 *
 * Die Fakten werden im Bau-Request zusammengetragen (das kostet nichts) und hier abgelegt.
 * Der Auftrag selbst wandert in die Warteschlange. Damit steht in der Warteschlange nur eine
 * Zahl statt eines mehrere tausend Zeichen langen Bauauftrags — bei WP-Cron landet der
 * Auftragsinhalt sonst in einer Option, die auf jeder Seite mitgeladen wird.
 *
 * @param int   $campaign_id Kampagne.
 * @param array $brief       Aus wi_launch_kit_brief().
 * @return bool
 */
function wi_launch_kit_store_pending( $campaign_id, $brief ) {
	$data = wi_launch_kit_campaign( $campaign_id );
	if ( ! $data || ! is_array( $brief ) ) {
		return false;
	}
	// #A1468 (Folge A): ein Wartezustand ohne Zeitstempel verfaellt nie. Faellt der Lauf aus
	// irgendeinem Grund weg, wartet der Gastgeber sonst fuer immer auf etwas, das nicht kommt.
	$brief['queued_at'] = time();
	return wi_launch_kit_write_campaign_field( $campaign_id, 'wi_launch_kit_pending_json', wp_json_encode( $brief ) );
}

/**
 * Den vorbereiteten Auftrag lesen und die Ablage raeumen.
 *
 * @param int $campaign_id Kampagne.
 * @return array|null
 */
function wi_launch_kit_take_pending( $campaign_id ) {
	$data = wi_launch_kit_campaign_fresh( $campaign_id );
	if ( ! $data || empty( $data->wi_launch_kit_pending_json ) ) {
		return null;
	}
	$brief = json_decode( (string) $data->wi_launch_kit_pending_json, true );
	wi_launch_kit_write_campaign_field( $campaign_id, 'wi_launch_kit_pending_json', null, true );
	return is_array( $brief ) ? $brief : null;
}

/**
 * Ist fuer diese Kampagne wirklich ein Lauf eingeplant — oder laeuft gerade einer?
 *
 * `as_has_scheduled_action()` zaehlt eingeplant UND laufend (Statusliste in
 * inc/lib/action-scheduler/functions.php:410), deckt also das ganze Fenster ab.
 *
 * @param int $campaign_id Kampagne.
 * @return bool
 */
function wi_launch_kit_has_scheduled_run( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return false;
	}
	$hook = 'wi_launch_kit_build_job';
	// Beide Argumentformen pruefen: der automatische Lauf plant mit 0, der Knopf mit 1.
	foreach ( array( array( $campaign_id, 0 ), array( $campaign_id, 1 ) ) as $args ) {
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, $args, 'webinar-ignition-agent' ) ) {
			return true;
		}
		if ( wp_next_scheduled( $hook, $args ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Wartet diese Kampagne wirklich auf ihre Einladungen?
 *
 * WARUM NICHT NUR DIE ABLAGE (Folge A zu #A1468)
 *
 * Bis 4.17.207 hiess "wartet" nur: `wi_launch_kit_pending_json` ist gesetzt. Die Ablage sagt aber
 * nichts darueber, ob ueberhaupt noch ein Lauf existiert. Jede Ursache, die den Lauf verschwinden
 * laesst — die Regression unten, eine haengende Warteschlange, ein Absturz mitten im Lauf —
 * hinterlaesst eine gesetzte Ablage ohne Lauf. Die Konsole zeigte dann die Warteansage mit NUR
 * einem Reload-Knopf; der Knopf "Write my invitations now" steht darunter und war damit
 * unerreichbar. Der Zustand lief nie ab: eine Sackgasse ohne Weg zurueck.
 *
 * Deshalb zwei zusaetzliche Fragen: laeuft wirklich noch etwas, und ist die Ablage nicht laengst
 * alt? Beides nein -> der Gastgeber sieht den Knopf und kommt mit einem Klick weiter.
 *
 * @param int $campaign_id Kampagne.
 * @return bool
 */
function wi_launch_kit_is_queued( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	$data        = wi_launch_kit_campaign( $campaign_id );
	if ( ! $data || empty( $data->wi_launch_kit_pending_json ) ) {
		return false;
	}
	$pending   = json_decode( (string) $data->wi_launch_kit_pending_json, true );
	$queued_at = ( is_array( $pending ) && ! empty( $pending['queued_at'] ) ) ? (int) $pending['queued_at'] : 0;
	if ( $queued_at > 0 && ( time() - $queued_at ) > 15 * MINUTE_IN_SECONDS ) {
		return false;
	}
	return wi_launch_kit_has_scheduled_run( $campaign_id );
}

/**
 * Den Bau der Einladungen aus dem Request herausnehmen.
 *
 * WARUM UEBERHAUPT
 *
 * Gemessen im Pruefprotokoll: 71 Sekunden bei Kampagne 286, 84 bei 284 — jedes Mal MITTEN im
 * Bau-Request, zwischen Schritt 1 und Schritt 2 des Plans. nginx und PHP-FPM brechen ueblich
 * bei 60 Sekunden ab. Stirbt der Request dort, laeuft Schritt 2 nie (bei 286 war das der
 * Verkaufstext der Anmeldeseite), und die Veroeffentlichung am Ende von apply_plan() auch
 * nicht — die Kampagne bleibt Entwurf. Kampagne 282 steht heute genau so da.
 *
 * Der Bau des Webinars darf nicht daran haengen, dass ein Sprachmodell 80 Sekunden schreibt.
 * WI plant Arbeit ohnehin schon nach: Action Scheduler wenn vorhanden, sonst WP-Cron — genau
 * das Muster aus wi-notif-eg-dispatch.php, hier wiederverwendet statt neu erfunden.
 *
 * @param int   $campaign_id Kampagne.
 * @param array $brief       Aus wi_launch_kit_brief().
 * @param bool  $force       Ein vorhandenes Kit bewusst ersetzen (nur ueber den Knopf).
 * @return bool True wenn ein Lauf eingeplant ist.
 */
function wi_launch_kit_queue( $campaign_id, $brief, $force = false ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 || ! wi_launch_kit_campaign( $campaign_id ) ) {
		return false;
	}
	wi_launch_kit_store_pending( $campaign_id, $brief );

	$hook = 'wi_launch_kit_build_job';
	$args = array( $campaign_id, $force ? 1 : 0 );

	if ( function_exists( 'as_enqueue_async_action' ) ) {
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, $args, 'webinar-ignition-agent' ) ) {
			return true;
		}
		as_enqueue_async_action( $hook, $args, 'webinar-ignition-agent' );
		return true;
	}

	if ( ! wp_next_scheduled( $hook, $args ) ) {
		wp_schedule_single_event( time() + 5, $hook, $args );
	}
	return true;
}

/**
 * Der nachgelagerte Lauf.
 *
 * Ohne `$force` wird ein bereits vorhandenes Kit NICHT angetastet — ein zweiter eingeplanter
 * Lauf darf gute Texte nicht ueberschreiben. Nur der Knopf "Write them again", den der
 * Gastgeber ausdruecklich bestaetigt, setzt `$force`.
 *
 * @param int $campaign_id Kampagne.
 * @param int $force       1 = vorhandenes Kit ersetzen.
 * @return void
 */
function wi_launch_kit_run_job( $campaign_id, $force = 0 ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return;
	}
	if ( empty( $force ) && null !== wi_launch_kit_get( $campaign_id ) ) {
		// #A1468 (Folge B): hier wurde bis 4.17.207 zurueckgekehrt, OHNE die Ablage zu raeumen.
		// Der Auftrag des Gastgebers im Wortlaut blieb damit dauerhaft auf der Kampagne liegen —
		// und die Konsole hielt die Kampagne weiter fuer wartend. Es gibt nichts mehr zu tun:
		// das Kit steht.
		wi_launch_kit_take_pending( $campaign_id );
		return;
	}
	$brief = wi_launch_kit_take_pending( $campaign_id );
	if ( null === $brief ) {
		// Ablage weg (Kampagne inzwischen anders gespeichert): dann eben aus der Kampagne und
		// dem Gespraechsfaden — derselbe Weg, den der Nachhol-Knopf geht.
		$brief = wi_launch_kit_brief( $campaign_id, array() );
	}
	$result = wi_launch_kit_build_from_brief( $campaign_id, $brief );
	if ( is_wp_error( $result ) ) {
		$noted = wi_launch_kit_store_failure( $campaign_id, $result->get_error_message() );
		// Der Action Scheduler fuehrt eine Zeile nur dann als `failed`, wenn der Lauf mit einer
		// Ausnahme endet (ActionScheduler_Abstract_QueueRunner::process_action() faengt sie und
		// protokolliert den Fehlschlag). Ohne sie stand dort `complete` fuer einen Lauf, der
		// nichts geliefert hat. Bei WP-Cron gibt es diesen Weg nicht — dort risse eine Ausnahme
		// den ganzen Durchlauf mit und andere faellige Aufgaben blieben liegen. Deshalb nur,
		// wenn wir wirklich im Action Scheduler stehen.
		if ( did_action( 'action_scheduler_before_execute' ) ) {
			// Liess sich nicht einmal der Satz fuer den Gastgeber ablegen, ist der Schreibweg
			// selbst gestoert. Das gehoert in die Zeile im Aufgaben-Protokoll — sonst sucht der
			// naechste den Fehler beim Sprachmodell statt bei der Datenbank.
			throw new Exception( esc_html( $result->get_error_message() . ( $noted ? '' : ' (the note for the host could not be stored either)' ) ) );
		}
		return;
	}
	// Befund 1+2 (Regel 4): erst wenn BEIDE Teile stehen, ist der Lauf ein voller Erfolg und die
	// Fehlermeldung darf weg. Steht nur einer, bleibt sie stehen — der Gastgeber sieht im
	// Teil-Nachbau der Konsole, was fehlt. Gespeichert wurde trotzdem (Fortschritt geht nicht
	// verloren).
	if ( wi_launch_kit_all_parts_ok( $result ) ) {
		wi_launch_kit_clear_failure( $campaign_id );
	}
}
add_action( 'wi_launch_kit_build_job', 'wi_launch_kit_run_job', 10, 2 );

/**
 * Kit bauen und ablegen.
 *
 * @param int                 $campaign_id Kampagne.
 * @param array<string,mixed> $args        Create-Argumente (tragen den Bauauftrag).
 * @return array|WP_Error
 */
function wi_launch_kit_build( $campaign_id, $args ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 || ! wi_launch_kit_campaign( $campaign_id ) ) {
		return new WP_Error( 'wi_launch_kit_no_campaign', __( 'That webinar does not exist.', 'webinar-ignition' ) );
	}
	return wi_launch_kit_build_from_brief( $campaign_id, wi_launch_kit_brief( $campaign_id, is_array( $args ) ? $args : array() ) );
}

/**
 * EINEN Teil des Kits bauen (Einladungen oder Teleprompter-Skript).
 *
 * Zwei unabhaengige Aufrufe statt einem: siehe wi_launch_kit_build_from_brief. Ein Teil
 * darf den anderen nicht aufhalten.
 *
 * ABSCHNEIDEN ERKENNEN UND EINMAL WIEDERHOLEN (2026-08-28)
 *
 * Seit a664633dd liefert der Relay `finish_reason`: 'stop' (fertig), 'length' (am
 * max_tokens-Deckel abgeschnitten) oder 'other'. 'length' heisst, die Antwort ist unvoll-
 * staendig — genau der Schaden, der gemessen 41 % der Laeufe scheitern liess. Dann einmal
 * mit groesserem Deckel wiederholen; erst wenn auch das nicht reicht, die ehrliche Meldung.
 * Nie stillschweigend nichts speichern.
 *
 * @param array<string,string> $brief Aus wi_launch_kit_brief().
 * @param string               $part  'invitations' | 'teleprompter'.
 * @return array|WP_Error Das geparste Teil-Kit (mit v/built_at/plugin_ver) oder ein Fehler.
 */
/**
 * Der ehrliche Satz zum Teil, der gescheitert ist (2026-08-28).
 *
 * Gemessen auf Staging: der Teleprompter-Teil scheiterte, und der Gastgeber las
 * "Your invitations could not be written" — obwohl seine vier Einladungen fertig
 * vor ihm standen. Ein Satz, der auf den falschen Teil zeigt, ist schlimmer als
 * keiner: er schickt den Gastgeber zum Knopf fuer etwas, das gar nicht fehlt.
 *
 * @param string $part 'invitations' | 'teleprompter'.
 * @param string $kind 'relay' (nicht geschrieben) | 'unreadable' (unlesbar zurueck).
 * @return string Uebersetzter Satz fuer den Gastgeber.
 */
function wi_launch_kit_part_failure_message( $part, $kind = 'relay' ) {
	if ( 'teleprompter' === $part ) {
		return 'unreadable' === $kind
			? __( 'Your script came back in a shape this page could not read. Nothing was saved. Press the button to try once more.', 'webinar-ignition' )
			: __( 'Your script could not be written just now. Your webinar itself is finished and safe — open this page again and press the button to try once more.', 'webinar-ignition' );
	}
	if ( 'slides' === $part ) {
		// P6b: Folien sind Beiwerk. Fehlen sie, zeigt der Prompter seine eigene Karte und der
		// Gastgeber kann sein Webinar trotzdem halten — der Satz sagt genau das, ohne Drama.
		return __( 'The slide visuals could not be drawn just now. Your script is finished and safe — the prompter shows its own card instead, and you can try the visuals again from this page.', 'webinar-ignition' );
	}
	return 'unreadable' === $kind
		? __( 'The invitations came back in a shape this page could not read. Nothing was saved. Press the button to try once more.', 'webinar-ignition' )
		: __( 'Your invitations could not be written just now. Your webinar itself is finished and safe — open this page again and press the button to try once more.', 'webinar-ignition' );
}

function wi_launch_kit_build_part( $brief, $part ) {
	if ( ! function_exists( 'wi_ai_node_chat_request' ) ) {
		return new WP_Error( 'wi_launch_kit_no_relay', __( 'The writing service is not available on this site.', 'webinar-ignition' ) );
	}

	// Deckel als Notbremse, nicht als Groessensteuerung (2026-08-28): blockt nur Ausreisser
	// in Zeit und Kosten. Fuer die Paketgroesse sorgt die Teilung. Gemessener Durchsatz
	// ~105 Token/s, und Deckel + Timeout bewegen sich IMMER zusammen:
	//   Token ÷ 105 = Sekunden, plus Reserve fuer Aufwaermen und Warteschlange.
	//   Erster Versuch:  9.000 Token ÷ 105 ≈  86 s  → Timeout 150 s (64 s Reserve).
	//   Wiederholung:   12.000 Token ÷ 105 ≈ 114 s  → Timeout 240 s (126 s Reserve).
	// Falsch vorher (Befund 3): 18.000 Token bei 120 s Timeout = ~171 s Schreibzeit in einen
	// 120-s-Rahmen — der Retry lief in den Abbruch, bevor er fertig sein konnte.
	$args = array(
		'task'           => 'webinar_content',
		'max_tokens'     => 9000,
		'timeout'        => 150,
		'units_estimate' => 80,
	);

	$res = wi_ai_node_chat_request( wi_launch_kit_messages( $brief, $part ), $args );

	if ( empty( $res['ok'] ) || empty( $res['content'] ) ) {
		// Der technische Wortlaut gehoert ins Fehlerprotokoll, nicht vor den Gastgeber — dieselbe
		// Regel wie in wi-agent-handoff.php (E-042/E-043). Praefix `wi_`, damit der Fehlerbericht
		// ihn mitliest.
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( 'wi_launch_kit_build_part[' . $part . ']: ' . ( isset( $res['error'] ) ? (string) $res['error'] : 'relay_error' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
		return new WP_Error(
			'wi_launch_kit_relay',
			wi_launch_kit_part_failure_message( $part )
		);
	}

	if ( 'length' === ( isset( $res['finish_reason'] ) ? (string) $res['finish_reason'] : '' ) ) {
		// Einmal mit groesserem Deckel wiederholen; Deckel UND Timeout zusammen anheben (oben).
		$args['max_tokens'] = 12000;
		$args['timeout']    = 240;
		$res                = wi_ai_node_chat_request( wi_launch_kit_messages( $brief, $part ), $args );
		if ( empty( $res['ok'] ) || empty( $res['content'] ) ) {
			if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'wi_launch_kit_build_part[' . $part . ']: retry ' . ( isset( $res['error'] ) ? (string) $res['error'] : 'relay_error' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
			return new WP_Error(
				'wi_launch_kit_relay',
				wi_launch_kit_part_failure_message( $part )
			);
		}
		// Befund 4: nicht nach der Wiederholung aufhoeren zu pruefen. Endet auch sie in 'length',
		// ist die Antwort trotz groesserem Deckel abgeschnitten — und der abgeschnittene Text
		// koennte zufaellig als gueltiges JSON parsen (z. B. sauber nach der dritten von vier
		// Mails). Lieber kein Teil als ein stillschweigend halber: dieser Teil gilt als
		// gescheitert, mit dem ehrlichen Hinweis.
		if ( 'length' === ( isset( $res['finish_reason'] ) ? (string) $res['finish_reason'] : '' ) ) {
			if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'wi_launch_kit_build_part[' . $part . ']: retry truncated again' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
			return new WP_Error(
				'wi_launch_kit_truncated',
				wi_launch_kit_part_failure_message( $part )
			);
		}
	}

	$kit_part = wi_launch_kit_parse( (string) $res['content'], array( $part ) );
	if ( null === $kit_part ) {
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( 'wi_launch_kit_build_part[' . $part . ']: unreadable' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
		return new WP_Error(
			'wi_launch_kit_unreadable',
			wi_launch_kit_part_failure_message( $part, 'unreadable' )
		);
	}
	return $kit_part;
}

/**
 * Kit aus fertigen Fakten bauen und ablegen.
 *
 * @param int   $campaign_id Kampagne.
 * @param array $brief       Aus wi_launch_kit_brief().
 * @return array|WP_Error
 */
function wi_launch_kit_build_from_brief( $campaign_id, $brief ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 || ! wi_launch_kit_campaign( $campaign_id ) ) {
		return new WP_Error( 'wi_launch_kit_no_campaign', __( 'That webinar does not exist.', 'webinar-ignition' ) );
	}
	if ( ! function_exists( 'wi_ai_node_chat_request' ) ) {
		return new WP_Error( 'wi_launch_kit_no_relay', __( 'The writing service is not available on this site.', 'webinar-ignition' ) );
	}
	if ( ! is_array( $brief ) ) {
		$brief = wi_launch_kit_brief( $campaign_id, array() );
	}

	// TEILUNG (2026-08-28): zwei unabhaengige Aufrufe statt einem. Gemessen auf Staging:
	// 9 von 22 Laeufen (41 %) schlugen fehl, weil vier Einladungen UND das Skript zusammen
	// einen max_tokens-Deckel von 4000 sprengten (webinar_content: Median 3.505, max 13.206
	// Ausgabe-Token). Die Antwort wurde abgeschnitten, kein gültiges JSON, nichts gespeichert.
	// Jetzt baut jeder Teil fuer sich; scheitert einer, steht der andere trotzdem.
	// ZUSAMMENFUEHREN STATT ERSETZEN (2026-08-28, Befund 1+2): `wi_launch_kit_store()` schreibt
	// das GANZE Feld `wi_launch_kit_json`. Wer dann nur einen Teil neu baut, wuerde den guten
	// alten Teil des anderen wegwerfen. Deshalb wird zuerst das bestehende Kit geladen und die
	// neu gebauten Teile hineingemergt — ein gescheiterter Teil laesst den alten stehen. Nie ein
	// Feld mit "nichts" ueberschreiben.
	$kit = wi_launch_kit_get( $campaign_id );
	if ( ! is_array( $kit ) ) {
		$kit = array();
	}
	if ( empty( $kit['parts'] ) || ! is_array( $kit['parts'] ) ) {
		$kit['parts'] = array();
	}

	// Teil-Nachbau: nur dieser eine Teil, wenn der Gastgeber den Teil-Nachbau-Knopf der Konsole
	// gedrueckt hat. Sonst (automatischer Bau, Voll-Knopf) werden beide Teile neu gebaut.
	$want = isset( $brief['build_part'] ) ? (string) $brief['build_part'] : 'all';
	if ( ! in_array( $want, array( 'invitations', 'teleprompter', 'slides', 'all' ), true ) ) {
		$want = 'all';
	}
	$build_parts = ( 'all' === $want ) ? array( 'invitations', 'teleprompter' ) : array( $want );

	foreach ( $build_parts as $part ) {
		// ABGESEGNETE EINLADUNGEN WERDEN NICHT NEU GESCHRIEBEN (Befunde B5/B6, 2026-12-02).
		// Sind alle vier Sorten des Kanals schon da, faellt der Modell-Aufruf ganz weg: das Kit
		// uebernimmt die abgesegneten Texte wortwoertlich. Fehlt nur ein Teil, schreibt das
		// Modell genau diesen Teil, und die abgesegneten Sorten gewinnen beim Zusammenfuehren.
		$wi_lk_known = array();
		if ( 'invitations' === $part ) {
			$wi_lk_known = wi_launch_kit_approved_channel_texts( $brief );
			if ( ! empty( $wi_lk_known['kinds'] ) && empty( $wi_lk_known['missing'] ) ) {
				$kit['invitations']            = $wi_lk_known['kinds'];
				$kit['parts']['invitations']   = array(
					'built_at' => time(),
					'ok'       => true,
					// Woher die Texte kommen, steht im Kit — nicht als Raetsel im Protokoll.
					'source'   => 'approved',
				);
				if ( function_exists( 'wi_invite_texts_upsert_channel' ) ) {
					wi_invite_texts_upsert_channel( $campaign_id, $wi_lk_known['channel'], $kit['invitations'], $wi_lk_known['channel'] );
				}
				continue;
			}
		}

		$built = wi_launch_kit_build_part( $brief, $part );
		if ( is_wp_error( $built ) ) {
			// Bau-Quittung (Befund 1+2): der letzte Versuch fuer diesen Teil ist gescheitert,
			// mit dem Grund. Kein stiller Rueckfall — das Kit traegt den Zustand selbst.
			$kit['parts'][ $part ] = array(
				'built_at' => time(),
				'ok'       => false,
				'error'    => $built->get_error_message(),
			);
			if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'wi_launch_kit_build_from_brief[' . $part . ']: ' . $built->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
			continue;
		}
		// Den neu gebauten Teil ins Kit legen — der andere (falls vorhanden) bleibt stehen.
		if ( isset( $built[ $part ] ) ) {
			$kit[ $part ] = $built[ $part ];
		}
		// ABGESEGNET GEWINNT (Befunde B5/B6): hat der Host eine Sorte schon freigegeben, bleibt
		// seine Fassung stehen, auch wenn das Modell eine neue geschrieben hat. Danach wandern
		// die fertigen Einladungen in den Kanal-Speicher, damit die naechste Runde sie als
		// abgesegnet vorfindet und der Frontend-Agent dieselben Texte sieht.
		if ( 'invitations' === $part && isset( $kit['invitations'] ) && is_array( $kit['invitations'] ) ) {
			if ( ! empty( $wi_lk_known['kinds'] ) ) {
				foreach ( $wi_lk_known['kinds'] as $wi_lk_kind => $wi_lk_text ) {
					$kit['invitations'][ $wi_lk_kind ] = $wi_lk_text;
				}
			}
			if ( ! empty( $kit['invitations'] ) && function_exists( 'wi_invite_texts_upsert_channel' ) ) {
				wi_invite_texts_upsert_channel(
					$campaign_id,
					isset( $wi_lk_known['channel'] ) ? $wi_lk_known['channel'] : 'list',
					$kit['invitations'],
					isset( $wi_lk_known['channel'] ) ? $wi_lk_known['channel'] : 'list'
				);
			}
		}
		$kit['parts'][ $part ] = array(
			'built_at' => time(),
			'ok'       => true,
		);
	}

	// Doppelten Anfang entfernen (Tobias 2026-10-06): das Modell wiederholt den opening-Satz gern
	// als ersten Satz von Abschnitt 1 — der Gastgeber läse den Einstieg zweimal. Reine Textpflege
	// auf dem fertigen Kit, nur Abschnitt 1; kein Inhalt außer der Wiederholung geht verloren.
	$kit = wi_launch_kit_dedupe_opening( $kit );

	// P6b — FOLIEN ALS NACHZUEGLER, und nur wenn das fertige Skript wirklich welche verlangt.
	//
	// Bis 4.18.158 stand im Teleprompter-Auftrag, zu jedem [TRIGGER:SLIDE] zusaetzlich
	// selbsttragendes animiertes SVG zu liefern — und NIEMAND hat es je eingelesen. Die
	// teuerste Zutat des ganzen Pakets wurde erzeugt und weggeworfen, und sie war es, die
	// den Deckel riss: im echten Bau vom 28.08. kamen die vier Einladungen an, der
	// Teleprompter fehlte. Jetzt ist das Skript klein und schnell, und die Bilder holt ein
	// eigener, kleiner Aufruf — der scheitern darf, ohne das Skript mitzureissen.
	//
	// Kein eigener Hintergrund-Job: der Nachzuegler laeuft im selben Lauf direkt hinterher,
	// damit der Gastgeber nicht auf eine zweite Warteschlange wartet.
	if ( 'all' === $want || 'teleprompter' === $want ) {
		$slide_names = wi_launch_kit_slide_names( $kit );
		if ( ! empty( $slide_names ) ) {
			$slide_brief                = $brief;
			$slide_brief['slide_names'] = $slide_names;
			$slides_built               = wi_launch_kit_build_part( $slide_brief, 'slides' );
			if ( is_wp_error( $slides_built ) ) {
				// Kein stiller Rueckfall: ohne Folien greift der Prompter auf seine eigene
				// Karte zurueck — das ist in Ordnung, aber es wird festgehalten.
				if ( function_exists( 'wi_degrade' ) ) {
					wi_degrade( 'launch_kit_slides', 'build_failed', array( 'names' => count( $slide_names ) ) );
				}
				$kit['parts']['slides'] = array(
					'built_at' => time(),
					'ok'       => false,
					'error'    => $slides_built->get_error_message(),
				);
			} elseif ( ! empty( $slides_built['slides'] ) ) {
				$kit['slides']          = $slides_built['slides'];
				$kit['parts']['slides'] = array(
					'built_at' => time(),
					'ok'       => true,
				);
			}
		}
	}

	// Steht kein einziger Teil, ist nichts gespeichert — der Gastgeber sieht die Meldung und
	// den Knopf. Derselbe Satz wie bisher: aus seiner Sicht ist es dieselbe Lage, die Texte
	// sind nicht da. Die Folien zaehlen hier bewusst NICHT mit: sie sind Beiwerk, ihr Fehlen
	// ist kein Grund, ein fertiges Skript als Fehlschlag zu melden.
	if ( ! wi_launch_kit_part_stands( $kit, 'invitations' ) && ! wi_launch_kit_part_stands( $kit, 'teleprompter' ) ) {
		return new WP_Error(
			'wi_launch_kit_relay',
			__( 'Your invitations could not be written just now. Your webinar itself is finished and safe — open this page again and press the button to try once more.', 'webinar-ignition' )
		);
	}

	// KANAL-ACHSE (2026-08-25): den Kanal, für den die vier Zeitpunkte geschrieben wurden, im Kit
	// festhalten, damit die Konsole dem Gastgeber sagen kann, wofür die Texte sind. Reiner
	// Zusatz — aeltere Kits ohne 'channel' lesen weiterhin einwandfrei (leer = E-Mail-Standard).
	// Beim Teil-Nachbau bleibt der Kanal des vorhandenen Kits stehen — der Teil gehoert zu
	// demselben Kanal, ein frisches Setzen waere ein Rueckschritt.
	if ( 'all' === $want ) {
		$kit['channel'] = wi_launch_kit_normalize_channel( isset( $brief['channel'] ) ? $brief['channel'] : '' );
		if ( '' === $kit['channel'] ) {
			$kit['channel'] = 'list';
		}
	}

	// Meta-Felder des Kits frisch — der Bau-Quittungs-Zustand in `parts` bleibt unberuehrt.
	$kit['v']          = 1;
	$kit['built_at']   = time();
	$kit['plugin_ver'] = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '';

	if ( ! wi_launch_kit_store( $campaign_id, $kit ) ) {
		// Bis 4.17.209 wurde die Rueckgabe hier weggeworfen: drei verlorene Schreibversuche, und
		// der Aufrufer bekam trotzdem das Kit zurueck, als waere alles gut. Der Lauf galt als
		// `complete`, der Gastgeber las nach drei Minuten wieder "not written yet" — ohne Hinweis,
		// ohne Spur. Genau der stille Fehlschlag, den #A1469 nebenan abgeschafft hat.
		// Derselbe Satz wie beim Relay-Fehler: aus Sicht des Gastgebers ist es dieselbe Lage —
		// die Einladungen sind nicht da, sein Webinar steht, der Knopf hilft. Kein neuer Text,
		// der 26 Katalogen fehlt.
		return new WP_Error(
			'wi_launch_kit_not_saved',
			__( 'Your invitations could not be written just now. Your webinar itself is finished and safe — open this page again and press the button to try once more.', 'webinar-ignition' )
		);
	}
	return $kit;
}

/**
 * Die Merkliste der Kampagnen, deren Lauf am Ende des Requests eingeplant wird.
 *
 * @param int   $campaign_id Kampagne (0 = nur lesen).
 * @param array $args        Create-Argumente.
 * @return array<int,array<string,mixed>>
 */
function wi_launch_kit_deferred_queue( $campaign_id = 0, $args = array() ) {
	static $queue = array();
	$campaign_id  = absint( $campaign_id );
	if ( $campaign_id > 0 ) {
		$queue[ $campaign_id ] = is_array( $args ) ? $args : array();
	}
	return $queue;
}

/**
 * Den Lauf erst einplanen, wenn der ganze Request durch ist.
 *
 * DIE REGRESSION AUS 4.17.207, ZEILENGENAU
 *
 * `wi_capability_invoked` feuert MITTEN im Plan: direkt nach Schritt 1 (Create), waehrend
 * apply_plan() Schritt 2 noch vor sich hat. Schritt 2 (tool_improve_webinar) laedt das
 * Kampagnen-Objekt eine Sekunde spaeter (wi-capability-kernel.php:2059) und schreibt es ein bis
 * zwei Minuten danach KOMPLETT zurueck (:2372) — dazwischen wird nicht neu gelesen. Der
 * nachgelagerte Lauf legte das fertige Kit genau in dieses Fenster (gemessen auf Staging: 56, 59,
 * 62 Sekunden), und der Rueckschreiber trug den alten Stand darueber. Uebrig blieb: kein Kit,
 * Ablage gesetzt, kein Lauf mehr eingeplant — und fuer den Gastgeber eine Warteansage auf etwas,
 * das nie kommt.
 *
 * Bis 4.17.206 fiel das nicht auf, weil das Kit synchron im Create-Schritt entstand und damit
 * schon in dem Objekt stand, das Schritt 2 einlas.
 *
 * WARUM `shutdown` UND NICHT EIN NEUER HAKEN IM KERN
 *
 * apply_plan() hat kein eigenes Abschluss-Signal — es gibt dort nur `wi_capability_invoked` pro
 * Schritt. Einen neuen Haken einzubauen hiesse, die Schreibstrecke des Kerns anzufassen; genau an
 * diesem Pfad hingen am 03.08. zwei Sicherheitsluecken. WordPress hat den Abschluss-Punkt aber
 * schon: `shutdown` laeuft, wenn der Request fertig ist — also nachdem apply_plan() JEDEN Schritt
 * geschrieben hat, ohne dass hier eine Dauer geraten werden muss. Eine feste Wartezeit waere
 * geraten: Schritt 2 ist im Kern selbst als "slow (1-2 min)" beschrieben, nicht als feste Zahl.
 *
 * Nebenwirkung, die uns entgegenkommt: der Bauauftrag wird jetzt ebenfalls erst am Ende
 * zusammengetragen. Die Einladungen kennen damit die Texte, die Schritt 2 gerade geschrieben hat,
 * statt der Rohfassung aus Schritt 1.
 *
 * @param int   $campaign_id Kampagne.
 * @param array $args        Create-Argumente (tragen den Bauauftrag).
 * @return void
 */
function wi_launch_kit_queue_after_request( $campaign_id, $args ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return;
	}
	wi_launch_kit_deferred_queue( $campaign_id, is_array( $args ) ? $args : array() );
	if ( ! has_action( 'shutdown', 'wi_launch_kit_flush_deferred_queue' ) ) {
		add_action( 'shutdown', 'wi_launch_kit_flush_deferred_queue', 20 );
	}
}

/**
 * Am Ende des Requests: Fakten zusammentragen und den Lauf einplanen.
 *
 * @return void
 */
function wi_launch_kit_flush_deferred_queue() {
	foreach ( wi_launch_kit_deferred_queue() as $campaign_id => $args ) {
		if ( null !== wi_launch_kit_get( $campaign_id ) ) {
			continue;
		}
		wi_launch_kit_queue( $campaign_id, wi_launch_kit_brief( $campaign_id, $args ) );
	}
}

/**
 * Der eine Klick: nach einem erfolgreichen Create wird das Kit EINGEPLANT.
 *
 * Bis 4.17.206 wurde es hier gebaut — im selben Aufruf, mitten im Plan. Was danach kam
 * (Verkaufstext der Anmeldeseite, Veroeffentlichung) fiel aus, sobald der Request in die
 * 60-Sekunden-Schranke lief. Seit 4.17.207 wird nur noch eingeplant; der Bau des Webinars ist
 * Sekundenbruchteile spaeter fertig.
 *
 * Seit 4.17.208 wird die Kampagne hier nur noch VORGEMERKT. Eingeplant wird am Ende des
 * Requests, wenn der Plan durch ist — Begruendung in wi_launch_kit_queue_after_request().
 *
 * @param string              $name   Werkzeugname.
 * @param array<string,mixed> $args   Argumente.
 * @param mixed               $result Ergebnis-Umschlag.
 * @return void
 */
function wi_launch_kit_after_create( $name, $args, $result ) {
	if ( 'wi_create_webinar' !== $name ) {
		return;
	}
	if ( ! is_array( $result ) || empty( $result['ok'] ) || empty( $result['data']['id'] ) ) {
		return;
	}
	$campaign_id = absint( $result['data']['id'] );
	if ( $campaign_id < 1 || null !== wi_launch_kit_get( $campaign_id ) ) {
		return;
	}
	/**
	 * Das Launch-Kit beim Bauen mit erzeugen.
	 *
	 * @param bool  $enabled     Standard true.
	 * @param int   $campaign_id Kampagne.
	 * @param array $args        Create-Argumente.
	 */
	if ( ! apply_filters( 'wi_launch_kit_build_on_create', true, $campaign_id, is_array( $args ) ? $args : array() ) ) {
		return;
	}
	// #A1468: NICHT hier einplanen — der Plan laeuft noch. Siehe wi_launch_kit_queue_after_request().
	wi_launch_kit_queue_after_request( $campaign_id, is_array( $args ) ? $args : array() );
}
add_action( 'wi_capability_invoked', 'wi_launch_kit_after_create', 10, 3 );

/**
 * Adresse der Konsole fuer eine Kampagne.
 *
 * @param int $campaign_id Kampagne.
 * @return string
 */
function wi_launch_kit_admin_url( $campaign_id ) {
	return add_query_arg(
		array(
			'page' => 'webinarignition_launch_kit',
			'id'   => absint( $campaign_id ),
		),
		admin_url( 'admin.php' )
	);
}

/**
 * Die Konsole als eigene Seite unter WebinarIgnition.
 *
 * @return void
 */
function wi_launch_kit_admin_menu() {
	add_submenu_page(
		'webinarignition-dashboard',
		__( 'Invitation console', 'webinar-ignition' ),
		__( 'Invitation console', 'webinar-ignition' ),
		'manage_options',
		'webinarignition_launch_kit',
		'wi_launch_kit_admin_page'
	);
}
add_action( 'admin_menu', 'wi_launch_kit_admin_menu', 21 );

/**
 * Kampagnen, die schon ein Kit haben — fuer die Seite ohne `id`.
 *
 * @return array<int,array{id:int,title:string}>
 */
function wi_launch_kit_campaigns_with_kit() {
	global $wpdb;
	$out  = array();
	$rows = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition\\_campaign\\_%' ORDER BY option_id DESC LIMIT 400" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $rows as $option_name ) {
		$campaign_id = absint( str_replace( 'webinarignition_campaign_', '', (string) $option_name ) );
		if ( $campaign_id < 1 || null === wi_launch_kit_get( $campaign_id ) ) {
			continue;
		}
		$data    = wi_launch_kit_campaign( $campaign_id );
		$title   = ( $data && ! empty( $data->webinarURLName2 ) ) ? (string) $data->webinarURLName2 : '';
		$out[]   = array(
			'id'    => $campaign_id,
			'title' => '' !== $title ? $title : sprintf( /* translators: %d: webinar id */ __( 'Webinar %d', 'webinar-ignition' ), $campaign_id ),
		);
		if ( count( $out ) >= 25 ) {
			break;
		}
	}
	return $out;
}

/**
 * Ein Textblock mit Kopier-Knopf.
 *
 * @param string $id    Feld-Id.
 * @param string $label Ueberschrift.
 * @param string $text  Inhalt.
 * @return void
 */
function wi_launch_kit_render_block( $id, $label, $text ) {
	?>
	<div class="wi-lk-block">
		<div class="wi-lk-block__head">
			<strong><?php echo esc_html( $label ); ?></strong>
			<button type="button" class="button wi-lk-copy" data-target="<?php echo esc_attr( $id ); ?>">
				<?php esc_html_e( 'Copy', 'webinar-ignition' ); ?>
			</button>
		</div>
		<textarea id="<?php echo esc_attr( $id ); ?>" class="wi-lk-text" rows="<?php echo (int) max( 3, min( 22, substr_count( $text, "\n" ) + 3 ) ); ?>" readonly><?php echo esc_textarea( $text ); ?></textarea>
	</div>
	<?php
}

/**
 * Die Konsole.
 *
 * @return void
 */
function wi_launch_kit_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to open this page.', 'webinar-ignition' ) );
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading which webinar to show.
	$campaign_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
	$notice      = '';

	if ( $campaign_id > 0 && isset( $_POST['wi_lk_build'] ) ) {
		check_admin_referer( 'wi_lk_build_' . $campaign_id );
		// #A1467 (Befund 5): der Knopf hat frueher hier gewartet, bis das Modell fertig war —
		// gemessen 71 und 84 Sekunden. Ein Admin-Request stirbt genauso bei 60 wie der
		// Bau-Request. Jetzt wird nur eingeplant, und die Seite sagt das auch so.
		$forced = ( null !== wi_launch_kit_get( $campaign_id ) );
		wi_launch_kit_clear_failure( $campaign_id );
		wi_launch_kit_queue( $campaign_id, wi_launch_kit_brief( $campaign_id, array() ), $forced );
		// Gemessen auf Staging: 56 bis 62 Sekunden Wartezeit in der Schlange, dann 64 bis 72
		// Sekunden Schreiben. "About a minute" war die Haelfte der Wahrheit — der Gastgeber
		// laedt dann neu, sieht nichts und haelt es fuer kaputt.
		$notice = __( 'Your invitations are being written now. This page will show them as soon as they are ready — reload it in two to three minutes.', 'webinar-ignition' );
	}

	// Teil-Nachbau (Befund 1+2): nur dieser eine Teil wird neu geschrieben, der andere bleibt
	// stehen. `force` ist noetig — ein Kit existiert hier (der andere Teil steht), und ohne
	// force wuerde wi_launch_kit_run_job den Lauf ueberspringen.
	if ( $campaign_id > 0 && isset( $_POST['wi_lk_build_part'] ) ) {
		check_admin_referer( 'wi_lk_build_' . $campaign_id );
		$part = sanitize_key( wp_unslash( $_POST['wi_lk_build_part'] ) );
		if ( in_array( $part, array( 'invitations', 'teleprompter' ), true ) ) {
			wi_launch_kit_clear_failure( $campaign_id );
			$brief                = wi_launch_kit_brief( $campaign_id, array() );
			$brief['build_part']  = $part;
			wi_launch_kit_queue( $campaign_id, $brief, true );
			$notice = ( 'teleprompter' === $part )
				? __( 'Your script is being written now. This page will show it as soon as it is ready — reload it in two to three minutes.', 'webinar-ignition' )
				: __( 'Your invitations are being written now. This page will show them as soon as they are ready — reload it in two to three minutes.', 'webinar-ignition' );
		}
	}

	echo '<div class="wrap wi-lk-wrap">';
	echo '<h1>' . esc_html__( 'Invitation console', 'webinar-ignition' ) . '</h1>';

	if ( '' !== $notice ) {
		echo '<div class="notice notice-info"><p>' . esc_html( $notice ) . '</p></div>';
	}

	if ( $campaign_id < 1 ) {
		$list = wi_launch_kit_campaigns_with_kit();
		echo '<p>' . esc_html__( 'Everything you need to fill the room: four invitation emails ready to paste into your own email tool, and the script for the ten minutes you speak.', 'webinar-ignition' ) . '</p>';
		if ( empty( $list ) ) {
			echo '<p>' . esc_html__( 'Nothing here yet. Build a webinar with the assistant and your invitations are written along with it.', 'webinar-ignition' ) . '</p>';
		} else {
			echo '<ul class="wi-lk-list">';
			foreach ( $list as $entry ) {
				echo '<li><a href="' . esc_url( wi_launch_kit_admin_url( $entry['id'] ) ) . '">' . esc_html( $entry['title'] ) . '</a></li>';
			}
			echo '</ul>';
		}
		echo '</div>';
		return;
	}

	$data = wi_launch_kit_campaign( $campaign_id );
	if ( ! $data ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'That webinar does not exist.', 'webinar-ignition' ) . '</p></div></div>';
		return;
	}

	// `webinar_name` gibt es auf einer Kampagne nicht — deshalb stand hier "Webinar 286"
	// statt des echten Titels. Der Titel steht in `webinarURLName2`.
	$title = ! empty( $data->webinarURLName2 ) ? (string) $data->webinarURLName2 : sprintf( /* translators: %d: webinar id */ __( 'Webinar %d', 'webinar-ignition' ), $campaign_id );
	$reg   = class_exists( 'WebinarignitionManager' ) ? (string) WebinarignitionManager::webinarignition_get_permalink( $data, 'registration' ) : '';
	$kit   = wi_launch_kit_get( $campaign_id );

	echo '<h2 class="wi-lk-sub">' . esc_html( $title ) . '</h2>';

	if ( null === $kit ) {
		if ( wi_launch_kit_is_queued( $campaign_id ) ) {
			echo '<p>' . esc_html__( 'Your invitations are being written right now. Reload this page in two to three minutes and they will be here.', 'webinar-ignition' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( wi_launch_kit_admin_url( $campaign_id ) ) . '">'
				. esc_html__( 'Reload', 'webinar-ignition' ) . '</a></p>';
			echo '</div>';
			return;
		}
		// Ein gescheiterter Lauf sagt jetzt, dass er gescheitert ist — statt den Gastgeber vor
		// demselben Knopf stehen zu lassen, als waere nie etwas passiert.
		$failure = wi_launch_kit_get_failure( $campaign_id );
		if ( '' !== $failure ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( $failure ) . '</p></div>';
		} else {
			echo '<p>' . esc_html__( 'Your invitations have not been written yet.', 'webinar-ignition' ) . '</p>';
		}
		echo '<form method="post">';
		wp_nonce_field( 'wi_lk_build_' . $campaign_id );
		echo '<p><button type="submit" name="wi_lk_build" value="1" class="button button-primary">'
			. esc_html__( 'Write my invitations now', 'webinar-ignition' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Writing starts right away and takes two to three minutes. You can leave this page — your invitations wait here for you.', 'webinar-ignition' ) . '</p>';
		echo '</form></div>';
		return;
	}

	$kinds = wi_launch_kit_invitation_kinds();
	// KANAL-ACHSE (2026-08-25): die vier Zeitpunkte sind fuer den Kanal geschrieben, den der
	// Gastgeber im Gespraech genannt hat. Nur bei einem Nicht-E-Mail-Kanal sagen wir das — bei
	// E-Mail (list) waere die Zeile redundant.
	$kit_channel = isset( $kit['channel'] ) ? (string) $kit['channel'] : 'list';
	if ( '' !== $kit_channel && 'list' !== $kit_channel ) {
		$channel_label = isset( wi_launch_kit_channels()[ $kit_channel ] ) ? wi_launch_kit_channels()[ $kit_channel ] : $kit_channel;
		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'These four invitations are written for', 'webinar-ignition' ) . ': ' . esc_html( $channel_label ) . '.</strong> '
			. esc_html__( 'They match the channel you said you can reach your people on, not a newsletter.', 'webinar-ignition' ) . '</p></div>';
	}

	if ( '' !== $reg ) {
		echo '<div class="wi-lk-share">';
		echo '<p><strong>' . esc_html__( 'Your registration link', 'webinar-ignition' ) . '</strong></p>';
		wi_launch_kit_render_block( 'wi-lk-url', __( 'Link to share', 'webinar-ignition' ), $reg );
		$share_text = isset( $kit['invitations']['announcement']['subject'] ) ? (string) $kit['invitations']['announcement']['subject'] : $title;
		echo '<p class="wi-lk-social">';
		printf(
			'<a class="button" target="_blank" rel="noopener noreferrer" href="%s">%s</a> ',
			esc_url( 'https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode( $reg ) ),
			esc_html__( 'Share on LinkedIn', 'webinar-ignition' )
		);
		printf(
			'<a class="button" target="_blank" rel="noopener noreferrer" href="%s">%s</a> ',
			esc_url( 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $reg ) ),
			esc_html__( 'Share on Facebook', 'webinar-ignition' )
		);
		printf(
			'<a class="button" target="_blank" rel="noopener noreferrer" href="%s">%s</a>',
			esc_url( 'https://wa.me/?text=' . rawurlencode( $share_text . ' ' . $reg ) ),
			esc_html__( 'Share on WhatsApp', 'webinar-ignition' )
		);
		echo '</p></div>';
	}

	// Befund 1+2 (Regel 3): fehlt ein Teil, steht der ehrliche Satz dazu — und ein Knopf, der
	// nur DIESEN Teil nachbaut. Der andere Teil bleibt unberuehrt stehen.
	echo '<h2>' . esc_html__( 'Your four invitation emails', 'webinar-ignition' ) . '</h2>';
	if ( wi_launch_kit_part_stands( $kit, 'invitations' ) ) {
		echo '<p>' . esc_html__( 'Paste these into your own email tool and send them. They carry no placeholders — everything is written out in full.', 'webinar-ignition' ) . '</p>';

		$index = 0;
		foreach ( $kinds as $kind => $label ) {
			if ( empty( $kit['invitations'][ $kind ] ) ) {
				continue;
			}
			$index++;
			$mail = $kit['invitations'][ $kind ];
			echo '<div class="wi-lk-mail">';
			echo '<h3>' . esc_html( sprintf( '%d. %s', $index, $label ) ) . '</h3>';
			wi_launch_kit_render_block( 'wi-lk-sbj-' . $kind, __( 'Subject', 'webinar-ignition' ), (string) $mail['subject'] );
			wi_launch_kit_render_block( 'wi-lk-body-' . $kind, __( 'Body', 'webinar-ignition' ), (string) $mail['body'] );
			printf(
				'<p><a class="button" href="%s">%s</a></p>',
				esc_url( 'mailto:?subject=' . rawurlencode( (string) $mail['subject'] ) . '&body=' . rawurlencode( (string) $mail['body'] ) ),
				esc_html__( 'Open in my email program', 'webinar-ignition' )
			);
			echo '</div>';
		}
	} else {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Your invitations have not been written yet.', 'webinar-ignition' ) . '</p></div>';
		echo '<form method="post" class="wi-lk-rebuild">';
		wp_nonce_field( 'wi_lk_build_' . $campaign_id );
		echo '<p><button type="submit" name="wi_lk_build_part" value="invitations" class="button button-primary">'
			. esc_html__( 'Write my invitations now', 'webinar-ignition' ) . '</button></p>';
		echo '</form>';
	}

	echo '<h2>' . esc_html__( 'Your ten minutes, written out', 'webinar-ignition' ) . '</h2>';
	if ( wi_launch_kit_part_stands( $kit, 'teleprompter' ) ) {
		echo '<p>' . esc_html__( 'Read this out loud. It is written the way you speak, not the way slides are written.', 'webinar-ignition' ) . '</p>';
		$full = '';
		if ( ! empty( $kit['teleprompter']['opening'] ) ) {
			$full .= (string) $kit['teleprompter']['opening'] . "\n\n";
		}
		foreach ( $kit['teleprompter']['sections'] as $section ) {
			$head = trim( ( isset( $section['minute'] ) ? (string) $section['minute'] : '' ) . ' ' . ( isset( $section['heading'] ) ? (string) $section['heading'] : '' ) );
			if ( '' !== $head ) {
				$full .= $head . "\n";
			}
			$full .= (string) $section['script'] . "\n\n";
		}
		wi_launch_kit_render_block( 'wi-lk-script', __( 'Teleprompter script', 'webinar-ignition' ), rtrim( $full ) );
	} else {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Your script for the ten minutes you speak has not been written yet.', 'webinar-ignition' ) . '</p></div>';
		echo '<form method="post" class="wi-lk-rebuild">';
		wp_nonce_field( 'wi_lk_build_' . $campaign_id );
		echo '<p><button type="submit" name="wi_lk_build_part" value="teleprompter" class="button button-primary">'
			. esc_html__( 'Write my script now', 'webinar-ignition' ) . '</button></p>';
		echo '</form>';
	}

	// Ein vorhandenes Kit wird NICHT stillschweigend ersetzt — der Gastgeber bestaetigt erst,
	// dass die Texte, die er hier gerade liest, ueberschrieben werden duerfen.
	echo '<form method="post" class="wi-lk-rebuild" onsubmit="return confirm(' . esc_attr( wp_json_encode( __( 'This replaces the invitations and the script you see here with newly written ones. Copy anything you want to keep first. Write them again?', 'webinar-ignition' ) ) ) . ');">';
	wp_nonce_field( 'wi_lk_build_' . $campaign_id );
	echo '<p><button type="submit" name="wi_lk_build" value="1" class="button">'
		. esc_html__( 'Write them again', 'webinar-ignition' ) . '</button></p>';
	echo '</form>';

	echo '</div>';

	?>
	<style>
		.wi-lk-wrap .wi-lk-sub { margin: 0 0 1em; font-weight: 400; color: #50575e; }
		.wi-lk-wrap .wi-lk-block { margin: 0 0 1em; max-width: 860px; }
		.wi-lk-wrap .wi-lk-block__head { display: flex; align-items: center; justify-content: space-between; gap: 1em; margin-bottom: .35em; }
		.wi-lk-wrap .wi-lk-text { width: 100%; font-family: inherit; line-height: 1.5; }
		.wi-lk-wrap .wi-lk-mail { padding: 1em 0 .5em; border-top: 1px solid #dcdcde; }
		.wi-lk-wrap .wi-lk-share { margin: 1em 0 2em; }
		.wi-lk-wrap .wi-lk-social .button { margin-right: .5em; }
		.wi-lk-wrap .wi-lk-rebuild { margin-top: 2em; }
	</style>
	<script>
	( function () {
		document.querySelectorAll( '.wi-lk-copy' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var el = document.getElementById( btn.getAttribute( 'data-target' ) );
				if ( ! el ) { return; }
				el.removeAttribute( 'readonly' );
				el.select();
				try { document.execCommand( 'copy' ); } catch ( e ) {}
				if ( navigator.clipboard && navigator.clipboard.writeText ) {
					navigator.clipboard.writeText( el.value )['catch']( function () {} );
				}
				el.setAttribute( 'readonly', 'readonly' );
				window.getSelection().removeAllRanges();
				var old = btn.textContent;
				btn.textContent = <?php echo wp_json_encode( __( 'Copied', 'webinar-ignition' ) ); ?>;
				setTimeout( function () { btn.textContent = old; }, 1600 );
			} );
		} );
	}() );
	</script>
	<?php
}
