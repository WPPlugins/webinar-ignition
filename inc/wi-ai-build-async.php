<?php
/**
 * Action-Scheduler-Long-Job fuer die KI-Text-Generierung des Webinar-Agenten (#A-async, 2026-09-06).
 *
 * WARUM ES DAS GIBT
 *
 * Gemessen am 2026-09-06: ein identischer KI-Evergreen-Voll-Build (neue Anmeldeseite,
 * Danke-Seite, alle Erinnerungsmails) brach auf Byethost/Apache (PHP max_execution_time=60s)
 * 2/2 nach ~5 Minuten ab — "E-Mails und Anmeldeseiten werden erstellt…", dann
 * `[WI Agent] error Something went wrong.`. Die Wurzel: `create_webinar_via_ai()` rief
 * `WI_AI_Generator::generate_campaign_json()` in EINER synchronen PHP-Anfrage, und dieser eine
 * Aufruf macht MEHRERE LLM-Roundtrips hintereinander (gemessen bis 338,8 s — weit ueber jedem
 * Shared-/Free-Host-Budget). Auf Cloudways-Staging (gesunder Host) gelingt derselbe Build.
 *
 * DIE LÖSUNG
 *
 * Die mehrteilige Generierung laeuft als Action-Scheduler-Long-Job. `generate_campaign_json()`
 * ist dafuer in einen Phasenlauf zerlegt worden (WI_AI_Generator::generate_campaign_json_phased(),
 * inc/wi-ai-genrator/wi-ai-generator.php): jede Phase macht hoechstens EINEN LLM-Umlauf
 * (webinar_content, web_research, landing_page) und sonst nur lokale/Netz-Arbeit. Dieser Long-Job
 * hier ruft genau EINE Phase pro Request (AS-Aktion ODER Selbst-Antrieb einer Poll-Anfrage),
 * persistiert den Zwischenstand nach jedem Schritt in einer WP-Option und kann so auf jedem Host
 * durchlaufen, der einzelne Requests von 20–60 s ueberlebt.
 *
 * DER ABLAUF
 *
 * 1. Der Build-Request (wi_apply_plan mit wi_create_webinar-Schritt) legt den Auftrag mit
 *    `wi_ai_build_start()` ab (Zustand in WP-Option, AS-Aktion eingeplant) und antwortet dem
 *    Client mit `code: "build_pending"` + `data.build_key`.
 * 2. Der Client pollt denselben Apply-Request mit der build_key. Jeder Poll ruft
 *    `wi_ai_build_ensure()`, das — wenn nichts anderes gerade laeuft — EINE Phase inline
 *    ausfuehrt (Selbst-Antrieb fuer Hosts ohne wp-cron/Traffic/Loopback). So kommt der Build
 *    auch auf Byethost durch, ohne Besucher-Verkehr.
 * 3. Auf Hosts mit funktionierendem wp-cron/AS laeuft dieselbe Arbeit im Hintergrund: der
 *    AS-Hook `wi_ai_build_job` ruft eine Phase und plant die naechste. Ein Lock (Transient)
 *    sorgt dafuer, dass nie zwei Treiber dieselbe Phase gleichzeitig bezahlen.
 * 4. Ist die letzte Phase fertig, liegt das komplette generierte Template im Zustand; der
 *    naechste Apply-Request baut daraus die Kampagne — genau wie vorher aus dem synchronen
 *    Aufruf. Der Client-Vertrag (Text-Freigabe-Karte) bleibt unveraendert.
 *
 * FEHLER- UND WIEDERHOLUNGSVERHALTEN
 *
 * - Jede Phase ist idempotent: sie persistiert NACH ihrem LLM-Umlauf. Stirbt ein Request
 *   mitten im Umlauf (60-s-Host), bleibt die Phase ungetan und der naechste Treiber wiederholt
 *   genau sie — nie werden fertige Texte neu bezahlt, nie entsteht ein "drei identische
 *   Webinare" (dieser Lauf erzeugt nur Texte; die Kampagne entsteht erst im Request des
 *   Gastgebers, hinter den vorhandenen Dedupe-Wächtern).
 * - Scheitert das Persistieren des Zwischenstands, gilt die Phase NICHT als erledigt: der Job
 *   endet sichtbar mit einer ehrlichen Absage, statt dieselbe Phase endlos erneut zu bezahlen
 *   oder nach 45 min einen frischen Job (inkl. erneuter 5000-Einheiten-Reservierung) aufzusetzen.
 * - Ein echter LLM-Fehler markiert den Job ehrlich als `failed`; der naechste Build startet
 *   mit frischem Key. Ein hängender Job (45 min ohne Fortschritt) gilt als tot und wird bei
 *   der naechsten Poll ersetzt.
 * - Ohne Action Scheduler oder bei `wi_agent_use_async_build = false` faellt
 *   `create_webinar_via_ai()` auf den bisherigen synchronen Pfad zurueck (Fallback).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Gruppe im Action Scheduler — dieselbe wie beim Einladungs-Kit und den Mailtexten. */
const WI_AI_BUILD_GROUP = 'webinar-ignition-agent';

/** Hakenname der Phasen-Aktion. */
const WI_AI_BUILD_HOOK = 'wi_ai_build_job';

/** Praefix der Zustands-Option: `wi_ai_build_state_<build_key>`. */
const WI_AI_BUILD_OPT_PREFIX = 'wi_ai_build_state_';

/** Lock-Frist: deckt eine Phase inkl. LLM (~60 s) plus Puffer. */
const WI_AI_BUILD_LOCK_SECONDS = 90;

/** Abstand, in dem der AS-Hook die naechste Phase einplant. */
const WI_AI_BUILD_RESCHEDULE_SECONDS = 15;

/**
 * Ab wann ein laufender Job als tot gilt (Client hat aufgehoert zu pollen, kein wp-cron).
 *
 * Grosszuegig: ein echter Build dauert mit Polls 2–3 Minuten. Nach 45 Minuten ohne Fortschritt
 * ist nichts mehr zu erwarten — die naechste Poll ersetzt den Job statt ewig zu warten.
 */
const WI_AI_BUILD_STALE_SECONDS = 45 * 60;

/**
 * Frist, in der ein Build nach einem nicht speicherbaren Zustand NICHT weiterrechnet.
 *
 * Scheitert das Persistieren des Zwischenstands, ist der Phasenlauf verloren. Ohne diese Sperre
 * wuerde der naechste Poll dieselbe Phase erneut starten (doppelte LLM-Kosten) und
 * `wi_ai_build_ensure()` nach WI_AI_BUILD_STALE_SECONDS sogar einen frischen Job inkl. erneuter
 * 5000-Einheiten-Reservierung anlegen. Der Transient traegt die Absage, damit die Options-Zeile
 * selbst nicht gebraucht wird (sie liess sich ja gerade nicht schreiben).
 */
const WI_AI_BUILD_SAVEFAIL_SECONDS = 45 * 60;

/**
 * Ist der async Build-Pfad aktiv?
 *
 * Drei Bedingungen, alle muessen stehen: der Filter ist an (Default on), der Aufrufer hat
 * sich ueber WI_Capability_Kernel::set_async_build(true) ausdruecklich angemeldet (nur die
 * eigene Agent-Oberflaeche — MCP und Fremd-Clients bleiben synchron, damit dort nichts
 * schlechter wird), und Action Scheduler ist verfuegbar.
 *
 * @return bool
 */
function wi_ai_build_enabled() {
	if ( ! (bool) apply_filters( 'wi_agent_use_async_build', true ) ) {
		return false;
	}
	if ( ! class_exists( 'WI_Capability_Kernel' ) || ! method_exists( 'WI_Capability_Kernel', 'async_build_armed' ) || ! WI_Capability_Kernel::async_build_armed() ) {
		return false;
	}
	if ( ! class_exists( 'WI_AI_Generator' ) || ! method_exists( 'WI_AI_Generator', 'generate_campaign_json_phased' ) ) {
		return false;
	}
	if ( ! function_exists( 'as_schedule_single_action' ) ) {
		return false;
	}
	return true;
}

/**
 * Neuer, eindeutiger Build-Key (hex — uebersteht sanitize_key auf dem REST-Weg).
 *
 * @return string
 */
function wi_ai_build_new_key() {
	return 'b' . dechex( time() ) . '-' . substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 12 );
}

/**
 * Optionsname fuer einen Build-Key.
 *
 * @param string $key Build-Key.
 * @return string
 */
function wi_ai_build_state_option( $key ) {
	return WI_AI_BUILD_OPT_PREFIX . sanitize_key( (string) $key );
}

/**
 * Zustand eines Builds laden.
 *
 * @param string $key Build-Key.
 * @return array|null
 */
function wi_ai_build_load( $key ) {
	$key = sanitize_key( (string) $key );
	if ( '' === $key ) {
		return null;
	}
	$data = get_option( wi_ai_build_state_option( $key ), null );
	return is_array( $data ) ? $data : null;
}

/**
 * Macht einen Build-Zustand UTF-8-sicher, bevor er in der Options-Tabelle landet.
 *
 * WARUM
 *
 * Der Phasenlauf haelt seinen Zwischenstand in einer WP-Option. Die harvest-Phase sammelt
 * dabei alles, was auf der Installation des Gastgebers veroeffentlicht ist — auch
 * versehentlich eingebettete Medien. Gemessen am 2026-09-11 auf dem IIS-/Microsoft-Host:
 * eine Seite der QA-Installation lieferte ein MP4 (Header `ftypmp42…`) als Inhalt, der
 * Zustand wuchs von 5.286 auf 25.977 Byte, und `update_option()` schlug fehl
 * ("Processing the value for the following field failed: option_value … contains invalid
 * data"). Folge: KEINE Phase wurde mehr gespeichert, der Build blieb dauerhaft auf
 * `build_pending` — auf jedem Host mit utf8mb4-Options-Tabelle, also ueberall.
 *
 * WAS ES TUT
 *
 * Ungueltige Byte-Folgen werden verworfen, Steuerzeichen inklusive NUL entfernt. Gueltiger Text
 * bleibt unveraendert; nur was in einer Textspalte ohnehin nicht speicherbar ist, faellt weg.
 * So kann kein geholter Inhalt die Persistenz blockieren.
 *
 * WIE (konverterfrei, nie fatal)
 *
 * Der frueher einzige Retter war `iconv()`. Auf einem PHP ohne iconv (kommt z. B. auf Windows-
 * PHP vor) ist der Aufruf ein fataler `Error`, den das `@` NICHT faengt — der Build starb dann
 * schon beim Speichern. Deshalb wird jeder Konverter jetzt erst mit `function_exists` geprueft
 * und sein Ergebnis auf Gueltigkeit getestet; erst danach kommt der naechste. Am Ende steht ein
 * reiner PHP-Byte-Scrub, der gar keinen Konverter braucht.
 *
 * @param mixed $value Zustand (Array/Skalar).
 * @return mixed
 */
function wi_ai_build_state_utf8( $value ) {
	if ( is_string( $value ) ) {
		$clean = wi_ai_build_scrub_utf8_string( $value );
		$clean = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $clean );
		return is_string( $clean ) ? $clean : '';
	}
	if ( is_array( $value ) ) {
		foreach ( $value as $wi_k => $wi_v ) {
			$value[ $wi_k ] = wi_ai_build_state_utf8( $wi_v );
		}
	}
	return $value;
}

/**
 * Einen einzelnen String UTF-8-sicher machen — Kette ohne fatale Aufrufe.
 *
 * @param string $value Roh-String (ggf. ungueltige Bytes).
 * @return string Gueltiger UTF-8-String (oder '').
 */
function wi_ai_build_scrub_utf8_string( $value ) {
	$value = (string) $value;
	if ( '' === $value || preg_match( '//u', $value ) ) {
		return $value;
	}

	// 1) iconv — nur mit Guard. Fehlt die Funktion, waere der Aufruf ein fataler Error.
	if ( function_exists( 'iconv' ) ) {
		$try = @iconv( 'UTF-8', 'UTF-8//IGNORE', $value ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- iconv warnt auf manchen Hosts laut; das Ergebnis wird geprueft.
		if ( is_string( $try ) && ( '' === $try || preg_match( '//u', $try ) ) ) {
			return $try;
		}
	}

	// 2) mbstring — 'UTF-8' -> 'UTF-8' verwirft ungueltige Sequenzen.
	if ( function_exists( 'mb_convert_encoding' ) ) {
		$has_subst  = function_exists( 'mb_substitute_character' );
		$prev_subst = $has_subst ? mb_substitute_character() : null;
		if ( $has_subst ) {
			@mb_substitute_character( 'none' ); // Ungueltiges verwerfen statt '?'.
		}
		try {
			$try = @mb_convert_encoding( $value, 'UTF-8', 'UTF-8' );
		} finally {
			// Globalen mbstring-Zustand wiederherstellen — sonst wirkt 'none' auf jedes spaetere
			// mb_convert_encoding im selben Request. Nur zuruecksetzen, wenn der Vorwert brauchbar
			// ist (mb_substitute_character() liefert int|string, im Fehlerfall false).
			if ( $has_subst && ( is_int( $prev_subst ) || ( is_string( $prev_subst ) && '' !== $prev_subst ) ) ) {
				@mb_substitute_character( $prev_subst );
			}
		}
		if ( is_string( $try ) && ( '' === $try || preg_match( '//u', $try ) ) ) {
			return $try;
		}
	}

	// 3) Byte-Scrub per PHP — braucht gar keinen Konverter und ist garantiert gueltig. Er geht
	//    Byte fuer Byte: gueltige Sequenzen (auch Umlaute und Emoji) bleiben unveraendert,
	//    Steuerbytes, nie gueltige Leitbytes (0x80–0xC1, 0xF5–0xFF), abgeschnittene Sequenzen
	//    sowie Overlong-/Surrogat-/Bereichsfehler fallen weg.
	$try = wi_ai_build_scrub_utf8_bytes( $value );
	if ( '' === $try || preg_match( '//u', $try ) ) {
		return $try;
	}

	// 4) WordPress-Bordmittel als letzte Instanz (seit WP 6.9 ersetzt, nicht entfernt).
	if ( function_exists( 'wp_check_invalid_utf8' ) ) {
		$try = wp_check_invalid_utf8( $value, true );
		if ( is_string( $try ) && ( '' === $try || preg_match( '//u', $try ) ) ) {
			return $try;
		}
	}

	return '';
}

/**
 * Roher Byte-Scrub: garantiert gueltiges UTF-8 ohne iconv/mbstring.
 *
 * @param string $value Roh-Bytes.
 * @return string Gueltiges UTF-8.
 */
function wi_ai_build_scrub_utf8_bytes( $value ) {
	$value = (string) $value;
	$out   = '';
	$len   = strlen( $value );
	$i     = 0;

	while ( $i < $len ) {
		$c = ord( $value[ $i ] );

		if ( $c < 0x80 ) {
			// Steuerzeichen ausser TAB (0x09), LF (0x0A) und CR (0x0D) fallen weg.
			if ( $c >= 0x20 || 0x09 === $c || 0x0A === $c || 0x0D === $c ) {
				$out .= $value[ $i ];
			}
			$i++;
			continue;
		}

		if ( $c >= 0xC2 && $c <= 0xDF ) {
			$need = 1;
		} elseif ( $c >= 0xE0 && $c <= 0xEF ) {
			$need = 2;
		} elseif ( $c >= 0xF0 && $c <= 0xF4 ) {
			$need = 3;
		} else {
			// 0x80–0xC1 und 0xF5–0xFF sind nie ein gueltiger Start.
			$i++;
			continue;
		}

		if ( $i + $need >= $len ) {
			// Abgeschnittene Sequenz am Ende: NUR das ungueltige Leitbyte verwerfen, nicht den
			// gesamten Rest. Sonst gingen gueltige, eigenstaendige Bytes dahinter verloren
			// (z. B. F0 C2 A9 -> frueher leer, jetzt korrekt "©"). $i++ sichert den Fortschritt,
			// also keine Endlosschleife.
			$i++;
			continue;
		}

		$ok = true;
		for ( $j = 1; $j <= $need; $j++ ) {
			$cc = ord( $value[ $i + $j ] );
			if ( $cc < 0x80 || $cc > 0xBF ) {
				$ok = false;
				break;
			}
		}
		if ( ! $ok ) {
			$i++;
			continue;
		}

		$cp = ( 1 === $need )
			? ( ( $c & 0x1F ) << 6 ) | ( ord( $value[ $i + 1 ] ) & 0x3F )
			: ( ( ( $c & 0x0F ) << 12 ) | ( ( ord( $value[ $i + 1 ] ) & 0x3F ) << 6 ) | ( ord( $value[ $i + 2 ] ) & 0x3F ) );
		if ( 3 === $need ) {
			$cp = ( ( $c & 0x07 ) << 18 ) | ( ( ord( $value[ $i + 1 ] ) & 0x3F ) << 12 ) | ( ( ord( $value[ $i + 2 ] ) & 0x3F ) << 6 ) | ( ord( $value[ $i + 3 ] ) & 0x3F );
		}

		$overlong  = ( 1 === $need && $cp < 0x80 ) || ( 2 === $need && $cp < 0x800 ) || ( 3 === $need && $cp < 0x10000 );
		$out_range = ( 3 === $need && $cp > 0x10FFFF ) || ( $cp >= 0xD800 && $cp <= 0xDFFF );
		if ( $overlong || $out_range ) {
			$i++;
			continue;
		}

		$out .= substr( $value, $i, $need + 1 );
		$i   += $need + 1;
	}

	return $out;
}

/**
 * Zustand eines Builds persistieren.
 *
 * @param string $key   Build-Key.
 * @param array  $state Zustand.
 * @return bool
 */
function wi_ai_build_save( $key, $state ) {
	$key = sanitize_key( (string) $key );
	if ( '' === $key || ! is_array( $state ) ) {
		return false;
	}
	$state['updated_at'] = time();
	$state               = wi_ai_build_state_utf8( $state );
	$option              = wi_ai_build_state_option( $key );

	if ( update_option( $option, $state, false ) ) {
		return true;
	}

	// update_option() meldet auch dann false, wenn der Wert UNVERAENDERT ist — das ist kein
	// Speicherfehler. Erst der Ruecklese-Vergleich unterscheidet "nichts zu speichern" von
	// "nicht gespeichert"; ohne ihn gilt ein unveraenderter Zustand faelschlich als kaputt.
	$stored = get_option( $option, null );
	if ( is_array( $stored ) && $stored === $state ) {
		return true;
	}
	return false;
}

/**
 * Transient-Name der Speicher-Absage eines Builds.
 *
 * @param string $key Build-Key.
 * @return string
 */
function wi_ai_build_savefail_key( $key ) {
	return 'wi_ai_build_savefail_' . sanitize_key( (string) $key );
}

/**
 * Ehrliche Meldung, wenn der Zustand nicht gespeichert werden konnte.
 *
 * @return string
 */
function wi_ai_build_save_error_message() {
	return __( 'The generated text could not be saved. Please start the generation again.', 'webinar-ignition' );
}

/**
 * Zustand eines Builds verwerfen.
 *
 * @param string $key Build-Key.
 */
function wi_ai_build_delete( $key ) {
	$key = sanitize_key( (string) $key );
	if ( '' !== $key ) {
		delete_option( wi_ai_build_state_option( $key ) );
		delete_transient( wi_ai_build_savefail_key( $key ) );
	}
}

/**
 * Transient-Lock eines Builds.
 *
 * @param string $key Build-Key.
 * @return string
 */
function wi_ai_build_lock_key( $key ) {
	return 'wi_ai_build_lock_' . sanitize_key( (string) $key );
}

/**
 * Lock nehmen. Lock-Token bei Erfolg, sonst false.
 *
 * Das Lock traegt den Fortschrittsstempel (updated_at des Zustands), unter dem es genommen
 * wurde. Hat der Zustand seither eine Phase abgeschlossen (updated_at groesser), war der
 * Halter fertig und hat nur nicht freigegeben (Fatal zwischen Speichern und Freigabe): dann
 * wird uebernommen. So blockiert ein verwaistes Lock den Selbst-Antrieb nicht mehr — eine
 * noch laufende LLM-Phase wird dabei nie doppelt bezahlt, weil ohne Fortschritt das Lock
 * bis zum TTL (WI_AI_BUILD_LOCK_SECONDS) stehen bleibt.
 *
 * @param string     $key   Build-Key.
 * @param array|null $state Aktueller Zustand (fuer den Fortschrittsstempel).
 * @return string|false
 */
function wi_ai_build_lock_acquire( $key, $state = null ) {
	$lk       = wi_ai_build_lock_key( $key );
	$held     = get_transient( $lk );
	$state_ts = ( is_array( $state ) && isset( $state['updated_at'] ) ) ? (int) $state['updated_at'] : 0;
	if ( false !== $held ) {
		$held_ts  = ( is_array( $held ) && isset( $held['ts'] ) ) ? (int) $held['ts'] : 0;
		$progress = ( is_array( $held ) && isset( $held['progress'] ) ) ? (int) $held['progress'] : 0;
		$stale    = $held_ts > 0 && ( time() - $held_ts ) >= WI_AI_BUILD_LOCK_SECONDS;
		// Fortschritts-Uebernahme nur fuer Locks im neuen Format (mit Stempel). Ein Alt-Lock
		// (Wert 1) bleibt bis zum TTL stehen, damit kein laufender Treiber doppelt startet.
		if ( ! $stale && is_array( $held ) && $state_ts > $progress ) {
			// Fortschritt seit dem Lock (siehe Funktionskopf) — Uebernahme ist gefahrlos.
			$stale = true;
		}
		if ( ! $stale ) {
			return false;
		}
	}
	$token = function_exists( 'wp_generate_password' ) ? wp_generate_password( 12, false ) : uniqid( 'w', true );
	set_transient(
		$lk,
		array(
			'ts'       => time(),
			'progress' => $state_ts,
			'token'    => $token,
		),
		WI_AI_BUILD_LOCK_SECONDS
	);
	return $token;
}

/**
 * Lock freigeben — nur das eigene.
 *
 * @param string      $key   Build-Key.
 * @param string|null $token Token aus wi_ai_build_lock_acquire(), sonst wird blind geloescht.
 */
function wi_ai_build_lock_release( $key, $token = null ) {
	$lk = wi_ai_build_lock_key( $key );
	if ( null !== $token ) {
		$held = get_transient( $lk );
		if ( is_array( $held ) && isset( $held['token'] ) && (string) $held['token'] !== (string) $token ) {
			// Ein anderer Treiber hat uebernommen — dessen Lock nicht loeschen.
			return;
		}
	}
	delete_transient( $lk );
}

/**
 * Einen Lauf einplanen (AS mit WP-Cron-Fallback).
 *
 * @param string              $hook      Hook.
 * @param array<string,mixed> $args      Args.
 * @param int                 $when      Unix-Zeitstempel.
 * @param bool                $allow_self True, wenn der Aufruf AUS einer gerade laufenden
 *                                        AS-Aktion desselben Jobs kommt (run_job). Dann darf die
 *                                        laufende Aktion selbst den Plan der naechsten nicht
 *                                        blockieren — gemessen am 2026-09-07: as_has_scheduled_action()
 *                                        zaehlt die in-progress-Aktion mit, dadurch plante run_job
 *                                        NIE eine Folge-Aktion, jeder Build blieb nach der ersten
 *                                        Phase (harvest) stehen. Nur run_job nutzt das.
 * @return void
 */
function wi_ai_build_schedule( $hook, $args, $when, $allow_self = false ) {
	$when = max( time() + 2, (int) $when );
	if ( function_exists( 'as_schedule_single_action' ) ) {
		if ( ! $allow_self && function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, $args, WI_AI_BUILD_GROUP ) ) {
			return;
		}
		as_schedule_single_action( $when, $hook, $args, WI_AI_BUILD_GROUP );
		return;
	}
	if ( ! wp_next_scheduled( $hook, $args ) ) {
		wp_schedule_single_event( $when, $hook, $args );
	}
}

/**
 * Auftrag ablegen und die erste Phase einplanen.
 *
 * @param array $brief Brief: wizard_session, webinar_type, params (content_from_urls,
 *                     images_from_urls, website_url, social_urls, attached_images, attached_text).
 * @return array{status:string,key:string,error?:string}
 */
function wi_ai_build_start( $brief ) {
	$key     = wi_ai_build_new_key();
	$session = ( is_array( $brief ) && isset( $brief['wizard_session'] ) && is_array( $brief['wizard_session'] ) ) ? $brief['wizard_session'] : array();
	$type    = ( is_array( $brief ) && isset( $brief['webinar_type'] ) && 'evergreen' === $brief['webinar_type'] ) ? 'evergreen' : 'live';
	$params  = ( is_array( $brief ) && isset( $brief['params'] ) && is_array( $brief['params'] ) ) ? $brief['params'] : array();

	$state = array(
		'key'        => $key,
		'status'     => 'pending',
		'brief'      => array(
			'wizard_session' => $session,
			'webinar_type'   => $type,
			'params'         => $params,
		),
		// Zwischenstand des Phasenlaufs — siehe WI_AI_Generator::generate_campaign_json_phased().
		'ctx'        => array(
			'phase'                  => 'harvest',
			'params'                 => $params,
			'harvested_sources'      => array(),
			'images_from_urls'       => array(),
			'attached_files_context' => '',
			'ai_content'             => null,
			'detected_language'      => 'en',
			'selected_source_ids'    => array(),
			'harvested_context'      => '',
			'research_needed'        => false,
			'host_video'             => null,
			'lp_content'             => null,
			'images'                 => array(),
		),
		'error'      => '',
		'result'     => null,
		'tries'      => 0,
		'queued_at'  => time(),
		'updated_at' => time(),
	);

	if ( ! wi_ai_build_save( $key, $state ) ) {
		return array( 'status' => 'error', 'key' => $key, 'error' => __( 'Could not start the text generation job.', 'webinar-ignition' ) );
	}

	// Inclusive tokens: EINMAL fuer die ganze Erzeugung reservieren — genau wie der synchrone
	// Aufruf in generate_campaign_json() es am Anfang tut. Kein zweiter Vorbehalt auf den
	// Phasen (sonst kostete der Bau das Mehrfache, vgl. die Regel in wi-ai-texts-async.php).
	if ( function_exists( 'wi_inclusive_tokens_can_spend' ) && function_exists( 'wi_inclusive_tokens_spend' ) ) {
		$wi_estimate_units = (int) apply_filters( 'wi_inclusive_tokens_generate_estimate', 5000 );
		if ( ! wi_inclusive_tokens_can_spend( $wi_estimate_units ) ) {
			wi_ai_build_delete( $key );
			return array(
				'status' => 'failed',
				'key'    => $key,
				'error'  => function_exists( 'wi_inclusive_tokens_soft_stop_message' )
					? wi_inclusive_tokens_soft_stop_message()
					: __( 'Your inclusive AI allowance is used up. Add your own provider API key (BYOK) to keep generating.', 'webinar-ignition' ),
			);
		}
		wi_inclusive_tokens_spend( $wi_estimate_units );
	}

	wi_ai_build_schedule( WI_AI_BUILD_HOOK, array( $key ), time() + 2 );

	return array( 'status' => 'pending', 'key' => $key );
}

/**
 * GENAU EINE Phase ausfuehren und den Zustand persistieren.
 *
 * Idempotent: Die Phase wird erst NACH ihrem LLM-Umlauf gespeichert. Stirbt der Request
 * mitten im Umlauf, wiederholt der naechste Treiber genau diese Phase — fertige Texte werden
 * nie neu bezahlt. Das Transient-Lock verhindert, dass zwei Treiber (AS-Hintergrund und
 * Poll-Selbst-Antrieb) dieselbe Phase gleichzeitig ausfuehren.
 *
 * @param string $key Build-Key.
 * @return array{status:string,key:string,result?:array,error?:string}
 */
function wi_ai_build_step( $key ) {
	$key   = sanitize_key( (string) $key );
	$state = wi_ai_build_load( $key );
	if ( null === $state ) {
		return array( 'status' => 'gone', 'key' => $key );
	}
	if ( 'done' === $state['status'] ) {
		return array( 'status' => 'done', 'key' => $key, 'result' => $state['result'] );
	}
	if ( 'failed' === $state['status'] ) {
		return array( 'status' => 'failed', 'key' => $key, 'error' => isset( $state['error'] ) ? (string) $state['error'] : '' );
	}
	// Eine fruehere Phase liess sich nicht speichern. Dann wird hier NICHT erneut gerechnet:
	// sonst kostete derselbe Build denselben LLM-Umlauf mehrfach, ohne je voranzukommen.
	if ( get_transient( wi_ai_build_savefail_key( $key ) ) ) {
		return array( 'status' => 'failed', 'key' => $key, 'error' => wi_ai_build_save_error_message() );
	}

	$lock_token = wi_ai_build_lock_acquire( $key, $state );
	if ( ! $lock_token ) {
		// Ein anderer Treiber (AS-Hintergrund, fruehere Poll) ist gerade auf dieser Phase.
		return array( 'status' => 'pending', 'key' => $key );
	}

	$session = ( isset( $state['brief']['wizard_session'] ) && is_array( $state['brief']['wizard_session'] ) ) ? $state['brief']['wizard_session'] : array();
	$type    = ( isset( $state['brief']['webinar_type'] ) && 'evergreen' === $state['brief']['webinar_type'] ) ? 'evergreen' : 'live';
	$ctx     = ( isset( $state['ctx'] ) && is_array( $state['ctx'] ) ) ? $state['ctx'] : array();
	$error   = '';

	try {
		$generator = WI_AI_Generator::get_instance();
		$wi_phase  = $generator->generate_campaign_json_phased( $session, $type, $ctx );

		// Die Phase mutiert die Sitzung per Referenz (Sprache, Zielgruppen-Bild) — zurueckschreiben.
		$state['brief']['wizard_session'] = $session;
		$state['ctx']                     = $ctx;

		if ( 'done' === $wi_phase['status'] && ! empty( $wi_phase['template'] ) && is_array( $wi_phase['template'] ) ) {
			$state['status'] = 'done';
			$state['result'] = array(
				'ok'             => true,
				'template'       => $wi_phase['template'],
				'language'       => isset( $ctx['detected_language'] ) ? (string) $ctx['detected_language'] : 'en',
				'audience_brief' => isset( $session['_audience_brief'] ) ? $session['_audience_brief'] : null,
			);
			// #Saat (Prüfer-Fix 2026-09-17): der Kernel zieht aus dem Result nur audience_brief
			// + language zurueck — die ABGELEITETE Webinar-Identitaet (Titel/Zielgruppe/Ziel)
			// blieb im Async-Weg leer, obwohl die Saat sie in der Sitzung abgelegt hat. Sie
			// reist jetzt mit, damit texts_preview_from_template_with_seed sie im Async-Weg
			// genauso zeigt wie im Sync-Weg. Nur bei gesetzter Saat: ohne Saat bleibt das
			// Result byte-identisch zu vorher (Regression ausgeschlossen).
			if ( ! empty( $session['seed'] ) ) {
				$state['result']['seed'] = (string) $session['seed'];
				foreach ( array( 'webinar_title', 'target_audience', 'primary_goal' ) as $wi_meta_key ) {
					if ( isset( $session[ $wi_meta_key ] ) && '' !== trim( (string) $session[ $wi_meta_key ] ) ) {
						$state['result'][ $wi_meta_key ] = (string) $session[ $wi_meta_key ];
					}
				}
			}
			$state['error'] = '';
		} elseif ( 'error' === $wi_phase['status'] ) {
			$state['status'] = 'failed';
			$state['error']  = isset( $wi_phase['error'] ) ? (string) $wi_phase['error'] : __( 'Text generation failed.', 'webinar-ignition' );
			$state['tries']  = (int) $state['tries'] + 1;
		} else {
			$state['status'] = 'pending';
			$state['phase']  = isset( $ctx['phase'] ) ? (string) $ctx['phase'] : $state['phase'];
		}
	} catch ( \Throwable $e ) {
		$state['status'] = 'failed';
		$state['error']  = __( 'Text generation failed.', 'webinar-ignition' );
		$state['tries']  = (int) $state['tries'] + 1;
		// Technischer Grund ins Protokoll, nie zum Gastgeber.
		if ( function_exists( 'error_log' ) ) {
			error_log( sprintf( '[WI ai-build-async] %s failed: %s @ %s:%d', $key, $e->getMessage(), basename( (string) $e->getFile() ), (int) $e->getLine() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	$saved = wi_ai_build_save( $key, $state );
	wi_ai_build_lock_release( $key, $lock_token );

	if ( ! $saved ) {
		// Der Zwischenstand liegt NICHT in der Options-Tabelle. Die Phase darf deshalb nicht als
		// erledigt gelten: der naechste Poll wuerde sonst GENAU DIESE Phase erneut starten (der
		// LLM-Umlauf waere doppelt bezahlt) und `wi_ai_build_ensure()` nach 45 min ohne
		// Fortschritt sogar einen frischen Job inkl. erneuter 5000-Einheiten-Reservierung anlegen.
		// Absage ehrlich und dauerhaft (Transient), damit kein stiller Doppel-Lauf entsteht.
		set_transient( wi_ai_build_savefail_key( $key ), time(), WI_AI_BUILD_SAVEFAIL_SECONDS );
		if ( function_exists( 'error_log' ) ) {
			error_log( sprintf( '[WI ai-build-async] %s state not persisted (phase %s) — build stopped to avoid a duplicate LLM run.', $key, isset( $state['phase'] ) ? (string) $state['phase'] : '?' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
		return array( 'status' => 'failed', 'key' => $key, 'error' => wi_ai_build_save_error_message() );
	}

	if ( 'done' === $state['status'] ) {
		return array( 'status' => 'done', 'key' => $key, 'result' => $state['result'] );
	}
	if ( 'failed' === $state['status'] ) {
		return array( 'status' => 'failed', 'key' => $key, 'error' => $state['error'] );
	}
	return array( 'status' => 'pending', 'key' => $key );
}

/**
 * Auftrag sicherstellen: neu anlegen ODER laufenden weiterbewegen.
 *
 * Der eine Einstieg, den `create_webinar_via_ai()` bei einem async Build benutzt:
 *
 * - Ohne build_key: neuen Auftrag ablegen (pending) und die erste AS-Aktion einplanen.
 * - Mit build_key und laufendem Job: EINE Phase inline vorantreiben (Selbst-Antrieb) und den
 *   neuen Stand melden. Auf gesunden Hosts hat der AS-Hintergrund die Arbeit oft schon getan,
 *   dann meldet diese Funktion sofort `done`.
 * - Mit build_key und fertigem Job: `done` mit dem kompletten Template.
 * - Ein haengender Job (45 min ohne Fortschritt) wird ersetzt statt ewig zu warten.
 *
 * @param array  $brief     Brief wie bei wi_ai_build_start().
 * @param string $build_key Bekannter Build-Key aus einem frueheren build_pending, sonst ''.
 * @return array{status:string,key:string,result?:array,error?:string}
 */
function wi_ai_build_ensure( $brief, $build_key = '' ) {
	$build_key = sanitize_key( (string) $build_key );

	if ( '' === $build_key ) {
		return wi_ai_build_start( $brief );
	}

	$state = wi_ai_build_load( $build_key );

	// Unbekannter Key oder haengender Lauf: neu aufsetzen. Der alte Zustand wird verworfen,
	// damit er niemanden mehr irreleitet — ein fertiger Job wird dagegen nie angefasst.
	if ( null === $state ) {
		return wi_ai_build_start( $brief );
	}
	if ( 'done' === $state['status'] ) {
		return array( 'status' => 'done', 'key' => $build_key, 'result' => $state['result'] );
	}
	if ( 'failed' === $state['status'] ) {
		return array( 'status' => 'failed', 'key' => $build_key, 'error' => isset( $state['error'] ) ? (string) $state['error'] : '' );
	}
	// Der Zustand liess sich nicht speichern: hier NICHT still neu aufsetzen. Ein frischer Job
	// wuerde die 5000-Einheiten-Reservierung ein zweites Mal vornehmen, obwohl der erste Lauf
	// schon bezahlt wurde.
	if ( get_transient( wi_ai_build_savefail_key( $build_key ) ) ) {
		return array( 'status' => 'failed', 'key' => $build_key, 'error' => wi_ai_build_save_error_message() );
	}
	if ( 'pending' === $state['status'] ) {
		$updated_at = isset( $state['updated_at'] ) ? (int) $state['updated_at'] : 0;
		if ( $updated_at > 0 && ( time() - $updated_at ) > WI_AI_BUILD_STALE_SECONDS ) {
			wi_ai_build_delete( $build_key );
			return wi_ai_build_start( $brief );
		}
	}

	// Laeuft noch: genau EINE Phase inline vorantreiben, dann den neuen Stand melden.
	$after = wi_ai_build_step( $build_key );
	if ( 'done' === $after['status'] ) {
		return $after;
	}
	if ( 'failed' === $after['status'] ) {
		return $after;
	}
	return array( 'status' => 'pending', 'key' => $build_key );
}

/**
 * Der AS-Hintergrundlauf: eine Phase, dann die naechste einplanen.
 *
 * @param string $key Build-Key.
 * @return void
 */
function wi_ai_build_run_job( $key ) {
	$key   = sanitize_key( (string) $key );
	$state = wi_ai_build_load( $key );
	if ( null === $state || 'done' === $state['status'] || 'failed' === $state['status'] ) {
		return;
	}
	$after = wi_ai_build_step( $key );
	// Noch nicht fertig (naechste Phase offen ODER Lock von einer Poll gehalten): weiterschalten.
	// $allow_self=true: die gerade laufende AS-Aktion darf die Folge-Aktion nicht blockieren
	// (as_has_scheduled_action zaehlt sie selbst mit — ohne das Flag blieb jeder Build nach der
	// ersten Phase stehen, gemessen 2026-09-07 auf Staging).
	if ( 'pending' === $after['status'] ) {
		wi_ai_build_schedule( WI_AI_BUILD_HOOK, array( $key ), time() + WI_AI_BUILD_RESCHEDULE_SECONDS, true );
	}
}
add_action( WI_AI_BUILD_HOOK, 'wi_ai_build_run_job', 10, 1 );
