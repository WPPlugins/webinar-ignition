<?php
/**
 * WebinarIgnition — Freigegebene Texte je Kampagne (THEMA-wi-approved-texts).
 *
 * WAS HIER ENTSTEHT UND WARUM
 *
 * Michael will seine FERTIGEN, ABGESEGNETEN Texte BESITZEN: damit er sie wiederfindet und die KI
 * daraus wieder gefuettert wird. Heute liegt der genehmigte Text-Pack nur in USER-Meta
 * (`wi_agent_pending_texts`, Token + Verfall) und ist damit KEIN dauerhafter Besitz der Kampagne.
 *
 * Diese Datei legt einen eigenen, dauerhaften Speicherort je Webinar an: `wi_approved_texts_json`,
 * strukturiert je Einheit (Titel, Registrierung, Mails). Nur abgesegnete Texte landen hier. Das
 * Schreibmuster ist das des Einladungs-Speichers (inc/wi-invite-texts.php): Kampagnen-Feld,
 * Byte-Waechter, `updated_option`-Flush, KEINE neue Tabelle, KEIN globaler Options-Key.
 *
 * SPEICHERFORM `wi_approved_texts_json`:
 *   { "v":1, "built_at":<ts>, "plugin_ver":"…", "title":"…",
 *     "registration": { "headline":"…", "description":"…" },
 *     "mails": { "signup":{"subject":"…","body":"…"}, "1":{…} } }
 *
 * MERGE, NICHT ERSETZEN: ein spaeterer Bau/Verbesserung aktualisiert nur die Einheiten, die
 * wirklich neu geschrieben wurden — die uebrigen bleiben Wort fuer Wort stehen.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Die bekannten Kampagnen-Felder, deren Schreiben einen Sync der freigegebenen Texte ausloest.
 *
 * Bewusst ausgeschrieben (kein Praefix-Vergleich), damit ein kuenftiges `email_...`-Feld nicht
 * still mitgezogen wird.
 *
 * @return string[]
 */
function wi_approved_texts_sync_field_keys() {
	// Prüfer-Fund 2026-10-05: die ECHTEN Kampagnen-Feldnamen mitnehmen. Der Agent schreibt die
	// Registrierungs-Headline als lp_main_headline (headline → lp_main_headline, kernel ~11822);
	// cd_headline ist der Vorlagen-/Vorschau-Schlüssel. Beide abbilden, sonst feuert der Sync nie.
	$keys = array( 'webinarURLName2', 'appname', 'cd_headline', 'lp_main_headline', 'webinar_desc', 'email_signup_sbj', 'email_signup_body' );
	for ( $i = 1; $i <= 5; $i++ ) {
		$keys[] = 'email_notiff_sbj_' . $i;
		$keys[] = 'email_notiff_body_' . $i;
	}
	return $keys;
}

/**
 * HTML in den reinen Text verwandeln, den der Gastgeber in der Freigabe gelesen hat.
 *
 * Spiegelt exakt wiPlainTextFromHtml() in assets/wi-agent-admin.js (Zeilenumbrueche aus <br> und
 * Blockenden, Tags weg, &nbsp; zu Leerzeichen, max. eine Leerzeile) — so ist der gespeicherte
 * Text derselbe, den der Gastgeber abgesegnet hat, und die Seitenleiste kopiert Klartext.
 *
 * @param mixed $raw Rohwert.
 * @return string
 */
function wi_approved_texts_plain_from_html( $raw ) {
	$s = (string) $raw;
	$s = preg_replace( '/<\s*br\s*\/?>/i', "\n", $s );
	$s = preg_replace( '/<\s*\/\s*(p|div|tr|h[1-6]|li)\s*>/i', "\n", $s );
	$s = preg_replace( '/<[^>]*>/', '', $s );
	$s = preg_replace( '/&nbsp;/i', ' ', (string) $s );
	$s = preg_replace( '/\n{3,}/', "\n\n", (string) $s );
	return trim( (string) $s );
}

/**
 * Einen Textwert bereinigen: Klartext, begrenzte Laenge, echte Zeilenumbrueche.
 *
 * @param mixed $raw Rohwert.
 * @param int   $max Maximale Laenge in Bytes (0 = unbegrenzt).
 * @return string Leer, wenn nichts uebrig bleibt.
 */
function wi_approved_texts_clean_text( $raw, $max = 20000 ) {
	if ( ! is_scalar( $raw ) ) {
		return '';
	}
	$s = wi_approved_texts_plain_from_html( (string) $raw );
	$s = str_replace( array( "\r\n", "\r" ), "\n", $s );
	$s = trim( $s );
	if ( $max > 0 && mb_strlen( $s ) > $max ) {
		$s = trim( mb_substr( $s, 0, $max ) );
	}
	return $s;
}

/**
 * Eingehende Einheiten auf die bekannten Achsen begrenzen und bereinigen.
 *
 * @param mixed $units Roher Eingang {title,registration:{headline,description,bullets},mails:{…}}.
 * @return array Saubere Einheiten (leer, wenn nichts Brauchbares).
 */
function wi_approved_texts_sanitize_units( $units ) {
	$out = array();
	if ( ! is_array( $units ) ) {
		return $out;
	}

	if ( isset( $units['title'] ) ) {
		$title = wi_approved_texts_clean_text( $units['title'], 500 );
		if ( '' !== $title ) {
			$out['title'] = $title;
		}
	}

	if ( ! empty( $units['registration'] ) && is_array( $units['registration'] ) ) {
		$reg = array();
		if ( isset( $units['registration']['headline'] ) ) {
			$headline = wi_approved_texts_clean_text( $units['registration']['headline'], 1000 );
			if ( '' !== $headline ) {
				$reg['headline'] = $headline;
			}
		}
		if ( isset( $units['registration']['description'] ) ) {
			$description = wi_approved_texts_clean_text( $units['registration']['description'], 20000 );
			if ( '' !== $description ) {
				$reg['description'] = $description;
			}
		}
		if ( ! empty( $units['registration']['bullets'] ) && is_array( $units['registration']['bullets'] ) ) {
			$bullets = array();
			foreach ( $units['registration']['bullets'] as $bullet ) {
				$b = wi_approved_texts_clean_text( $bullet, 600 );
				if ( '' !== $b ) {
					$bullets[] = $b;
				}
			}
			if ( ! empty( $bullets ) ) {
				$reg['bullets'] = $bullets;
			}
		}
		if ( ! empty( $reg ) ) {
			$out['registration'] = $reg;
		}
	}

	if ( ! empty( $units['mails'] ) && is_array( $units['mails'] ) ) {
		$mails = array();
		foreach ( $units['mails'] as $kind => $mail ) {
			if ( ! is_array( $mail ) ) {
				continue;
			}
			$kind = ( 'signup' === (string) $kind ) ? 'signup' : (string) absint( $kind );
			if ( '' === $kind || '0' === $kind ) {
				continue;
			}
			$clean = array();
			if ( isset( $mail['subject'] ) ) {
				$subject = wi_approved_texts_clean_text( $mail['subject'], 500 );
				if ( '' !== $subject ) {
					$clean['subject'] = $subject;
				}
			}
			if ( isset( $mail['body'] ) ) {
				$body = wi_approved_texts_clean_text( $mail['body'], 30000 );
				if ( '' !== $body ) {
					$clean['body'] = $body;
				}
			}
			if ( ! empty( $clean ) ) {
				$mails[ $kind ] = $clean;
			}
		}
		if ( ! empty( $mails ) ) {
			$out['mails'] = $mails;
		}
	}

	return $out;
}

/**
 * Neue Einheiten in eine vorhandene Karte verschmelzen — je Achse, nie die ganze Karte.
 *
 * @param mixed $existing Vorhandene Karte (oder null).
 * @param array $incoming Bereinigte neue Einheiten.
 * @return array Verschmolzene Karte.
 */
function wi_approved_texts_merge_maps( $existing, $incoming ) {
	if ( ! is_array( $existing ) ) {
		$existing = array();
	}
	if ( isset( $incoming['title'] ) && '' !== $incoming['title'] ) {
		$existing['title'] = $incoming['title'];
	}
	if ( ! empty( $incoming['registration'] ) && is_array( $incoming['registration'] ) ) {
		if ( ! isset( $existing['registration'] ) || ! is_array( $existing['registration'] ) ) {
			$existing['registration'] = array();
		}
		foreach ( $incoming['registration'] as $key => $value ) {
			if ( is_array( $value ) ) {
				if ( empty( $value ) ) {
					continue;
				}
			} elseif ( '' === (string) $value ) {
				continue;
			}
			$existing['registration'][ $key ] = $value;
		}
	}
	if ( ! empty( $incoming['mails'] ) && is_array( $incoming['mails'] ) ) {
		if ( ! isset( $existing['mails'] ) || ! is_array( $existing['mails'] ) ) {
			$existing['mails'] = array();
		}
		foreach ( $incoming['mails'] as $kind => $mail ) {
			if ( ! is_array( $mail ) ) {
				continue;
			}
			if ( ! isset( $existing['mails'][ $kind ] ) || ! is_array( $existing['mails'][ $kind ] ) ) {
				$existing['mails'][ $kind ] = array();
			}
			foreach ( $mail as $field => $value ) {
				if ( '' === (string) $value ) {
					continue;
				}
				$existing['mails'][ $kind ][ $field ] = $value;
			}
		}
	}
	return $existing;
}

/**
 * Die gespeicherten freigegebenen Texte einer Kampagne.
 *
 * @param int $campaign_id Kampagne.
 * @return array|null Karte oder null.
 */
function wi_approved_texts_get( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 || ! function_exists( 'wi_launch_kit_campaign' ) ) {
		return null;
	}
	$data = wi_launch_kit_campaign( $campaign_id );
	if ( ! $data || empty( $data->wi_approved_texts_json ) ) {
		return null;
	}
	$map = json_decode( (string) $data->wi_approved_texts_json, true );
	return is_array( $map ) ? $map : null;
}

/**
 * Freigegebene Texte speichern — je Einheit, die anderen bleiben stehen.
 *
 * Der Schreibweg liest die Kampagne FRISCH, verschmilzt und schreibt mit Byte-Waechter
 * (`CAST( option_value AS BINARY )`) zurueck. Schreibt ein zweiter Prozess gleichzeitig eine
 * ANDERE Einheit, uebernimmt der naechste Versuch dessen Stand — kein verlorener Lauf.
 *
 * @param int   $campaign_id Kampagne.
 * @param array $units       Einheiten {title,registration:{…},mails:{…}}.
 * @return bool
 */
function wi_approved_texts_store( $campaign_id, $units ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return false;
	}
	$clean = wi_approved_texts_sanitize_units( $units );
	if ( empty( $clean ) ) {
		return false;
	}
	return wi_approved_texts_merge_write( $campaign_id, $clean, '' );
}

/**
 * EINE Einheit entfernen (title, registration, mails oder mails:<sorte>) — die anderen bleiben.
 *
 * @param int    $campaign_id Kampagne.
 * @param string $unit        Achse.
 * @return bool
 */
function wi_approved_texts_delete_unit( $campaign_id, $unit ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return false;
	}
	$unit = (string) $unit;
	$known = array( 'title', 'registration', 'mails', 'invitation_ref' );
	if ( ! in_array( $unit, $known, true ) && 0 !== strpos( $unit, 'mails:' ) ) {
		return false;
	}
	return wi_approved_texts_merge_write( $campaign_id, array(), $unit );
}

/**
 * Der waechter-gestuetzte Schreibkern: frisch lesen, verschmelzen/entfernen, zurueck.
 *
 * @param int    $campaign_id Kampagne.
 * @param array  $clean       Bereinigte Einheiten (bei $delete leer).
 * @param string $delete_unit Achse zum Entfernen ('' = schreiben).
 * @return bool
 */
function wi_approved_texts_merge_write( $campaign_id, $clean, $delete_unit ) {
	global $wpdb;
	if ( ! function_exists( 'wi_launch_kit_forget_campaign_caches' ) ) {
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

		$map = ( ! empty( $data->wi_approved_texts_json ) ) ? json_decode( (string) $data->wi_approved_texts_json, true ) : null;
		if ( ! is_array( $map ) ) {
			$map = array( 'v' => 1 );
		}

		if ( '' !== $delete_unit ) {
			if ( 0 === strpos( $delete_unit, 'mails:' ) ) {
				$kind = substr( $delete_unit, 6 );
				if ( isset( $map['mails'][ $kind ] ) ) {
					unset( $map['mails'][ $kind ] );
				}
				if ( empty( $map['mails'] ) ) {
					unset( $map['mails'] );
				}
			} elseif ( in_array( $delete_unit, array( 'title', 'registration', 'mails', 'invitation_ref' ), true ) ) {
				unset( $map[ $delete_unit ] );
			}
		} else {
			$map = wi_approved_texts_merge_maps( $map, $clean );
		}

		$map['v']          = 1;
		$map['built_at']   = time();
		$map['plugin_ver'] = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '';

		$json = wp_json_encode( $map );
		if ( false === $json || '' === $json ) {
			// Prüfer-Fund (2026-10-05): ungültiges UTF-8 o. Ä. würde hier `false` liefern und das
			// ganze Feld leeren. Ehrlich abbrechen statt den Pack stumm zu zerstören.
			return false;
		}
		$data->wi_approved_texts_json = $json;
		$new                          = maybe_serialize( $data );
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
 * Aus einer flachen Quelle (Kampagnen-Objekt ODER generierte Vorlage) die Einheiten bauen.
 *
 * Es werden NUR Felder uebernommen, die wirklich Inhalt haben. Mit `$only_keys` laesst sich auf
 * genau die Felder einschraenken, die in einem Schreibvorgang angefasst wurden — dann bleibt jede
 * andere Einheit Wort fuer Wort stehen (Schritt 5 des Bauplans).
 *
 * @param mixed         $src       Kampagnen-Objekt oder Vorlage-Array.
 * @param string        $title     Optionaler Titel (sonst aus der Quelle).
 * @param string[]|null $only_keys Nur diese Feldnamen uebernehmen (null = alle).
 * @return array Einheiten.
 */
function wi_approved_texts_units_from_source( $src, $title = '', $only_keys = null ) {
	if ( is_object( $src ) ) {
		$src = get_object_vars( $src );
	}
	if ( ! is_array( $src ) ) {
		return array();
	}
	$only = null;
	if ( is_array( $only_keys ) ) {
		$only = array();
		foreach ( $only_keys as $key ) {
			$only[ (string) $key ] = 1;
		}
	}
	$want = function ( $key ) use ( $only ) {
		return ( null === $only ) || isset( $only[ $key ] );
	};
	$get = function ( $key ) use ( $src ) {
		return ( isset( $src[ $key ] ) && is_scalar( $src[ $key ] ) ) ? (string) $src[ $key ] : '';
	};

	$units = array();

	if ( $want( 'webinarURLName2' ) || $want( 'appname' ) ) {
		$t = trim( (string) $title );
		if ( '' === $t ) {
			$t = trim( $get( 'webinarURLName2' ) );
		}
		if ( '' === $t ) {
			$t = trim( $get( 'appname' ) );
		}
		if ( '' !== $t ) {
			$units['title'] = $t;
		}
	}

	$reg = array();
	if ( ( $want( 'cd_headline' ) || $want( 'lp_main_headline' ) ) ) {
		$h = trim( $get( 'lp_main_headline' ) );
		if ( '' === $h ) {
			$h = trim( $get( 'cd_headline' ) );
		}
		if ( '' !== $h ) {
			$reg['headline'] = $h;
		}
	}
	if ( $want( 'webinar_desc' ) && '' !== trim( $get( 'webinar_desc' ) ) ) {
		$reg['description'] = $get( 'webinar_desc' );
	}
	// registration_bullets intentionally NOT a source key: the bullets are not part of the approval
	// preview (approval_preview_fields = email_signup_sbj/body, cd_headline, webinar_desc) and are
	// not a campaign field — they live in the landing-page content. Prüfer-Fund 2026-10-05: the old
	// key was a phantom and left the axis dead. A future real source can re-add it here.
	if ( ! empty( $reg ) ) {
		$units['registration'] = $reg;
	}

	$mails = array();
	if ( $want( 'email_signup_sbj' ) || $want( 'email_signup_body' ) ) {
		$mail = array();
		if ( $want( 'email_signup_sbj' ) && '' !== trim( $get( 'email_signup_sbj' ) ) ) {
			$mail['subject'] = $get( 'email_signup_sbj' );
		}
		if ( $want( 'email_signup_body' ) && '' !== trim( $get( 'email_signup_body' ) ) ) {
			$mail['body'] = $get( 'email_signup_body' );
		}
		if ( ! empty( $mail ) ) {
			$mails['signup'] = $mail;
		}
	}
	for ( $i = 1; $i <= 5; $i++ ) {
		$sbj_key  = 'email_notiff_sbj_' . $i;
		$body_key = 'email_notiff_body_' . $i;
		if ( ! $want( $sbj_key ) && ! $want( $body_key ) ) {
			continue;
		}
		$mail = array();
		if ( $want( $sbj_key ) && '' !== trim( $get( $sbj_key ) ) ) {
			$mail['subject'] = $get( $sbj_key );
		}
		if ( $want( $body_key ) && '' !== trim( $get( $body_key ) ) ) {
			$mail['body'] = $get( $body_key );
		}
		if ( ! empty( $mail ) ) {
			$mails[ (string) $i ] = $mail;
		}
	}
	if ( ! empty( $mails ) ) {
		$units['mails'] = $mails;
	}

	return $units;
}

/**
 * Nach einem Schreibvorgang nur die angefassten Text-Einheiten nachziehen.
 *
 * Wird aus dem Schreib-Trichter (persist_and_verify_campaign) und dem Mail-Hintergrundlauf
 * gerufen. Beruehrt NICHTS, wenn keine Text-Achse angefasst wurde.
 *
 * @param int         $campaign_id Kampagne.
 * @param string[]    $keys        In diesem Vorgang geschriebene Feldnamen.
 * @param object|null $data        Frisches Kampagnen-Objekt (sonst wird es frisch gelesen).
 * @return bool
 */
function wi_approved_texts_sync_fields( $campaign_id, $keys, $data = null ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return false;
	}
	$keys = is_array( $keys ) ? array_map( 'strval', $keys ) : array();
	if ( empty( array_intersect( $keys, wi_approved_texts_sync_field_keys() ) ) ) {
		return false;
	}
	if ( ! is_object( $data ) ) {
		$data = function_exists( 'wi_launch_kit_campaign_fresh' ) ? wi_launch_kit_campaign_fresh( $campaign_id ) : null;
	}
	if ( ! is_object( $data ) ) {
		return false;
	}
	$units = wi_approved_texts_units_from_source( $data, '', $keys );
	if ( empty( $units ) ) {
		return false;
	}
	return wi_approved_texts_store( $campaign_id, $units );
}

/**
 * Die freigegebenen Texte in der Form, die das Faktenpanel braucht.
 *
 * Wird von wi_agent_facts_from_campaign() unter facts.approved_texts mitgegeben — die EINE
 * Leseweise fuer Seitenleiste und Backend-Agent. `invitation_ref` wird frisch berechnet, damit es
 * nicht veraltet, wenn die Einladungstexte erst nach dem Bau entstehen.
 *
 * @param int $campaign_id Kampagne.
 * @return array{title?:string,registration?:array,mails?:array,invitation_ref?:bool,built_at?:int} Leer, wenn nichts da.
 */
function wi_approved_texts_for_facts( $campaign_id ) {
	$map = wi_approved_texts_get( $campaign_id );
	if ( ! is_array( $map ) ) {
		return array();
	}
	$out = array();
	if ( ! empty( $map['title'] ) ) {
		$out['title'] = (string) $map['title'];
	}
	if ( ! empty( $map['registration'] ) && is_array( $map['registration'] ) ) {
		$out['registration'] = $map['registration'];
	}
	if ( ! empty( $map['mails'] ) && is_array( $map['mails'] ) ) {
		$out['mails'] = $map['mails'];
	}
	if ( ! empty( $map['built_at'] ) ) {
		$out['built_at'] = (int) $map['built_at'];
	}
	// Hinweis, ob es zu dieser Kampagne schon Einladungstexte je Kanal gibt. Frisch berechnet,
	// nie im Speicher eingefroren.
	if ( function_exists( 'wi_invite_texts_get' ) ) {
		$invite = wi_invite_texts_get( $campaign_id );
		if ( is_array( $invite ) && ! empty( $invite['channels'] ) ) {
			$out['invitation_ref'] = true;
		}
	}
	if ( empty( $out['title'] ) && empty( $out['registration'] ) && empty( $out['mails'] ) ) {
		return array();
	}
	return $out;
}

/**
 * Dieselben freigegebenen Texte, aber auf ein Turn-Budget gedeckelt — NUR fuer die Agenten-Fakten.
 *
 * Prüfer-Fund MITTEL (2026-10-05): `wi_approved_texts_for_facts()` ist die EINE Quelle fuer
 * Seitenleiste UND Agent. Ein Deckel dort kuerzte auch die Anzeige — der Host kopierte dann
 * gekuerzten Text. Deshalb: das Panel bekommt den VOLLEN Pack (for_facts), der Agent diese
 * gedeckelte Kopie. Der gespeicherte Pack wird nie angetastet.
 *
 * @param array $full Volle Fakten-Form aus wi_approved_texts_for_facts().
 * @param int   $budget Gesamtbudget in Bytes.
 * @return array
 */
function wi_approved_texts_for_turn( $full, $budget = 40000 ) {
	if ( ! is_array( $full ) || empty( $full ) ) {
		return is_array( $full ) ? $full : array();
	}
	$size = function ( $v ) { return strlen( (string) wp_json_encode( $v, JSON_UNESCAPED_UNICODE ) ); };
	if ( $size( $full ) <= $budget ) {
		return $full;
	}
	$out = $full;
	// 1) Mail-Ruempfe (body) auf 1200 Zeichen, dann Betreff/Heading.
	if ( ! empty( $out['mails'] ) && is_array( $out['mails'] ) ) {
		foreach ( $out['mails'] as $slot => $mail ) {
			if ( ! is_array( $mail ) ) {
				continue;
			}
			foreach ( array( 'body', 'heading', 'subject' ) as $f ) {
				if ( isset( $mail[ $f ] ) && is_string( $mail[ $f ] ) && mb_strlen( $mail[ $f ] ) > 1200 ) {
					$out['mails'][ $slot ][ $f ] = mb_substr( $mail[ $f ], 0, 1200 ) . '…';
				}
			}
			if ( $size( $out ) <= $budget ) {
				return $out;
			}
		}
	}
	// 2) Registrierungs-Beschreibung auf 3000 Zeichen.
	if ( ! empty( $out['registration'] ) && is_array( $out['registration'] )
		&& isset( $out['registration']['description'] ) && is_string( $out['registration']['description'] )
		&& mb_strlen( $out['registration']['description'] ) > 3000 ) {
		$out['registration']['description'] = mb_substr( $out['registration']['description'], 0, 3000 ) . '…';
	}
	return $out;
}
