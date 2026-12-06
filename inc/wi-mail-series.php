<?php
/**
 * WebinarIgnition, die Einladungs-Mailstrecke (A1 bis A3, 05.12.2026).
 *
 * WAS HIER ENTSTEHT UND WARUM
 *
 * Der Bau-Chat schrieb die Einladungsmails bisher selbst: 282.565 Zeichen System-Prompt, sieben
 * Mails im Chat statt in einer Ablage, und zwischen zwei Laeufen kippten Sprache und erster Satz.
 * Der Textweg im Relay (Aufgabe `mail_series`) macht daraus einen eigenen, kleinen Auftrag: eine
 * Regeldatei, die Sprache als erster Wert, die Fakten als JSON. Dieses Werkzeug ist die Tuer
 * dafuer im Plugin: es ruft den Textweg, liest die Antwort und legt die Mails an ZWEI Stellen ab,
 * im Turn (`mail_draft`) und dauerhaft auf der Kampagne (`wi_mail_series_json`, gelesen als
 * `facts.mail_series`).
 *
 * DREI REGELN, DIE HIER STEHEN
 *
 * 1. Der Textweg schreibt nichts. Er liefert `{mails:[…]}` oder `{fehlt:[…],frage:"…"}`. Den
 *    Zustand schreibt nur dieses Werkzeug.
 * 2. Neu geschrieben wird nur, wenn sich die Textfakten wirklich geaendert haben. Der Hash der
 *    Fakten steht neben den Mails; gleicher Hash heisst: kein Modellaufruf, die gespeicherten
 *    Texte kommen zurueck.
 * 3. Eine Mail traegt Betreff, Anleser und Text. Chat-Kanaele (WhatsApp, Telegram, …) tragen
 *    keinen Betreff und keinen Anleser, nur den Text.
 *
 * SPEICHERFORM `wi_mail_series_json`:
 *   { "v":1, "built_at":<ts>, "plugin_ver":"…", "language":"de", "channel":"list",
 *     "source_hash":"…", "mails":[{ "n":1, "channel":"list", "subject":"…", "teaser":"…",
 *     "body":"…" }] }
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Die Fakten, die in den Textweg reisen.
 *
 * Dieselbe Auswahl wie `FACT_KEYS` in `src/prompt/mail-series.js` des Relays. Was nicht hier
 * steht, gehoert nicht in eine Einladungsmail: interne Kennungen, Preise der Tarife, Verlauf,
 * Werkzeugkatalog.
 *
 * @return array<int,string>
 */
function wi_mail_series_fact_keys() {
	return array(
		'language',
		'channel',
		'culture',
		'title',
		'topic',
		'audience',
		'participant_goal',
		'offer',
		'opening_hook',
		'notes',
		'host',
		'speaker',
		'type',
		'start_date',
		'start_time',
		'start_timezone',
		'duration_minutes',
		'reference_url',
		'invite_placeholders',
		'pieces',
		'mail_notes',
	);
}

/**
 * Die Textfakten einer Kampagne: Kampagne, Termin, dann die Chat-Fakten.
 *
 * Reihenfolge ist Absicht: was der Host im Chat gerade gesagt hat, gewinnt gegen den alten Stand.
 * Der Brief (audience, goal, channel) fuellt nur Luecken.
 *
 * @param int   $campaign_id Kampagne.
 * @param array $extra       Fakten aus dem laufenden Chat (gewinnt).
 * @return array<string,mixed>
 */
function wi_mail_series_text_facts( $campaign_id, $extra = array() ) {
	$campaign_id = absint( $campaign_id );
	$base        = array();

	// 1. Der gespeicherte Stand der Kampagne, dieselbe Leseweise wie der Chat.
	if ( $campaign_id > 0 && function_exists( 'wi_agent_facts_from_campaign' ) ) {
		$camp = wi_agent_facts_from_campaign( $campaign_id );
		if ( is_array( $camp ) ) {
			$base = $camp;
		}
	}

	// 2. Der Brief: Zielgruppe, Kanal und das eigene Ziel des Hosts.
	if ( ! empty( $base['brief'] ) && is_array( $base['brief'] ) ) {
		foreach ( array( 'audience', 'channel', 'goal' ) as $brief_key ) {
			if ( empty( $base[ $brief_key ] ) && ! empty( $base['brief'][ $brief_key ] ) ) {
				$base[ $brief_key ] = $base['brief'][ $brief_key ];
			}
		}
	}

	// 3. Termin, Dauer und Referenzseite, der eine Leser des Kernels.
	if ( $campaign_id > 0 && function_exists( 'wi_agent_target_campaign_state' ) ) {
		$state = wi_agent_target_campaign_state( $campaign_id );
		if ( is_array( $state ) ) {
			$map = array(
				'date'             => 'start_date',
				'time'             => 'start_time',
				'timezone'         => 'start_timezone',
				'duration_minutes' => 'duration_minutes',
				'reference_url'    => 'reference_url',
				'webinar_lang'     => 'language',
			);
			foreach ( $map as $from => $to ) {
				if ( ! empty( $base[ $to ] ) || empty( $state[ $from ] ) ) {
					continue;
				}
				// "AUTO" ist der Platzhalter einer Evergreen-Kampagne, kein Datum. Er darf nie
				// als Termin in einer Mail landen; dann fehlt der Fakt und der Textweg fragt.
				if ( 'start_date' === $to && 'AUTO' === strtoupper( (string) $state[ $from ] ) ) {
					continue;
				}
				$base[ $to ] = $state[ $from ];
			}
		}
	}

	// 4. Die Chat-Fakten gewinnen. Nur bekannte Schluessel, nur nicht-leere Werte.
	$merged = $base;
	if ( is_array( $extra ) ) {
		foreach ( $extra as $key => $value ) {
			if ( '' === $value || null === $value ) {
				continue;
			}
			$merged[ (string) $key ] = $value;
		}
	}

	// 5. Auf die Textfakten begrenzen, in fester Reihenfolge (stabiler Hash).
	$out = array();
	foreach ( wi_mail_series_fact_keys() as $key ) {
		if ( ! array_key_exists( $key, $merged ) ) {
			continue;
		}
		$value = $merged[ $key ];
		if ( '' === $value || null === $value || array() === $value ) {
			continue;
		}
		$out[ $key ] = $value;
	}

	// Sprache nie raten, aber auch nie leer lassen: die Kampagne kennt sie, sonst die Seite.
	if ( empty( $out['language'] ) ) {
		$out['language'] = substr( (string) get_locale(), 0, 2 );
	}

	return $out;
}

/**
 * Der Hash der Textfakten: gleicher Hash heisst, die Mails stehen noch.
 *
 * `pieces` traegt zwei Dinge: den Bogen (wie viele Mails, in welcher Reihenfolge) und den
 * Fortschritt (welcher Teil laeuft). Fuer den Text zaehlt nur der Bogen. Waere der Fortschritt
 * im Hash, schriebe jeder abgehakte Schritt die Mails neu, obwohl sich kein Inhalt geaendert hat.
 *
 * @param array $facts Textfakten.
 * @return string
 */
function wi_mail_series_source_hash( $facts ) {
	$facts = is_array( $facts ) ? $facts : array();
	if ( isset( $facts['pieces'] ) && is_array( $facts['pieces'] ) ) {
		$arc = array();
		foreach ( array_values( $facts['pieces'] ) as $index => $piece ) {
			$label = is_array( $piece ) && isset( $piece['label'] ) ? (string) $piece['label'] : '';
			if ( '' === $label && is_scalar( $piece ) ) {
				$label = (string) $piece;
			}
			$arc[] = array( 'n' => $index + 1, 'label' => $label );
		}
		$facts['pieces'] = $arc;
	}
	return hash( 'sha256', (string) wp_json_encode( $facts ) );
}

/**
 * Kanal-Schluessel normalisieren (dieselbe Wortliste wie die Einladungstexte).
 *
 * @param mixed $raw Rohwert.
 * @return string
 */
function wi_mail_series_normalize_channel( $raw ) {
	if ( function_exists( 'wi_invite_texts_normalize_channel' ) ) {
		return (string) wi_invite_texts_normalize_channel( $raw );
	}
	$c = strtolower( trim( (string) $raw ) );
	if ( in_array( $c, array( 'email', 'emails', 'e-mail', 'mail', 'liste', 'newsletter' ), true ) ) {
		return 'list';
	}
	$known = array( 'list', 'personal', 'facebook', 'whatsapp', 'instagram', 'linkedin', 'telegram', 'youtube' );
	return in_array( $c, $known, true ) ? $c : '';
}

/**
 * Die gespeicherte Mailstrecke einer Kampagne.
 *
 * @param int $campaign_id Kampagne.
 * @return array|null
 */
function wi_mail_series_get( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return null;
	}
	$data = null;
	if ( function_exists( 'wi_launch_kit_campaign' ) ) {
		$data = wi_launch_kit_campaign( $campaign_id );
	} else {
		$data = get_option( 'webinarignition_campaign_' . $campaign_id );
	}
	if ( ! $data || ! is_object( $data ) || empty( $data->wi_mail_series_json ) ) {
		return null;
	}
	$block = json_decode( (string) $data->wi_mail_series_json, true );
	return is_array( $block ) ? $block : null;
}

/**
 * Die gespeicherte Mailstrecke schreiben (Byte-Waechter wie beim Einladungs-Speicher).
 *
 * @param int   $campaign_id Kampagne.
 * @param array $block       Speicherblock.
 * @return bool
 */
function wi_mail_series_write( $campaign_id, $block ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 || ! is_array( $block ) || empty( $block['mails'] ) ) {
		return false;
	}
	// Kein eigener Schreibweg: die Kampagne ist ein serialisiertes Objekt, ein zweiter Weg
	// wuerde sie ueberschreiben. Ohne den gemeinsamen Feld-Schreiber wird nichts geschrieben.
	if ( ! function_exists( 'wi_launch_kit_write_campaign_field' ) ) {
		return false;
	}
	return (bool) wi_launch_kit_write_campaign_field( $campaign_id, 'wi_mail_series_json', wp_json_encode( $block ) );
}

/**
 * Die Form, die das Faktenpanel und der naechste Zug brauchen.
 *
 * @param int $campaign_id Kampagne.
 * @return array<string,mixed>
 */
function wi_mail_series_facts( $campaign_id ) {
	$block = wi_mail_series_get( $campaign_id );
	if ( ! is_array( $block ) || empty( $block['mails'] ) || ! is_array( $block['mails'] ) ) {
		return array();
	}
	return array(
		'built_at' => isset( $block['built_at'] ) ? (int) $block['built_at'] : 0,
		'language' => isset( $block['language'] ) ? (string) $block['language'] : '',
		'channel'  => isset( $block['channel'] ) ? (string) $block['channel'] : '',
		'mails'    => $block['mails'],
	);
}

/**
 * Eine einzelne Mail bereinigen. Chat-Kanaele brauchen keinen Betreff, eine Mail braucht Text.
 *
 * @param mixed $raw    Rohwert aus der Modellantwort.
 * @param int   $index  Position in der Reihe.
 * @param string $default_channel Kanal, wenn die Mail keinen nennt.
 * @return array|null
 */
function wi_mail_series_sanitize_mail( $raw, $index, $default_channel = 'list' ) {
	if ( ! is_array( $raw ) ) {
		return null;
	}
	$channel = wi_mail_series_normalize_channel( isset( $raw['channel'] ) ? $raw['channel'] : $default_channel );
	if ( '' === $channel ) {
		$channel = 'list';
	}
	$subject = isset( $raw['subject'] ) ? sanitize_text_field( (string) $raw['subject'] ) : '';
	$teaser  = isset( $raw['teaser'] ) ? sanitize_text_field( (string) $raw['teaser'] ) : '';
	$body    = isset( $raw['body'] ) ? sanitize_textarea_field( (string) $raw['body'] ) : '';
	$body    = trim( $body );
	if ( '' === $body ) {
		return null;
	}
	// Ein Mail-Kanal ohne Betreff ist keine Mail. Ein Chat-Kanal braucht keinen.
	if ( 'list' === $channel && '' === $subject ) {
		return null;
	}
	if ( function_exists( 'mb_substr' ) ) {
		$subject = mb_substr( $subject, 0, 200 );
		$teaser  = mb_substr( $teaser, 0, 200 );
		$body    = mb_substr( $body, 0, 8000 );
	} else {
		$subject = substr( $subject, 0, 200 );
		$teaser  = substr( $teaser, 0, 200 );
		$body    = substr( $body, 0, 8000 );
	}
	return array(
		'n'       => isset( $raw['n'] ) ? max( 1, (int) $raw['n'] ) : ( (int) $index + 1 ),
		'channel' => $channel,
		'subject' => $subject,
		'teaser'  => $teaser,
		'body'    => $body,
	);
}

/**
 * Die Modellantwort lesen: reines JSON, Code-Fence, Prosa drumherum, oder der Umschlag des Relays.
 *
 * Akzeptiert beide Ausgabeschluessel: `mails` (die gebaute Fassung) und `invite_texts` (die
 * Regeldatei der Text-Sitzung). Damit laeuft der Weg vor und nach dem Umbau des Relays.
 *
 * @param string $content Rohe Antwort.
 * @return array{ok:bool,mails:array,fehlt:array,frage:string,error?:string}
 */
function wi_mail_series_parse( $content ) {
	$text = trim( (string) $content );
	if ( '' === $text ) {
		return array( 'ok' => false, 'mails' => array(), 'fehlt' => array(), 'frage' => '', 'error' => 'empty' );
	}
	$text = preg_replace( '/^```(?:json)?\s*/i', '', $text );
	$text = preg_replace( '/\s*```$/', '', $text );
	$data = json_decode( $text, true );
	if ( ! is_array( $data ) ) {
		$start = strpos( $text, '{' );
		$end   = strrpos( $text, '}' );
		if ( false === $start || false === $end || $end <= $start ) {
			return array( 'ok' => false, 'mails' => array(), 'fehlt' => array(), 'frage' => '', 'error' => 'not_json' );
		}
		$data = json_decode( substr( $text, $start, $end - $start + 1 ), true );
		if ( ! is_array( $data ) ) {
			return array( 'ok' => false, 'mails' => array(), 'fehlt' => array(), 'frage' => '', 'error' => 'not_json' );
		}
	}

	// Der Umschlag des Relays (Stufe 5): {ergebnis:{texter:{…}}}.
	$node = $data;
	if ( isset( $data['ergebnis'] ) && is_array( $data['ergebnis'] )
		&& isset( $data['ergebnis']['texter'] ) && is_array( $data['ergebnis']['texter'] ) ) {
		$node = $data['ergebnis']['texter'];
	}

	$raw = array();
	if ( isset( $node['mails'] ) && is_array( $node['mails'] ) ) {
		$raw = $node['mails'];
	} elseif ( isset( $node['invite_texts'] ) && is_array( $node['invite_texts'] ) ) {
		$raw = $node['invite_texts'];
	}
	$fehlt = ( isset( $node['fehlt'] ) && is_array( $node['fehlt'] ) ) ? array_values( array_map( 'strval', $node['fehlt'] ) ) : array();
	$frage = ( isset( $node['frage'] ) && is_scalar( $node['frage'] ) ) ? trim( (string) $node['frage'] ) : '';

	$mails = array();
	foreach ( $raw as $index => $mail ) {
		$clean = wi_mail_series_sanitize_mail( $mail, (int) $index );
		if ( null !== $clean ) {
			$mails[] = $clean;
		}
	}

	if ( empty( $mails ) && empty( $fehlt ) ) {
		return array( 'ok' => false, 'mails' => array(), 'fehlt' => array(), 'frage' => $frage, 'error' => 'no_mails' );
	}
	return array( 'ok' => true, 'mails' => $mails, 'fehlt' => $fehlt, 'frage' => $frage );
}

/**
 * Den Textweg im Relay rufen.
 *
 * @param array $facts Textfakten.
 * @return array{ok:bool,mails:array,fehlt:array,frage:string,error?:string}
 */
function wi_mail_series_relay_call( $facts ) {
	if ( ! function_exists( 'wi_ai_node_chat_request' ) ) {
		return array( 'ok' => false, 'mails' => array(), 'fehlt' => array(), 'frage' => '', 'error' => 'relay_unavailable' );
	}
	$messages = array(
		array(
			'role'    => 'user',
			'content' => 'Mailstrecke',
		),
	);
	$args = array(
		'task'           => 'mail_series',
		'max_tokens'     => 8000,
		'timeout'        => 240,
		'thinking'       => 'disabled',
		'units_estimate' => 120,
		'flow_facts'     => $facts,
	);
	$res = wi_ai_node_chat_request( $messages, $args );
	if ( empty( $res['ok'] ) || ! isset( $res['content'] ) ) {
		$error = isset( $res['error'] ) ? (string) $res['error'] : 'relay_error';
		return array( 'ok' => false, 'mails' => array(), 'fehlt' => array(), 'frage' => '', 'error' => $error );
	}
	$parsed        = wi_mail_series_parse( (string) $res['content'] );
	$parsed['raw'] = (string) $res['content'];
	return $parsed;
}

/**
 * Der eine Weg: Textfakten, Hash, gespeicherter Stand oder Modellaufruf, dann ablegen.
 *
 * @param int   $campaign_id Kampagne.
 * @param array $extra       Chat-Fakten (gewinnt).
 * @param bool  $force       True = auch bei gleichem Hash neu schreiben.
 * @return array{ok:bool,unchanged?:bool,error?:string,code?:string,data?:array}
 */
function wi_mail_series_build( $campaign_id, $extra = array(), $force = false ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return array( 'ok' => false, 'error' => 'A campaign id is required.', 'code' => 'missing_id' );
	}
	$facts = wi_mail_series_text_facts( $campaign_id, $extra );
	$hash  = wi_mail_series_source_hash( $facts );
	$store = wi_mail_series_get( $campaign_id );

	// Steht schon: kein Modellaufruf, die gespeicherten Texte kommen zurueck.
	if ( ! $force && is_array( $store ) && ! empty( $store['mails'] )
		&& isset( $store['source_hash'] ) && (string) $store['source_hash'] === $hash ) {
		return array(
			'ok'        => true,
			'unchanged' => true,
			'data'      => wi_mail_series_result( $campaign_id, $store, true ),
		);
	}

	$parsed = wi_mail_series_relay_call( $facts );
	if ( ! empty( $parsed['error'] ) ) {
		$code = in_array( (string) $parsed['error'], array( 'relay_unavailable', 'relay_disabled' ), true ) ? 'relay_unavailable' : 'writer_failed';
		return array( 'ok' => false, 'error' => (string) $parsed['error'], 'code' => $code );
	}
	if ( empty( $parsed['mails'] ) ) {
		// Duenne Fakten: eine Frage, kein Text (D3). Nichts wird geschrieben.
		return array(
			'ok'   => true,
			'data' => array(
				'id'      => $campaign_id,
				'missing' => isset( $parsed['fehlt'] ) ? $parsed['fehlt'] : array(),
				'question' => isset( $parsed['frage'] ) ? (string) $parsed['frage'] : '',
				'say'     => wi_mail_series_missing_line( isset( $parsed['fehlt'] ) ? $parsed['fehlt'] : array() ),
			),
		);
	}

	$mails   = $parsed['mails'];
	$channel = isset( $facts['channel'] ) ? wi_mail_series_normalize_channel( $facts['channel'] ) : '';
	if ( '' === $channel && ! empty( $mails[0]['channel'] ) ) {
		$channel = (string) $mails[0]['channel'];
	}
	$block = array(
		'v'           => 1,
		'built_at'    => time(),
		'plugin_ver'  => defined( 'WEBINARIGNITION_VERSION' ) ? (string) WEBINARIGNITION_VERSION : '',
		'language'    => isset( $facts['language'] ) ? (string) $facts['language'] : '',
		'channel'     => $channel,
		'source_hash' => $hash,
		'mails'       => $mails,
	);
	if ( ! wi_mail_series_write( $campaign_id, $block ) ) {
		return array( 'ok' => false, 'error' => 'The mail series could not be stored on this webinar.', 'code' => 'store_failed' );
	}

	return array(
		'ok'   => true,
		'data' => wi_mail_series_result( $campaign_id, $block, false ),
	);
}

/**
 * Das Ergebnis in der Form, die das Werkzeug und der Turn brauchen.
 *
 * @param int   $campaign_id Kampagne.
 * @param array $block       Speicherblock.
 * @param bool  $unchanged   True = es stand schon.
 * @return array<string,mixed>
 */
function wi_mail_series_result( $campaign_id, $block, $unchanged ) {
	$mails = isset( $block['mails'] ) && is_array( $block['mails'] ) ? array_values( $block['mails'] ) : array();
	$count = count( $mails );
	$say   = $unchanged
		? sprintf(
			/* translators: %d: number of mails */
			_n( 'The mail series already stands with %d mail and still matches your webinar, I did not write it again.', 'The mail series already stands with %d mails and still matches your webinar, I did not write it again.', $count, 'webinar-ignition' ),
			$count
		)
		: sprintf(
			/* translators: %d: number of mails */
			_n( 'The mail series is written and stored on this webinar: %d mail with subject, teaser and text.', 'The mail series is written and stored on this webinar: %d mails with subject, teaser and text.', $count, 'webinar-ignition' ),
			$count
		);

	return array(
		'id'          => $campaign_id,
		'unchanged'   => (bool) $unchanged,
		'count'       => $count,
		'language'    => isset( $block['language'] ) ? (string) $block['language'] : '',
		'channel'     => isset( $block['channel'] ) ? (string) $block['channel'] : '',
		'mails'       => $mails,
		'invite_texts' => $mails,
		'mail_series' => wi_mail_series_facts( $campaign_id ),
		'mail_draft'  => array(
			'mails' => $mails,
			'say'   => $say,
		),
		'say'         => $say,
	);
}

/**
 * Die ehrliche Zeile, wenn ein Fakt fehlt.
 *
 * @param array $missing Fehlende Schluessel.
 * @return string
 */
function wi_mail_series_missing_line( $missing ) {
	$missing = is_array( $missing ) ? array_values( array_filter( array_map( 'strval', $missing ) ) ) : array();
	if ( empty( $missing ) ) {
		return __( 'I cannot write the mails yet: a fact is missing. Ask for it, then call me again.', 'webinar-ignition' );
	}
	return sprintf(
		/* translators: %s: comma-separated fact names */
		__( 'I cannot write the mails yet: %s is missing. Ask for it, then call me again.', 'webinar-ignition' ),
		implode( ', ', $missing )
	);
}
