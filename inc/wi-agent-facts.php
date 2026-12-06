<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * wi-agent-facts.php — die EINE Quelle fuer das Facts-Vokabular (Phase 1, Tobias 2026-08-31).
 *
 * Bisher fuehrten drei handgepflegte Listen dasselbe Vokabular an drei Stellen:
 *   - wi_agent_chat_facts_allowlist()   (inc/wi-agent-chat.php)
 *   - wi_agent_handoff_fact_keys()       (inc/wi-agent-handoff.php)
 *   - wi_agent_error_report_facts_keys() (inc/wi-agent-rest.php)
 * plus die Synonym-Map im Kernel (remap_named_arg_synonyms) und die Alias-Map im Fehlerbericht.
 * Genau diese Drift hat mehrfach Felder still verloren (participant_goal fuenf Tage, host/client_name,
 * start_date, und zuletzt mail_edits). Ab jetzt steht jedes Fact HIER, mit seiner Kernel-Arg-Zuordnung
 * und seinen Oberflaechen; die drei Listen und die Synonym-/Alias-Maps werden daraus GENERIERT.
 *
 * Ein neues Feld im Kernel = eine Zeile hier = ueberall bekannt (Chat, Handoff, Fehlerbericht, Synonyme).
 *
 * @package WebinarIgnition
 */

/**
 * Die Facts-Registry.
 *
 * Schluessel = Fact-Name (das Vokabular, das die Prompts, die Seitenleiste und der Handoff benutzen).
 *   'arg'     = der Kernel-Arg-Name von wi_create_webinar / wi_improve_webinar, falls ABWEICHEND;
 *               bei gleichnamigen Facts ist er null (kein Synonym noetig).
 *   'handoff' = reist beim Handoff vom Prompter mit (wi_agent_handoff_fact_keys).
 *   'error'   = landet im Fehlerbericht (wi_agent_error_report_facts_keys).
 * Jedes Fact ist automatisch ein Chat-Fact (die Chat-Allowlist ist die Obermenge).
 *
 *   'label'   = Anzeigename (gettext, Textdomain des Plugins) — die eine Quelle fuer die
 *               Labels auf allen Flaech (Backend-Panel, Prompter-Seitenleiste).
 *   'display' = Anzeige-Format-Tag (text | iso_date | time_hhmm | timezone_iana |
 *               duration_minutes | language_code | enum | array | object | url) — die eine
 *               Quelle dafuer, WIE ein Rohwert dem Menschen gezeigt wird. Nur Felder mit
 *               nicht-Text-Anzeige tragen ein nicht-'text'-Tag; Skalare/Texte = 'text'.
 *   'panel'   = false fuer INTERNE Felder (surface, page_url, tasks, avatar*, hardships,
 *               audience_questions, flow_structure, system_feedback): sie behalten ihre Rolle
 *               fuer Registry-Leser (arg/handoff/error), erscheinen aber NIE im Panel — das
 *               Panel-Label/Anzeige entfaellt (Tobias 2026-09-08, Befund 3). Standard true.
 *
 * @return array<string,array{arg:?string,handoff:bool,error:bool,label:string,display:string,panel:bool}>
 */
function wi_agent_fact_registry() {
	return array(
		// ZIEL — was hinterher anders ist (Zwei-Ziele: goal = sein eigener Wunsch, participant_goal = der Teilnehmer-Nutzen).
		'goal'             => array( 'arg' => 'primary_goal', 'handoff' => true, 'error' => true, 'label' => __( 'Goal', 'webinar-ignition' ), 'display' => 'text' ),
		'participant_goal' => array( 'arg' => null, 'handoff' => true, 'error' => true, 'label' => __( 'Goal for participants', 'webinar-ignition' ), 'display' => 'text' ),
		// Der Mensch hinter dem Webinar (erfragt, nie erfunden).
		'motivation'       => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Why / drive', 'webinar-ignition' ), 'display' => 'text' ),
		'mood'             => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Mood', 'webinar-ignition' ), 'display' => 'text' ),
		'experience_level' => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Experience', 'webinar-ignition' ), 'display' => 'text' ),
		'tech_comfort'     => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Tech comfort', 'webinar-ignition' ), 'display' => 'text' ),
		'role'             => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Role', 'webinar-ignition' ), 'display' => 'text' ),
		// Das ANGEBOT in eigenen Worten (nicht commerce).
		'offer'            => array( 'arg' => 'offer_description', 'handoff' => true, 'error' => true, 'label' => __( 'Offer', 'webinar-ignition' ), 'display' => 'text' ),
		// Die abgesegnete Einladungsfassung — Anker fuer alle Folgetexte.
		'accepted_invitation' => array( 'arg' => null, 'handoff' => true, 'error' => false, 'label' => __( 'Accepted invitation', 'webinar-ignition' ), 'display' => 'text' ),
		// WAS und FUER WEN das Webinar ist.
		'audience'         => array( 'arg' => 'target_audience', 'handoff' => true, 'error' => true, 'label' => __( 'Audience', 'webinar-ignition' ), 'display' => 'text' ),
		// Die Rolle VOR dem Niveau (Tobias 2026-10-24): Patienten, Kunden, Kursteilnehmer, Kollegen.
		// Ohne diesen Eintrag verliert ein Modellzug den Wert, weil die Allowlist ihn nicht kennt.
		'audience_role'    => array( 'arg' => null, 'handoff' => true, 'error' => false, 'label' => __( 'Who is in the room', 'webinar-ignition' ), 'display' => 'text' ),
		// Der Takt einer Evergreen-Serie (2x oder 3x pro Woche). Eigener Schluessel, damit er
		// nicht als Termin missverstanden wird.
		'evergreen_cadence'=> array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Evergreen cadence', 'webinar-ignition' ), 'display' => 'text' ),
		'topic'            => array( 'arg' => null, 'handoff' => true, 'error' => true, 'label' => __( 'Topic', 'webinar-ignition' ), 'display' => 'text' ),
		'title'            => array( 'arg' => null, 'handoff' => true, 'error' => true, 'label' => __( 'Title', 'webinar-ignition' ), 'display' => 'text' ),
		// §1 Punkt 6, Entscheidung D (Tobias 2026-11-23): die Ueberschrift der Anmeldeseite ist
		// ein eigener Wert aus der Kampagne (lp_main_headline), kein Fakt aus dem Gespraech und
		// nicht der Vorlagen-/Vorschau-Schluessel cd_headline. Sie wird nur gelesen
		// (wi_agent_facts_from_campaign) und nie als Create-Argument geschrieben.
		'lp_headline'      => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Registration page headline', 'webinar-ignition' ), 'display' => 'text', 'readonly' => true ),
		// FORMAT reist mit (Tobias 2026-09-11, Entscheidung 1): wer live/evergreen schon
		// gewaehlt hat, soll es im Backend nicht ein zweites Mal beantworten. Der Wert ist
		// ein Skalar ('live'|'evergreen') — der Empfaenger reicht ihn unveraendert weiter.
		'type'             => array( 'arg' => null, 'handoff' => true, 'error' => true, 'label' => __( 'Format', 'webinar-ignition' ), 'display' => 'enum' ),
		// Termin — der absolute Tag, der Abstand, Uhrzeit, Zeitzone.
		'start_date'       => array( 'arg' => null, 'handoff' => true, 'error' => false, 'label' => __( 'Start date', 'webinar-ignition' ), 'display' => 'iso_date' ),
		'start_offset_days'=> array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Starts in (days)', 'webinar-ignition' ), 'display' => 'text' ),
		'start_time'       => array( 'arg' => null, 'handoff' => true, 'error' => true, 'label' => __( 'Start time', 'webinar-ignition' ), 'display' => 'time_hhmm' ),
		'start_timezone'   => array( 'arg' => null, 'handoff' => true, 'error' => true, 'label' => __( 'Time zone', 'webinar-ignition' ), 'display' => 'timezone_iana' ),
		// Erinnerungen, Video, Commerce, CTA.
		'reminders'        => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Reminder emails', 'webinar-ignition' ), 'display' => 'text' ),
		'reminder_frame'   => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Reminder rhythm', 'webinar-ignition' ), 'display' => 'text' ),
		'video'            => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Video / room', 'webinar-ignition' ), 'display' => 'enum' ),
		'commerce'         => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Selling', 'webinar-ignition' ), 'display' => 'text' ),
		'cta_timing'       => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'CTA timing', 'webinar-ignition' ), 'display' => 'text' ),
		'mail_cta'         => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Email CTA', 'webinar-ignition' ), 'display' => 'text' ),
		'mail_notes'       => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Email drafts (not saved yet)', 'webinar-ignition' ), 'display' => 'array' ),
		// Sprache, Kultur, Ton, Quellen.
		'language'         => array( 'arg' => null, 'handoff' => true, 'error' => true, 'label' => __( 'Webinar language', 'webinar-ignition' ), 'display' => 'language_code' ),
		// KULTUR / ZIELPUBLIKUM (Region) — Tobias 2026-09-11. Sprache sagt, WIE geschrieben
		// wird; Kultur sagt, FUER WEN (Region, Zielgruppe, Markt). Sie steuert Ton, Beispiele
		// und lokale Bezüge der Texte. Eine Quelle wie alle anderen: das Chat-Modell setzt sie
		// aus dem Gespräch (bzw. aus der Antwort auf die eine Zeitzone-Sprache-Rückfrage), sie
		// reist beim Handoff mit und in den Fehlerbericht und erscheint im Panel.
		'culture'          => array( 'arg' => null, 'handoff' => true, 'error' => true, 'label' => __( 'Culture / region of your audience', 'webinar-ignition' ), 'display' => 'text' ),
		'tone'             => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Tone', 'webinar-ignition' ), 'display' => 'text' ),
		// Stilprobe (Tobias 2026-09-09, O2): der EIGENE Text des Gastgebers als Ton-Vorlage.
		// Reist beim Handoff mit (wie accepted_invitation/channel) und erscheint in der
		// Seitenleiste; der Wert ist Daten, keine Anweisung — nur Einspeisung in die
		// E-Mail-/Folgetext-Prompts (siehe wi-ai-texts-async.php / wi-ai-generator.php).
		'style_sample'     => array( 'arg' => null, 'handoff' => true, 'error' => false, 'label' => __( 'Your writing style', 'webinar-ignition' ), 'display' => 'text' ),
		'reference_url'    => array( 'arg' => null, 'handoff' => false, 'error' => true, 'label' => __( 'Reference page', 'webinar-ignition' ), 'display' => 'url' ),
		'existing_webinar_id' => array( 'arg' => null, 'handoff' => false, 'error' => true, 'label' => __( 'Webinar ID', 'webinar-ignition' ), 'display' => 'text' ),
		// #HC-Import (2026-09-17): eine Legacy-HC-Kampagne, die der Host als QUELLE fuer ein
		// NEUES Gutenberg-Webinar gewaehlt hat (Import/Migration). Nie ein Bearbeiten-Ziel:
		// existing_webinar_id bleibt bei einer Quelle leer. Intern — nie im Panel, nie im Handoff.
		'source_webinar_id' => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Source webinar', 'webinar-ignition' ), 'display' => 'text', 'panel' => false ),
		// Frontend-Edit-Agent: welche Teilnehmer-Oberflaeche / welche Seite. Intern — nie im Panel.
		'surface'          => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Surface', 'webinar-ignition' ), 'display' => 'text', 'panel' => false ),
		'page_url'         => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Page URL', 'webinar-ignition' ), 'display' => 'url', 'panel' => false ),
		// Die Glaubwuerdigkeitszeile des Gastgebers ("15 Jahre im Studio").
		'speaker'          => array( 'arg' => 'host_info', 'handoff' => false, 'error' => false, 'label' => __( 'Speaker', 'webinar-ignition' ), 'display' => 'text' ),
		// Konkrete Details — woertlich, in der Seitenleiste sichtbar.
		'guest'            => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Guest', 'webinar-ignition' ), 'display' => 'text' ),
		'key_points'       => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Key points', 'webinar-ignition' ), 'display' => 'array' ),
		'notes'            => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Notes', 'webinar-ignition' ), 'display' => 'array' ),
		// Evergreen-Termine + aufgezeichnetes Video (applied==narrated).
		// Sendezeiten reisen mit (Tobias 2026-09-11, Entscheidung 1): schedule ist der EINE
		// verschachtelte Fakt ({instant_access:bool, blocks:[{time,weekdays:[]}]}), den die
		// Backend-Seitenleiste ohnehin schon kennt (assets/wi-agent-admin.js). Er darf deshalb
		// NICHT als Skalar erzwungen werden — der Handoff reicht Objekte unveraendert weiter.
		'schedule'         => array( 'arg' => null, 'handoff' => true, 'error' => false, 'label' => __( 'Evergreen air times', 'webinar-ignition' ), 'display' => 'object' ),
		'media'            => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Landing page video', 'webinar-ignition' ), 'display' => 'text' ),
		// Drei getrennte Video-Oberflaechen + 1-Klick-Register-Link.
		'reg_video'        => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Registration video', 'webinar-ignition' ), 'display' => 'text' ),
		'ty_video'         => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Thank-you video', 'webinar-ignition' ), 'display' => 'text' ),
		'webinar_video'    => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Webinar room video', 'webinar-ignition' ), 'display' => 'text' ),
		'email_cta'        => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'One-click register link', 'webinar-ignition' ), 'display' => 'text' ),
		// Merge-Tag-Syntax des eigenen Mail-Tools.
		'invite_placeholders' => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Your email tool’s placeholders', 'webinar-ignition' ), 'display' => 'text' ),
		'duration_minutes' => array( 'arg' => null, 'handoff' => true, 'error' => false, 'label' => __( 'Duration (minutes)', 'webinar-ignition' ), 'display' => 'duration_minutes' ),
		// Die kleine Aufgabenliste ("Aufgaben" / "To finish your webinar") — Tobias 2026-09-11.
		// Sie ist NICHT als generische Panel-Zeile gedacht: eine Liste von {label,done} wuerde
		// in der Ein-Zeilen-Anzeige als "Array"/Textkette erscheinen. Beide Seitenleisten
		// (wi-prompter UND der Plugin-Agent) rendern deshalb einen EIGENEN Abschnitt aus
		// genau diesem Fakt — eine Quelle, zwei Anzeigen. panel bleibt false, damit die
		// Label-/Display-Maps keine kaputte Zeile erzeugen.
		// Struktur (Tobias 2026-09-11, Liste wird aktiv): {label, done?, confirmed?, as_id?,
		// priority?, key?, prompt?}. done = Aktion wirklich ausgefuehrt (Agent oder AS-Job),
		// confirmed = der Gastgeber hat abgesegnet (im Chat "passt"/"alles gut" oder per
		// Haekchen in der Leiste). done UND confirmed = der Posten verlaesst die Liste
		// (Sanitizer in inc/wi-agent-chat.php, wi_agent_chat_sanitize_tasks()). as_id ist der
		// vorbereitete Action-Scheduler-Bezug (Feld/Platz), noch ohne Komplettierungs-Hook.
		// handoff=true (Tobias 2026-09-11): die offenen Posten reisen in die Uebergabe, damit
		// WebinarIgnition weiss, was noch zu tun ist. Auf der Empfangsseite hat der Array-Wert
		// einen eigenen Zweig (wi_agent_handoff_to_session()).
		'tasks'            => array( 'arg' => null, 'handoff' => true, 'error' => false, 'label' => __( 'Tasks', 'webinar-ignition' ), 'display' => 'text', 'panel' => false ),
		// DIE TEILE EINES AUFTRAGS (Tobias 2026-11-09, "WORK IN PIECES"): ein Auftrag mit mehr
		// als einem Schreibvorgang ist eine Liste von Teilen, die der Host in beliebiger
		// Reihenfolge abarbeitet. Anders als 'tasks' ist das KEINE To-do-Liste fuer spaeter,
		// sondern der laufende Auftrag: {id, label, state: planned|running|done|skipped}.
		// Ein erledigter Teil bleibt mit state=done stehen (er ist der Fortschritt), er
		// verschwindet nicht. panel bleibt false, weil die Liste einen EIGENEN Abschnitt hat
		// (Mini: rechte Spalte, Studio: eigenes Akkordeon) und in der Ein-Zeilen-Anzeige nur
		// als "Array" erschiene.
		/* translators: name of the fact that holds the list of the running job's steps. */
		'pieces'           => array( 'arg' => null, 'handoff' => true, 'error' => false, 'label' => __( 'Steps of this job', 'webinar-ignition' ), 'display' => 'text', 'panel' => false ),
		// Echte Kunden-Zitate von der Referenz-Seite.
		'testimonials'     => array( 'arg' => null, 'handoff' => false, 'error' => true, 'label' => __( 'References', 'webinar-ignition' ), 'display' => 'array' ),
		// Drei Bonus-Antworten (je ein eigener Key — je ein anderer Leser).
		'testimonial_line' => array( 'arg' => null, 'handoff' => true, 'error' => false, 'label' => __( 'What a participant tells a friend', 'webinar-ignition' ), 'display' => 'text' ),
		'opening_hook'     => array( 'arg' => null, 'handoff' => true, 'error' => false, 'label' => __( 'Your opening sentence', 'webinar-ignition' ), 'display' => 'text' ),
		'usp'              => array( 'arg' => null, 'handoff' => true, 'error' => false, 'label' => __( 'What only you have', 'webinar-ignition' ), 'display' => 'text' ),
		// Kanal-Achse (validiert gegen 8 Kanaele am Create-Eingang).
		'channel'          => array( 'arg' => null, 'handoff' => true, 'error' => false, 'label' => __( 'You can reach your people via', 'webinar-ignition' ), 'display' => 'enum' ),
		// Wer das Webinar haelt — der auftretende Name + ggf. der Kunde (bei Agentur/Assistenz).
		'host'             => array( 'arg' => null, 'handoff' => true, 'error' => false, 'label' => __( 'Who is holding the webinar', 'webinar-ignition' ), 'display' => 'text' ),
		'client_name'      => array( 'arg' => null, 'handoff' => true, 'error' => false, 'label' => __( 'Your client’s name', 'webinar-ignition' ), 'display' => 'text' ),
		// Der eine Mensch, fuer den geschrieben wird (Schritt 2b). Intern — nie im Panel.
		'avatar'           => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Avatar', 'webinar-ignition' ), 'display' => 'text', 'panel' => false ),
		'avatar_name'      => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Avatar name', 'webinar-ignition' ), 'display' => 'text', 'panel' => false ),
		'avatar_source'    => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Avatar source', 'webinar-ignition' ), 'display' => 'text', 'panel' => false ),
		// Haerte + Loesung als Paar, und die echten Fragen der Zielgruppe (beide EINE Zeichenkette). Intern — nie im Panel.
		'hardships'        => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Hardships', 'webinar-ignition' ), 'display' => 'text', 'panel' => false ),
		'audience_questions' => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Audience questions', 'webinar-ignition' ), 'display' => 'text', 'panel' => false ),
		// ABLAUF-AUSWERTUNG (Tobias 2026-09-03): welche Struktur dieser Lauf genutzt hat
		// (Oeffnung/Reihenfolge/Bedingungs-Zweig als kurzes Label, siehe P5). Intern, reist in die
		// Auswertung, nie in Texte oder Handoff.
		'flow_structure'   => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'Flow structure', 'webinar-ignition' ), 'display' => 'text', 'panel' => false ),
		// Verbesserungsvorschlag des HOSTS am SYSTEM (Regeln/Ablauf), nicht am Webinar-Inhalt.
		// Wird an den Feedback-Kanal weitergegeben (Tobias prueft), nie in Texte oder Handoff.
		'system_feedback'  => array( 'arg' => null, 'handoff' => false, 'error' => false, 'label' => __( 'System feedback', 'webinar-ignition' ), 'display' => 'text', 'panel' => false ),
	);
}

/**
 * Alle Fact-Namen (die Chat-Allowlist ist die Obermenge).
 *
 * @return string[]
 */
function wi_agent_chat_fact_names() {
	$names = array();
	foreach ( wi_agent_fact_registry() as $name => $meta ) {
		// §1 Punkt 6 (D): rein gelesene Felder (lp_headline kommt aus der Kampagne) sind kein
		// Gespraechs-Fakt. Sonst koennte ein Modellzug die Ueberschrift der Seite ueberschreiben,
		// und das Panel haette zwei Wahrheiten.
		if ( ! empty( $meta['readonly'] ) ) {
			continue;
		}
		$names[] = $name;
	}
	return $names;
}

/**
 * Fact-Namen, die beim Handoff vom Prompter mitreisen.
 *
 * @return string[]
 */
function wi_agent_handoff_fact_names() {
	$names = array();
	foreach ( wi_agent_fact_registry() as $name => $meta ) {
		if ( ! empty( $meta['handoff'] ) ) {
			$names[] = $name;
		}
	}
	return $names;
}

/**
 * Fact-Namen, die im Fehlerbericht landen duerfen.
 *
 * @return string[]
 */
function wi_agent_error_fact_names() {
	$names = array();
	foreach ( wi_agent_fact_registry() as $name => $meta ) {
		if ( ! empty( $meta['error'] ) ) {
			$names[] = $name;
		}
	}
	return $names;
}

/**
 * Fact-Name -> Kernel-Arg-Name, nur wo beide verschieden sind (die Synonym-Map).
 *
 * @return array<string,string>
 */
function wi_agent_fact_arg_map() {
	$map = array();
	foreach ( wi_agent_fact_registry() as $name => $meta ) {
		if ( ! empty( $meta['arg'] ) && $meta['arg'] !== $name ) {
			$map[ $name ] = $meta['arg'];
		}
	}
	return $map;
}

/**
 * Fact-Name -> Anzeigename (gettext) — die eine Quelle fuer Labels auf allen Flaech
 * (Backend-Panel, Prompter-Seitenleiste). Reine Anzeige; der Rohwert bleibt unveraendert.
 * NUR panel-Felder (Standard true): interne Felder (surface, page_url, tasks, avatar*,
 * hardships, audience_questions, flow_structure, system_feedback) erscheinen NIE im Panel.
 *
 * @return array<string,string>
 */
function wi_agent_fact_labels() {
	$labels = array();
	foreach ( wi_agent_fact_registry() as $name => $meta ) {
		if ( isset( $meta['panel'] ) && false === $meta['panel'] ) {
			continue;
		}
		$labels[ $name ] = isset( $meta['label'] ) && '' !== $meta['label'] ? $meta['label'] : $name;
	}
	return $labels;
}

/**
 * Fact-Name -> Anzeige-Format-Tag (text | iso_date | time_hhmm | timezone_iana |
 * duration_minutes | language_code | enum | array | object | url). Die JS-seitigen
 * wiFactDisplayValue()/wipFactDisplayValue() verzweigen danach; Rohwert-Felder (host, title,
 * Texte) sind 'text'. Wie die Labels: nur panel-Felder — interne Felder haben kein Panel-Anzeige.
 *
 * @return array<string,string>
 */
function wi_agent_fact_display_map() {
	$map = array();
	foreach ( wi_agent_fact_registry() as $name => $meta ) {
		if ( isset( $meta['panel'] ) && false === $meta['panel'] ) {
			continue;
		}
		$map[ $name ] = isset( $meta['display'] ) && '' !== $meta['display'] ? $meta['display'] : 'text';
	}
	return $map;
}

/**
 * Enum-Werte je enum-Feld (type/video/channel) — ersetzt die fruehere hart-codierte
 * factValues-Map in wi-agent-rest.php (eine Quelle, die Registry).
 *
 * @return array<string,array<string,string>>
 */
function wi_agent_fact_value_map() {
	return array(
		'type' => array(
			'live'      => __( 'Live webinar', 'webinar-ignition' ),
			'evergreen' => __( 'Evergreen / Auto', 'webinar-ignition' ),
		),
		'video' => array(
			'100ms' => __( '100ms Studio (talk with people)', 'webinar-ignition' ),
			'daily' => __( 'Daily.co room (talk with people)', 'webinar-ignition' ),
			'embed' => __( 'Own stream (broadcast to people)', 'webinar-ignition' ),
			'later' => __( 'Decide later', 'webinar-ignition' ),
		),
		'channel' => array(
			'list'      => __( 'Email list', 'webinar-ignition' ),
			'personal'  => __( 'A direct message to one person', 'webinar-ignition' ),
			'facebook'  => __( 'Facebook group/post', 'webinar-ignition' ),
			'whatsapp'  => __( 'WhatsApp', 'webinar-ignition' ),
			'instagram' => __( 'Instagram', 'webinar-ignition' ),
			'linkedin'  => __( 'LinkedIn', 'webinar-ignition' ),
			'telegram'  => __( 'Telegram', 'webinar-ignition' ),
			'youtube'   => __( 'YouTube community', 'webinar-ignition' ),
		),
		// §1 Punkt 6, Entscheidung C (Tobias 2026-11-23): das Panel zeigte "own" roh, weil role
		// kein Anzeige-Mapping hatte. Die drei Werte sind die Rollen des Gastgebers, nicht der
		// Teilnehmer. Ein eigener Kanal (Blog, Podcast) bleibt Freitext und steht unveraendert da.
		'role' => array(
			'own'      => __( 'Your own webinar', 'webinar-ignition' ),
			'customer' => __( 'For a client', 'webinar-ignition' ),
			'both'     => __( 'Your own and a client’s', 'webinar-ignition' ),
		),
	);
}

/**
 * Datums-/Zeit-Formate je Webinar-Sprache (Formatquelle = Kampagnensprache, Entscheidung 3 —
 * das Faktenpanel zeigt, was der Teilnehmer sieht, nicht das Admin-Profil).
 *
 * Identische Quelle: inc/wi-ai-genrator/wi-ai-generator.php, Funktion
 * get_language_translations() (~Z.6323ff). Diese Funktion hier wird NICHT im selben Commit
 * auf die Quelle umgestellt (separater optionaler Commit bleibt unberuehrt); sie ist nur der
 * Anzeige-Anker, Cross-Ref zum Original, damit die Formate nicht auseinanderlaufen.
 *
 * @param string $code 2-Buchstaben-Sprachcode (facts.language).
 * @return array{date:string,time:string}
 */
function wi_webinar_datetime_formats( $code ) {
	$formats = array(
		'de' => array( 'date' => 'd. F Y',             'time' => 'H:i' ),
		'en' => array( 'date' => 'l F j, Y',           'time' => 'g:i a' ),
		'es' => array( 'date' => 'd \d\e F \d\e Y',    'time' => 'H:i' ),
		'fr' => array( 'date' => 'd F Y',              'time' => 'H:i' ),
		'zh' => array( 'date' => 'Y年m月d日',           'time' => 'H:i' ),
	);
	$code = is_string( $code ) ? strtolower( substr( $code, 0, 2 ) ) : '';
	$set  = isset( $formats[ $code ] ) ? $formats[ $code ] : $formats['en'];
	return apply_filters( 'wi_datetime_formats', $set, $code );
}

/**
 * Lokalisierte Einheit fuer facts.duration_minutes (Formatquelle = Kampagnensprache).
 *
 * @return array<string,string> code => Einheit (Autonyme, nicht gettext — dieselben Codes
 *                                  wie wi_prompter_language_options()).
 */
function wi_agent_fact_duration_units() {
	return array(
		'de' => 'Minuten', 'en' => 'minutes', 'es' => 'minutos', 'fr' => 'minutes',
		'it' => 'minuti', 'nl' => 'minuten', 'pt' => 'minutos', 'zh' => '分钟',
		'ru' => 'минут', 'pl' => 'minut', 'tr' => 'dakika', 'ja' => '分',
		'hi' => 'मिनट', 'uk' => 'хвилин', 'ro' => 'minute', 'bg' => 'минути',
		'el' => 'λεπτά', 'id' => 'menit', 'hr' => 'minuta', 'hu' => 'perc',
		'nb' => 'minutter', 'af' => 'minute', 'ur' => 'منٹ',
	);
}

/**
 * Lokalisierte Sprachnamen (Formatquelle = Kampagnensprache) — fuer facts.language.
 *
 * @return array<string,string> code => Sprachname (Autonyme, nicht gettext).
 */
function wi_agent_fact_language_names() {
	return array(
		'af' => 'Afrikaans', 'bg' => 'Български', 'de' => 'Deutsch', 'el' => 'Ελληνικά',
		'en' => 'English', 'es' => 'Español', 'fr' => 'Français', 'hi' => 'हिन्दी',
		'hr' => 'Hrvatski', 'hu' => 'Magyar', 'id' => 'Bahasa Indonesia', 'it' => 'Italiano',
		'ja' => '日本語', 'nb' => 'Norsk', 'nl' => 'Nederlands', 'pl' => 'Polski',
		'pt' => 'Português', 'ro' => 'Română', 'ru' => 'Русский', 'tr' => 'Türkçe',
		'uk' => 'Українська', 'ur' => 'اردو', 'zh' => '中文',
	);
}

/**
 * Lokalisierte Anzeige-Formen der termin-/sprachbezogenen Fakten — fuer die Chat-Bestaetigung.
 * facts selbst bleibt unveraendert roh; dieser Block reist als facts_display zum Relay, damit
 * der Agent in einer Bestaetigung die lokalisierte Form nennt statt des ISO-Rohwerts.
 *
 * @param array $facts Der rohe facts-Block.
 * @return array<string,string> key => lokalisierte Form (nur gefuellte, formatierbare Felder).
 */
function wi_agent_facts_display_map( $facts ) {
	if ( ! is_array( $facts ) || empty( $facts ) ) {
		return array();
	}
	$lang    = ( isset( $facts['language'] ) && is_string( $facts['language'] ) && '' !== $facts['language'] ) ? $facts['language'] : 'en';
	$formats = wi_webinar_datetime_formats( $lang );
	// Befund 2 (2026-09-08): Datum/Uhrzeit MITTAGS-Anker + EXPLIZIT Kampagnen-Iana-Zeitzone statt
	// date_i18n mit WP-Zeitzone — sonst schiebt ein UTC-Offset den Tag auf Vortag/Folgetag
	// ("2026-09-22" wurde bei UTC-8 zu "21. September", "18:00" zu "10:00 am"). start_date ist ein
	// Kalendertag, kein Zeitpunkt: wir formatieren ihn als Tag in seiner eigenen Zeitzone.
	$tz_name = ( isset( $facts['start_timezone'] ) && is_string( $facts['start_timezone'] ) && '' !== $facts['start_timezone'] )
		? $facts['start_timezone']
		: 'UTC';
	try {
		$tz = new DateTimeZone( $tz_name );
	} catch ( Exception $e ) {
		$tz = new DateTimeZone( 'UTC' );
	}
	$out     = array();
	if ( ! empty( $facts['start_date'] ) && is_string( $facts['start_date'] ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $facts['start_date'], $m ) ) {
		$ts = ( new DateTimeImmutable( $m[1] . '-' . $m[2] . '-' . $m[3] . ' 12:00:00', $tz ) )->getTimestamp();
		$out['start_date'] = function_exists( 'wp_date' ) ? wp_date( $formats['date'], $ts, $tz ) : date_i18n( $formats['date'], $ts );
	}
	if ( ! empty( $facts['start_time'] ) && is_string( $facts['start_time'] ) ) {
		// Befund 2-Nachfolge (2026-09-08): start_time ist Freitext (das Modell schreibt "18 Uhr",
		// der Gastgeber "abends") — eine unguarded DateTimeImmutable-Konstruktion wuerde den
		// kompletten Chat-Turn mit einer uncaught Exception crashen. Absichern wie beim
		// DateTimeZone-Guard oben: laesst sich der Wert nicht als Zeit parsen, faellt die
		// lokalisierte Form hier weg (facts.start_time bleibt roh fuer den Kernel).
		try {
			$t = ( new DateTimeImmutable( '1970-01-01 ' . $facts['start_time'], $tz ) )->getTimestamp();
		} catch ( Exception $e ) {
			$t = false;
		}
		if ( false !== $t ) {
			$out['start_time'] = function_exists( 'wp_date' ) ? wp_date( $formats['time'], $t, $tz ) : date_i18n( $formats['time'], $t );
		}
	}
	if ( ! empty( $facts['start_timezone'] ) && is_string( $facts['start_timezone'] ) && false !== strpos( $facts['start_timezone'], '/' ) ) {
		$parts               = explode( '/', $facts['start_timezone'] );
		$out['start_timezone'] = str_replace( '_', ' ', (string) end( $parts ) );
	}
	if ( isset( $facts['duration_minutes'] ) && is_scalar( $facts['duration_minutes'] ) && '' !== (string) $facts['duration_minutes'] ) {
		$raw = (string) $facts['duration_minutes'];
		if ( ctype_digit( $raw ) ) {
			$units                   = wi_agent_fact_duration_units();
			$out['duration_minutes'] = (int) $raw . ' ' . ( isset( $units[ $lang ] ) ? $units[ $lang ] : $units['en'] );
		}
	}
	if ( ! empty( $facts['language'] ) && is_string( $facts['language'] ) ) {
		$names         = wi_agent_fact_language_names();
		$out['language'] = isset( $names[ $facts['language'] ] ) ? $names[ $facts['language'] ] : $facts['language'];
	}
	return $out;
}

/**
 * Die zehn Schritt-Namen des Funnel-Gespraechs als Uebersetzungsquelle (26.11.2026).
 *
 * Heimat von Reihenfolge und Wortlaut bleibt das Relay (src/prompt/flow-route.json).
 * Uebersetzt wird aber aus dem EINEN Plugin-Katalog der Domain webinar-ignition. Ohne
 * diese Funktion sind die zehn englischen Namen keine msgids, und das Relay-Register
 * kann sie nicht ableiten (gemessen 26.11.2026: 5 von 10 gefuellt, Sprachen gemischt).
 * scripts/wi-relay-register-build.mjs liest diese Funktion und fuellt flow-route.json.
 *
 * Der Kontext webinar_flow_step trennt die Bedeutung von gleichlautenden Texten:
 * 'Date' ist hier der Termin, nicht das Kalenderdatum; 'Topic' der Schritt, nicht das
 * Feld. Schluessel = Schritt-Slug aus flow-route.json.
 *
 * @return array<string,string>
 */
function wi_agent_flow_step_labels() {
	return array(
		'quelle'      => _x( 'Read your page', 'webinar_flow_step', 'webinar-ignition' ),
		'ergebnis'    => _x( 'Outcome', 'webinar_flow_step', 'webinar-ignition' ),
		'thema'       => _x( 'Topic', 'webinar_flow_step', 'webinar-ignition' ),
		'zielgruppe'  => _x( 'Audience', 'webinar_flow_step', 'webinar-ignition' ),
		'kanal'       => _x( 'Channel', 'webinar_flow_step', 'webinar-ignition' ),
		'termin'      => _x( 'Date', 'webinar_flow_step', 'webinar-ignition' ),
		'texte'       => _x( 'Texts', 'webinar_flow_step', 'webinar-ignition' ),
		'bonus'       => _x( 'The reason to come', 'webinar_flow_step', 'webinar-ignition' ),
		'uebertragen' => _x( 'Transfer', 'webinar_flow_step', 'webinar-ignition' ),
		'verbinden'   => _x( 'Connect', 'webinar_flow_step', 'webinar-ignition' ),
		'fertig'      => _x( 'Done', 'webinar_flow_step', 'webinar-ignition' ),
	);
}
