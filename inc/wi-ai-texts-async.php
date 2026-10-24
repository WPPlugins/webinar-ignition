<?php
/**
 * Die Mailtexte einer KI-Kampagne im Hintergrund schreiben (#A2170, P180).
 *
 * WARUM ES DAS GIBT
 *
 * Gemessen am 26.08.2026 auf Cloudways-Staging: EIN Aufruf von `webinar_content` — die
 * Anmeldeseite UND die fuenf Mails in einem Zug — brauchte 111,4 Sekunden. Mal vier solcher
 * Schritte je Webinar (Zielgruppen-Bild, Inhalt, Quellenwahl, Anmeldeseite) plus Bilder und
 * Website-Ernte war ein `create-webinar` ueber zehn Minuten unterwegs. Das passt zu keinem
 * KI-Client: der Browser bricht bei 120 s ab, der Connector spaeter, und der Gastgeber sah
 * eine Fehlermeldung, waehrend PHP im Hintergrund weiterlief und sein Webinar trotzdem baute.
 * Ein Fehler, hinter dem in Wahrheit ein fertiges Webinar stand — das Schlimmste von beidem.
 *
 * DIE TRENNUNG
 *
 * Der Gastgeber wartet auf genau eine Sache: den Link zu seiner Anmeldeseite. Die fuenf Mails
 * liest zum ersten Mal ein Teilnehmer, und zwar fruehestens einen Tag spaeter (Slot 1 geht
 * "1 Tag vorher" raus). Also entsteht die Anmeldeseite im Aufruf, und die Mails entstehen
 * gleich danach hier — im Action Scheduler, wie WI Mailversand und Einladungstexte laengst
 * nachplant (inc/wi-lead-mail-async.php, inc/wi-agent-launch-kit.php).
 *
 * WAS PASSIERT, WENN DIESER LAUF AUSFAELLT
 *
 * Nichts Kaputtes. `merge_content_into_template()` fuellt jedes Mail-Feld, das die KI nicht
 * geliefert hat, aus der Grundvorlage und den Uebersetzungen. Die Kampagne hat dann von der
 * ersten Sekunde an vollstaendige Mails in der richtigen Sprache — nur eben die Standardtexte
 * statt der geschriebenen. Es gibt keinen Zustand, in dem ein Teilnehmer eine leere Mail
 * bekaeme. Der Zustand steht auf der Kampagne (`wi_ai_texts_status`), damit der Gastgeber
 * und die KI ihn erfragen koennen, statt zu raten.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Gruppe im Action Scheduler — dieselbe wie beim Einladungs-Kit. */
const WI_AI_TEXTS_GROUP = 'webinar-ignition-agent';

/** Hakenname des nachgelagerten Laufs. */
const WI_AI_TEXTS_HOOK = 'wi_ai_texts_job';

/**
 * Ab wann ein Wartezustand nicht mehr geglaubt wird.
 *
 * Ohne Ablauf wartet ein Gastgeber fuer immer auf etwas, das nach einem Absturz nie kommt.
 * 15 Minuten sind grosszuegig: der Lauf selbst dauert gemessen unter einer Minute.
 */
const WI_AI_TEXTS_STALE_SECONDS = 900;

/**
 * Kampagnen-Objekt frisch aus der Datenbank, an jedem Zwischenspeicher vorbei.
 *
 * Zwischen dem Lesen hier und dem Schreiben unten liegt der Modellaufruf — Sekunden, in
 * denen der Gastgeber in einem anderen Prozess seine Kampagne speichert. Dieselbe Begruendung
 * wie in wi_launch_kit_campaign_fresh(); wenn es die gibt, wird sie benutzt statt kopiert.
 *
 * @param int $campaign_id Kampagne.
 * @return object|null
 */
function wi_ai_texts_campaign_fresh( $campaign_id ) {
	if ( function_exists( 'wi_launch_kit_campaign_fresh' ) ) {
		return wi_launch_kit_campaign_fresh( $campaign_id );
	}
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
 * @param string $option_name Optionsname.
 * @return void
 */
function wi_ai_texts_forget_caches( $option_name ) {
	if ( function_exists( 'wi_launch_kit_forget_campaign_caches' ) ) {
		wi_launch_kit_forget_campaign_caches( $option_name );
		return;
	}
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
 * Mehrere Felder auf der Kampagne setzen — und sonst nichts anfassen.
 *
 * WARUM NICHT "FRISCH LESEN UND SCHREIBEN"
 *
 * Zwischen Lesen und Schreiben passt immer ein anderer. Deshalb traegt das UPDATE den alten
 * Stand als Bedingung mit; hat inzwischen jemand geschrieben, trifft die Bedingung nicht mehr,
 * die Zeile bleibt unberuehrt, und der Versuch laeuft mit dessen Stand noch einmal. Der
 * Vergleich ist BYTEWEISE, weil `wp_options.option_value` auf einer Kollation steht, die
 * Gross- und Kleinschreibung ignoriert — ohne `CAST( … AS BINARY )` haelt die Datenbank
 * "Gastgeber" und "gastgeber" fuer denselben Wert und der Waechter greift nicht.
 *
 * Das ist genau wi_launch_kit_write_campaign_field(), nur fuer mehrere Felder in EINEM
 * Durchgang: die 24 Mail-Felder einzeln zu schreiben hiesse, das ganze Kampagnen-Objekt
 * 24-mal zu lesen und zu serialisieren.
 *
 * WARUM ES DEN FINGERABDRUCK GIBT
 *
 * Der Waechter oben schuetzt gegen den GLEICHZEITIGEN Schreibvorgang, nicht gegen den, der
 * dazwischen schon fertig war. Der Gastgeber bekommt seinen Link sofort und kann in den
 * dreissig Sekunden bis zu diesem Lauf einen Betreff umschreiben — dann liest der Lauf dessen
 * Fassung frisch ein und legt trotzdem den KI-Text darueber. Der Gastgeber saehe seine
 * Aenderung verschwinden und wuesste nicht warum. Deshalb merkt sich der Auftrag beim
 * Einplanen den Fingerabdruck jedes Mail-Feldes; steht beim Schreiben ein anderer da, hat ein
 * Mensch das Feld angefasst und es bleibt, wie er es wollte.
 *
 * @param int                  $campaign_id Kampagne.
 * @param array<string,string> $fields      Feldname => Wert.
 * @param array<string,string> $nur_wenn    Optional Feldname => sha1 des erwarteten Altwerts.
 *                                          Felder mit abweichendem Altwert bleiben unberuehrt.
 * @return bool True, wenn geschrieben (oder nichts zu tun war).
 */
function wi_ai_texts_write_campaign_fields( $campaign_id, $fields, $nur_wenn = array() ) {
	global $wpdb;
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 || ! is_array( $fields ) || empty( $fields ) ) {
		return false;
	}
	$nur_wenn = is_array( $nur_wenn ) ? $nur_wenn : array();
	$name     = 'webinarignition_campaign_' . $campaign_id;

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
		foreach ( $fields as $field => $value ) {
			$field = (string) $field;
			if ( '' === $field ) {
				continue;
			}
			if ( isset( $nur_wenn[ $field ] ) && wi_ai_texts_field_fingerprint( $data, $field ) !== $nur_wenn[ $field ] ) {
				// Ein Mensch war schneller. Seine Fassung bleibt stehen.
				continue;
			}
			if ( null === $value ) {
				unset( $data->$field );
				continue;
			}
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
			wi_ai_texts_forget_caches( $name );
			do_action( 'updated_option', $name, $old, $data );
			// THEMA-wi-approved-texts (Tobias 2026-10-05): die hier real geschriebenen Mailtexte
			// (Erinnerungen/Nachfass) zusaetzlich als Besitz der Kampagne nachziehen. Nur die
			// angefassten Achsen; ein reiner Status-Schreibvorgang loest nichts aus.
			if ( function_exists( 'wi_approved_texts_sync_fields' ) ) {
				wi_approved_texts_sync_fields( $campaign_id, array_keys( $fields ), $data );
			}
			return true;
		}
	}
	return false;
}

/**
 * Fingerabdruck eines Kampagnen-Feldes (#A2170).
 *
 * Ein Kurzwert statt des Textes selbst: die Mail-Rumpfe sind je einige Kilobyte gross, und der
 * Auftrag liegt auf derselben Kampagne, die er beschreibt — 28 Volltexte mitzuschleppen wuerde
 * die Zeile in der Datenbank verdoppeln, ohne dass irgendjemand sie liest.
 *
 * @param object $data  Kampagnen-Objekt.
 * @param string $field Feldname.
 * @return string
 */
function wi_ai_texts_field_fingerprint( $data, $field ) {
	if ( ! is_object( $data ) || ! isset( $data->$field ) || ! is_scalar( $data->$field ) ) {
		return 'wi-fehlt';
	}
	return sha1( (string) $data->$field );
}

/**
 * Fingerabdruecke aller Mail-Felder einer Kampagne (#A2170).
 *
 * @param int $campaign_id Kampagne.
 * @return array<string,string> Feldname => sha1.
 */
function wi_ai_texts_field_fingerprints( $campaign_id ) {
	$out  = array();
	$data = wi_ai_texts_campaign_fresh( $campaign_id );
	if ( ! $data || ! class_exists( 'WI_AI_Generator' ) || ! method_exists( 'WI_AI_Generator', 'email_template_field_names' ) ) {
		return $out;
	}
	foreach ( WI_AI_Generator::get_instance()->email_template_field_names() as $field ) {
		$out[ $field ] = wi_ai_texts_field_fingerprint( $data, $field );
	}
	return $out;
}

/**
 * Zustand der Mailtexte einer Kampagne — in einem Satz beantwortbar.
 *
 * @param int $campaign_id Kampagne.
 * @return array{status:string,error:string,queued_at:int,stale:bool}
 */
function wi_ai_texts_status( $campaign_id ) {
	$leer = array(
		'status'    => '',
		'error'     => '',
		'queued_at' => 0,
		'stale'     => false,
	);
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return $leer;
	}
	$data = get_option( 'webinarignition_campaign_' . $campaign_id );
	if ( ! is_object( $data ) || empty( $data->wi_ai_texts_status ) ) {
		return $leer;
	}
	$status    = (string) $data->wi_ai_texts_status;
	$queued_at = isset( $data->wi_ai_texts_queued_at ) ? (int) $data->wi_ai_texts_queued_at : 0;
	$wartend   = in_array( $status, array( 'queued', 'running' ), true );
	return array(
		'status'    => $status,
		'error'     => isset( $data->wi_ai_texts_error ) ? (string) $data->wi_ai_texts_error : '',
		'queued_at' => $queued_at,
		// Ein Wartezustand ohne Lauf ist eine Sackgasse. Nach 15 Minuten gilt er als tot,
		// damit die KI dem Gastgeber etwas anbieten kann statt ihn weiter warten zu lassen.
		'stale'     => ( $wartend && $queued_at > 0 && ( time() - $queued_at ) > WI_AI_TEXTS_STALE_SECONDS ),
	);
}

/**
 * Ein Satz fuer den Gastgeber — nicht fuer ein Protokoll (§15).
 *
 * @param int $campaign_id Kampagne.
 * @return string Leer, wenn es nichts zu sagen gibt.
 */
function wi_ai_texts_status_sentence( $campaign_id ) {
	$stand = wi_ai_texts_status( $campaign_id );
	if ( '' === $stand['status'] ) {
		return '';
	}
	// Jeder Satz hier muss wahr bleiben, auch wenn niemand mehr hinsieht: er verspricht nichts,
	// wofuer es keinen Weg gibt, und er nennt immer den naechsten Schritt, den ein Mensch
	// wirklich gehen kann (der Reiter "Emails" in der Kampagne existiert seit jeher).
	if ( $stand['stale'] ) {
		return __( 'The emails were never finished — the run did not come back. Your registration page is ready; the campaign is using the standard emails. You can write or edit them in the campaign under Emails.', 'webinar-ignition' );
	}
	switch ( $stand['status'] ) {
		case 'queued':
		case 'running':
			return __( 'Your registration page is ready. The emails are still being written and will be on the campaign in about a minute — until then it carries the standard emails, so nothing is missing.', 'webinar-ignition' );
		case 'failed':
			return __( 'Your registration page is ready. Writing the emails did not work, twice — the campaign is using the standard emails. You can write or edit them in the campaign under Emails.', 'webinar-ignition' );
		case 'done':
			return __( 'Registration page and all emails are written.', 'webinar-ignition' );
	}
	return '';
}

/**
 * Den Auftrag ablegen und einen Lauf einplanen.
 *
 * @param int    $campaign_id    Kampagne.
 * @param array  $wizard_session Sitzung (Titel, Zielgruppe, Ziel, Sprache, `_audience_brief`).
 * @param string $webinar_type   'live'|'evergreen'.
 * @return bool True, wenn ein Lauf steht.
 */
function wi_ai_texts_queue( $campaign_id, $wizard_session, $webinar_type = 'live' ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 || ! is_array( $wizard_session ) ) {
		return false;
	}
	if ( ! in_array( $webinar_type, array( 'live', 'evergreen' ), true ) ) {
		$webinar_type = 'live';
	}

	// Nur das, was der Lauf wirklich braucht. Der Gespraechsfaden ist die Stimme des
	// Gastgebers und gehoert dazu (Sog statt Druck) — der Rest der Sitzung nicht.
	$brief = array(
		'webinar_type' => $webinar_type,
		'session'      => array(),
	);
	// O2 (Tobias 2026-09-09): style_sample reist mit, damit der E-Mail-/Folgetext-Lauf denselben
	// Ton trifft wie die Seite (die Stilprobe des Gastgebers als Ton-Vorlage).
	// _campaign_generated (Tobias 2026-09-14): die ERST erzeugten Texte (Anmeldeseite +
	// Bestaetigungsmail) reisen mit, damit die Erinnerungsmails darauf aufbauen statt die Texte
	// auseinanderfallen zu lassen. Der Hintergrundlauf haengt sie als Kontext an die Nachrichten.
	// seed (Prüfer-Fix 2026-09-17): die Saat (Quell-Inhalt der HC-Kampagne) reist mit, damit die
	// aufgeschobenen Erinnerungs-/Nachfassmails aus DERSELBEN Saat bauen wie die Seite.
	foreach ( array( 'webinar_title', 'target_audience', 'primary_goal', 'host_name', 'override_language', '_audience_brief', '_agent_dialog', 'webinar_type', 'style_sample', '_campaign_generated', 'accepted_invitation', 'seed' ) as $key ) {
		if ( isset( $wizard_session[ $key ] ) ) {
			$brief['session'][ $key ] = $wizard_session[ $key ];
		}
	}
	// Fallback (kein frischer Inhalt-Aufruf, z. B. abgesegnete Einladung): die gerade auf der
	// Kampagne stehenden Kern-Texte mitnehmen — sie sind die Texte, die ein Teilnehmer schon
	// gesehen hat. Vom Kampagnen-Objekt gelesen, damit der Lauf nie einen leeren Kontext hat.
	if ( empty( $brief['session']['_campaign_generated'] ) && function_exists( 'wi_launch_kit_campaign' ) ) {
		$wi_campaign = wi_launch_kit_campaign( $campaign_id );
		if ( $wi_campaign ) {
			$gen = array();
			foreach ( array( 'webinarURLName2', 'webinar_desc', 'cd_headline', 'cd_subheadline', 'email_signup_sbj', 'email_signup_body', 'email_signup_heading', 'email_signup_preview' ) as $wi_key ) {
				if ( isset( $wi_campaign->{$wi_key} ) && is_string( $wi_campaign->{$wi_key} ) && '' !== trim( $wi_campaign->{$wi_key} ) ) {
					$gen[ $wi_key ] = (string) $wi_campaign->{$wi_key};
				}
			}
			if ( ! empty( $gen ) ) {
				$brief['session']['_campaign_generated'] = $gen;
			}
		}
	}
	// Text Conversion Booster (was "sprachmagier"): normalise both spellings to the canonical new
	// key when copying the session into the brief, so the async generator only ever reads one name.
	if ( isset( $wizard_session['text_conversion_booster'] ) || isset( $wizard_session['sprachmagier'] ) ) {
		$brief['session']['text_conversion_booster'] = isset( $wizard_session['text_conversion_booster'] )
			? $wizard_session['text_conversion_booster']
			: $wizard_session['sprachmagier'];
	}

	// Fingerabdruck jedes Mail-Feldes, so wie es JETZT auf der Kampagne steht. Beim Schreiben
	// weiter unten wird dagegen verglichen: was sich seither geaendert hat, hat ein Mensch
	// geaendert und bleibt seins.
	$brief['fingerprints'] = wi_ai_texts_field_fingerprints( $campaign_id );

	$ok = wi_ai_texts_write_campaign_fields(
		$campaign_id,
		array(
			'wi_ai_texts_pending_json' => wp_json_encode( $brief ),
			'wi_ai_texts_status'       => 'queued',
			'wi_ai_texts_queued_at'    => time(),
			'wi_ai_texts_error'        => '',
		)
	);
	if ( ! $ok ) {
		return false;
	}

	$args = array( $campaign_id );
	if ( function_exists( 'as_enqueue_async_action' ) ) {
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( WI_AI_TEXTS_HOOK, $args, WI_AI_TEXTS_GROUP ) ) {
			return true;
		}
		as_enqueue_async_action( WI_AI_TEXTS_HOOK, $args, WI_AI_TEXTS_GROUP );
		return true;
	}
	// Ohne Action Scheduler faellt WI auf WP-Cron zurueck — dasselbe Muster wie in
	// inc/wi-notif-eg-dispatch.php. Fuenf Sekunden Vorlauf, damit der laufende Request
	// erst zu Ende kommt.
	if ( ! wp_next_scheduled( WI_AI_TEXTS_HOOK, $args ) ) {
		wp_schedule_single_event( time() + 5, WI_AI_TEXTS_HOOK, $args );
	}
	return true;
}

/**
 * Der nachgelagerte Lauf.
 *
 * @param int $campaign_id Kampagne.
 * @return void
 * @throws Exception Wenn der Lauf im Action Scheduler scheitert (damit die Zeile `failed` liest).
 */
function wi_ai_texts_run_job( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return;
	}
	$data = wi_ai_texts_campaign_fresh( $campaign_id );
	if ( ! $data ) {
		// Kampagne inzwischen geloescht. Kein Fehler, nur nichts mehr zu tun.
		return;
	}
	if ( isset( $data->wi_ai_texts_status ) && 'done' === $data->wi_ai_texts_status ) {
		// Schon geschrieben. Ein zweiter eingeplanter Lauf darf gute Texte nicht ersetzen.
		return;
	}
	if ( empty( $data->wi_ai_texts_pending_json ) ) {
		wi_ai_texts_fail( $campaign_id, __( 'The instructions for the emails are no longer on the campaign.', 'webinar-ignition' ), false );
		return;
	}

	$brief = json_decode( (string) $data->wi_ai_texts_pending_json, true );
	if ( ! is_array( $brief ) || empty( $brief['session'] ) || ! is_array( $brief['session'] ) ) {
		wi_ai_texts_fail( $campaign_id, __( 'The instructions for the emails could not be read.', 'webinar-ignition' ), false );
		return;
	}

	if ( ! class_exists( 'WI_AI_Generator' ) ) {
		wi_ai_texts_fail( $campaign_id, __( 'The AI text generator is not available on this site.', 'webinar-ignition' ), false );
		return;
	}
	if ( function_exists( 'wi_ai_resolve_credentials' ) ) {
		$creds = wi_ai_resolve_credentials();
		if ( empty( $creds['ready'] ) ) {
			wi_ai_texts_fail( $campaign_id, __( 'No AI connection is configured, so the emails could not be written.', 'webinar-ignition' ), false );
			return;
		}
	}

	wi_ai_texts_write_campaign_fields( $campaign_id, array( 'wi_ai_texts_status' => 'running' ) );

	$session      = $brief['session'];
	$webinar_type = isset( $brief['webinar_type'] ) && 'evergreen' === $brief['webinar_type'] ? 'evergreen' : 'live';

	// Kein zweiter Verbrauchs-Vorbehalt (Tobias 2026-08-26): generate_campaign_json() hat
	// beim Anlegen einmal fuer die GANZE Erzeugung reserviert. Dass sie jetzt auf zwei
	// Anfragen verteilt ist, ist eine technische Aenderung — sie darf den Gastgeber nicht
	// das Doppelte kosten. Was wirklich verbraucht wurde, zaehlt der Relay ohnehin selbst.
	$result = WI_AI_Generator::get_instance()->generate_email_texts( $session, $webinar_type );

	if ( empty( $result['ok'] ) || empty( $result['fields'] ) ) {
		$grund = ! empty( $result['error'] ) ? (string) $result['error'] : __( 'The AI did not return any email texts.', 'webinar-ignition' );
		wi_ai_texts_fail( $campaign_id, $grund, true );
		return;
	}

	$fields = $result['fields'];
	// Nur die Mail-Felder werden gegen den Fingerabdruck geprueft; die Statuszeilen darunter
	// gehoeren dem Lauf selbst und muessen immer geschrieben werden.
	$nur_wenn = ( isset( $brief['fingerprints'] ) && is_array( $brief['fingerprints'] ) ) ? $brief['fingerprints'] : array();

	$fields['wi_ai_texts_status']       = 'done';
	$fields['wi_ai_texts_error']        = '';
	$fields['wi_ai_texts_finished_at']  = time();
	// Der Auftrag hat seine Arbeit getan. Erst jetzt weg — ein Lauf, der auf der letzten
	// Zeile scheitert, kann sonst nicht wiederholt werden, ohne die Texte neu zu bezahlen.
	$fields['wi_ai_texts_pending_json'] = null;

	if ( ! wi_ai_texts_write_campaign_fields( $campaign_id, $fields, $nur_wenn ) ) {
		wi_ai_texts_fail( $campaign_id, __( 'The emails were written but could not be saved on the campaign.', 'webinar-ignition' ), true );
		return;
	}
}
add_action( WI_AI_TEXTS_HOOK, 'wi_ai_texts_run_job', 10, 1 );

/**
 * Fehlschlag festhalten — als Satz, den ein Gastgeber lesen kann.
 *
 * Der Auftrag bleibt absichtlich liegen: nur so kann derselbe Lauf spaeter wiederholt werden,
 * ohne den Gastgeber noch einmal nach Titel, Zielgruppe und Ziel zu fragen.
 *
 * @param int    $campaign_id Kampagne.
 * @param string $satz        Meldung fuer den Gastgeber.
 * @param bool   $werfen      True = Ausnahme werfen, wenn wir im Action Scheduler stehen.
 * @return void
 * @throws Exception Wenn $werfen und der Lauf im Action Scheduler laeuft.
 */
function wi_ai_texts_fail( $campaign_id, $satz, $werfen = false ) {
	// EIN zweiter Versuch, drei Minuten spaeter — nicht mehr.
	//
	// Der haeufigste Fehlschlag ist ein Schluckauf beim Anbieter, und den kostet ein zweiter
	// Anlauf drei Minuten und sonst nichts. Warum genau einer: eine Kette von Versuchen
	// kostet bei einem ECHTEN Fehler (falscher Schluessel, Guthaben leer) jedes Mal einen
	// bezahlten Modellaufruf und schreibt trotzdem nichts. Nach dem zweiten Fehlschlag steht
	// der Zustand ehrlich auf `failed`, statt weiter Geld gegen eine Wand zu werfen.
	$data      = wi_ai_texts_campaign_fresh( $campaign_id );
	$versuche  = ( $data && isset( $data->wi_ai_texts_tries ) ) ? (int) $data->wi_ai_texts_tries : 0;
	$versuche++;
	$nochmal   = ( $versuche < 2 && ! empty( $data->wi_ai_texts_pending_json ) );

	wi_ai_texts_write_campaign_fields(
		$campaign_id,
		array(
			'wi_ai_texts_status' => $nochmal ? 'queued' : 'failed',
			'wi_ai_texts_error'  => (string) $satz,
			'wi_ai_texts_tries'  => $versuche,
		)
	);

	if ( $nochmal ) {
		$args = array( absint( $campaign_id ) );
		if ( function_exists( 'as_schedule_single_action' ) ) {
			if ( ! ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( WI_AI_TEXTS_HOOK, $args, WI_AI_TEXTS_GROUP ) ) ) {
				as_schedule_single_action( time() + 180, WI_AI_TEXTS_HOOK, $args, WI_AI_TEXTS_GROUP );
			}
		} elseif ( ! wp_next_scheduled( WI_AI_TEXTS_HOOK, $args ) ) {
			wp_schedule_single_event( time() + 180, WI_AI_TEXTS_HOOK, $args );
		}
	}
	// Der Action Scheduler fuehrt eine Zeile nur dann als `failed`, wenn der Lauf mit einer
	// Ausnahme endet. Ohne sie staende dort `complete` fuer einen Lauf, der nichts geliefert
	// hat. Bei WP-Cron gibt es diesen Weg nicht — dort risse eine Ausnahme den ganzen
	// Durchlauf mit und andere faellige Aufgaben blieben liegen.
	if ( $werfen && did_action( 'action_scheduler_before_execute' ) ) {
		throw new Exception( esc_html( (string) $satz ) );
	}
}

/**
 * Denselben Auftrag noch einmal einplanen — aus dem, was schon auf der Kampagne liegt.
 *
 * @param int $campaign_id Kampagne.
 * @return bool
 */
function wi_ai_texts_queue_again( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	$data        = wi_ai_texts_campaign_fresh( $campaign_id );
	if ( ! $data || empty( $data->wi_ai_texts_pending_json ) ) {
		return false;
	}
	$brief = json_decode( (string) $data->wi_ai_texts_pending_json, true );
	if ( ! is_array( $brief ) || empty( $brief['session'] ) || ! is_array( $brief['session'] ) ) {
		return false;
	}
	$type = isset( $brief['webinar_type'] ) ? (string) $brief['webinar_type'] : 'live';
	// Ein ausdruecklich angestossener Anlauf faengt bei null an — sonst waere er nach zwei
	// alten Fehlschlaegen schon verbraucht, bevor er begonnen hat.
	wi_ai_texts_write_campaign_fields( $campaign_id, array( 'wi_ai_texts_tries' => 0 ) );
	return wi_ai_texts_queue( $campaign_id, $brief['session'], $type );
}
