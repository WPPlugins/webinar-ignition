<?php
/**
 * WebinarIgnition — Einladungstexte (F1–F4, THEMA-wi-einladungstexte-speichern-verbessern).
 *
 * WAS HIER ENTSTEHT UND WARUM
 *
 * Der Gastgeber erzeugt im Backend-Agenten (oder bekommt vom Frontend-Prompter) Einladungstexte
 * fuer die Kanaele, auf denen er seine Leute wirklich erreicht: WhatsApp, E-Mail, Instagram, …
 * Bisher gingen die abgesegneten Texte verloren — der eine Handoff-Text
 * (`facts.accepted_invitation`) war fluechtig, und das Launch-Kit (`wi_launch_kit_json`) speichert
 * nur die VIER MAIL-SORTEN eines EINZIGEN Kanals, gebaut allein beim Create.
 *
 * Diese Datei legt einen eigenen, dauerhaften Speicherort je Webinar an: `wi_invite_texts_json`,
 * strukturiert je KANAL und je SORTE (Ankündigung/Neugier/Letzte Erinnerung/Verpasst). Nur
 * abgesegnete Texte landen hier. Schreiben duerfen der Backend-Agent (via Tool
 * `wi_write_invite_texts` im Kernel) und diese Helfer — gelesen wird ueber
 * `wi_agent_facts_from_campaign()` (facts.invite_texts), das Faktenpanel und die Dashboard-
 * Anzeige.
 *
 * KANAL-ACHSE: dasselbe Vokabular wie der Prompter und das Launch-Kit
 * (list · personal · facebook · whatsapp · instagram · linkedin · telegram · youtube). 'list'
 * ist die E-Mail-Liste — der einzige Kanal, den WebinarIgnition selbst automatisieren kann;
 * bei allen anderen ist die vierte Sorte "Missed it" manuell schickbar (E7).
 *
 * SPEICHERFORM `wi_invite_texts_json`:
 *   { "v":1, "built_at":<ts>, "plugin_ver":"…", "main_channel":"whatsapp",
 *     "channels": { "whatsapp": { "announcement":{"subject":"…","body":"…"}, … }, "list": {…} } }
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Die Kanal-Schluessel, fuer die Einladungstexte erzeugt/gespeichert werden.
 *
 * Dieselbe Wortliste wie wi_launch_kit_channels() (dort liegt die eine Wahrheit). Diese Funktion
 * ist nur ein stabiler Zugriffspunkt fuer diese Datei, damit sie auch dann funktioniert, wenn
 * das Launch-Kit einmal nicht geladen ist.
 *
 * @return array<string,string>
 */
function wi_invite_texts_channels() {
	if ( function_exists( 'wi_launch_kit_channels' ) ) {
		return wi_launch_kit_channels();
	}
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
 * Die vier Einladungssorten, in der Reihenfolge, in der sie verschickt werden.
 *
 * @return array<string,string>
 */
function wi_invite_texts_kinds() {
	if ( function_exists( 'wi_launch_kit_invitation_kinds' ) ) {
		return wi_launch_kit_invitation_kinds();
	}
	return array(
		'announcement' => __( 'Announcement', 'webinar-ignition' ),
		'curiosity'    => __( 'Curiosity', 'webinar-ignition' ),
		'last_call'    => __( 'Last call', 'webinar-ignition' ),
		'missed_it'    => __( 'Missed it', 'webinar-ignition' ),
	);
}

/**
 * Ist der Kanal einer, den WebinarIgnition selbst automatisieren kann?
 *
 * E7 (Tobias 2026-09-09): die vierte Sorte "Missed it" ist bei Nicht-Mail-Kanaelen (WhatsApp,
 * Instagram, …) nur manuell schickbar — WebinarIgnition verschickt selbst nur die E-Mail-Liste.
 *
 * @param string $channel Kanal-Schluessel.
 * @return bool
 */
function wi_invite_texts_channel_is_automated( $channel ) {
	return 'list' === (string) $channel;
}

/**
 * Kanal-Schluessel normalisieren (dieselbe Logik wie das Launch-Kit).
 *
 * @param mixed $raw Rohwert.
 * @return string Bekannter Schluessel oder '' wenn unerkannt.
 */
function wi_invite_texts_normalize_channel( $raw ) {
	if ( function_exists( 'wi_launch_kit_normalize_channel' ) ) {
		return wi_launch_kit_normalize_channel( $raw );
	}
	if ( ! is_string( $raw ) ) {
		return '';
	}
	$c     = strtolower( trim( $raw ) );
	$known = wi_invite_texts_channels();
	if ( isset( $known[ $c ] ) ) {
		return $c;
	}
	if ( in_array( $c, array( 'email', 'emails', 'e-mail', 'mail', 'liste', 'newsletter' ), true ) ) {
		return 'list';
	}
	foreach ( array_keys( $known ) as $key ) {
		if ( false !== strpos( $c, $key ) ) {
			return $key;
		}
	}
	return '';
}

/**
 * Lesbare Kanal-Bezeichnung.
 *
 * @param string $channel Kanal-Schluessel.
 * @return string
 */
function wi_invite_texts_channel_label( $channel ) {
	$known = wi_invite_texts_channels();
	return isset( $known[ $channel ] ) ? $known[ $channel ] : (string) $channel;
}

/**
 * Die gespeicherten Einladungstexte einer Kampagne.
 *
 * @param int $campaign_id Kampagne.
 * @return array|null Map {main_channel, channels:{channel:{kind:{subject,body}}}, …} oder null.
 */
function wi_invite_texts_get( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 || ! function_exists( 'wi_launch_kit_campaign' ) ) {
		return null;
	}
	$data = wi_launch_kit_campaign( $campaign_id );
	if ( ! $data || empty( $data->wi_invite_texts_json ) ) {
		return null;
	}
	$map = json_decode( (string) $data->wi_invite_texts_json, true );
	return is_array( $map ) ? $map : null;
}

/**
 * Die vier Sorten EINES Kanals.
 *
 * @param int    $campaign_id Kampagne.
 * @param string $channel     Kanal-Schluessel.
 * @return array<string,array{subject:string,body:string}> Leer, wenn nichts gespeichert ist.
 */
function wi_invite_texts_get_channel( $campaign_id, $channel ) {
	$map = wi_invite_texts_get( $campaign_id );
	if ( ! is_array( $map ) || empty( $map['channels'][ $channel ] ) || ! is_array( $map['channels'][ $channel ] ) ) {
		return array();
	}
	return $map['channels'][ $channel ];
}

/**
 * Eingehende Sorten auf die vier bekannten Schluessel begrenzen und bereinigen.
 *
 * @param mixed $raw Roher Kinds-Eingang ({kind:{subject,body},…}).
 * @return array<string,array{subject:string,body:string}>
 */
function wi_invite_texts_sanitize_kinds( $raw ) {
	$kinds = wi_invite_texts_kinds();
	$out   = array();
	if ( ! is_array( $raw ) ) {
		return $out;
	}
	foreach ( $raw as $kind => $entry ) {
		$kind = sanitize_key( (string) $kind );
		if ( ! isset( $kinds[ $kind ] ) ) {
			continue;
		}
		$entry   = is_array( $entry ) ? $entry : array();
		$subject = isset( $entry['subject'] ) ? sanitize_text_field( (string) $entry['subject'] ) : '';
		$body    = isset( $entry['body'] ) ? sanitize_textarea_field( (string) $entry['body'] ) : '';
		// Ein Kanal-Text ohne Inhalt ist kein abgesegneter Text — nicht speichern.
		if ( '' === $subject && '' === $body ) {
			continue;
		}
		$out[ $kind ] = array(
			'subject' => $subject,
			'body'    => $body,
		);
	}
	return $out;
}

/**
 * EINEN Kanal in den Speicherort einschreiben — die anderen Kanaele bleiben stehen.
 *
 * Nur abgesegnete Texte landen hier. Der Schreibweg liest die Kampagne FRISCH, verschmilzt den
 * Kanal und schreibt mit Byte-Waechter (`CAST( option_value AS BINARY )`) zurueck — dieselbe
 * Machart wie wi_launch_kit_write_campaign_field(), aber mit Re-Merge in JEDEM Retry. Schreibt
 * ein zweiter Prozess gleichzeitig einen ANDEREN Kanal, uebernimmt der naechste Versuch dessen
 * Stand und fuegt den eigenen Kanal hinzu — kein verlorener Lauf.
 *
 * @param int         $campaign_id  Kampagne.
 * @param string      $channel      Kanal-Schluessel.
 * @param array       $kinds        Die vier Sorten ({kind:{subject,body},…}).
 * @param string|null $main_channel Optional: Hauptkanal setzen ('' = unveraendert lassen).
 * @return bool
 */
function wi_invite_texts_upsert_channel( $campaign_id, $channel, $kinds, $main_channel = null ) {
	$campaign_id = absint( $campaign_id );
	$channel     = wi_invite_texts_normalize_channel( $channel );
	if ( $campaign_id < 1 || '' === $channel ) {
		return false;
	}
	$clean = wi_invite_texts_sanitize_kinds( $kinds );
	if ( empty( $clean ) ) {
		return false;
	}
	$main = ( null === $main_channel ) ? '' : wi_invite_texts_normalize_channel( $main_channel );
	return wi_invite_texts_merge_write_channel( $campaign_id, $channel, $clean, $main, false );
}

/**
 * EINEN Kanal aus dem Speicherort entfernen.
 *
 * @param int    $campaign_id Kampagne.
 * @param string $channel     Kanal-Schluessel.
 * @return bool
 */
function wi_invite_texts_delete_channel( $campaign_id, $channel ) {
	$campaign_id = absint( $campaign_id );
	$channel     = wi_invite_texts_normalize_channel( $channel );
	if ( $campaign_id < 1 || '' === $channel ) {
		return false;
	}
	return wi_invite_texts_merge_write_channel( $campaign_id, $channel, array(), '', true );
}

/**
 * Der waechter-gestuetzte Schreibkern: frisch lesen, Kanal verschmelzen/entfernen, zurueck.
 *
 * @param int    $campaign_id  Kampagne.
 * @param string $channel      Kanal-Schluessel.
 * @param array  $clean        Bereinigte Sorten (bei $delete leer).
 * @param string $main         Normalisierter Hauptkanal oder '' (unveraendert).
 * @param bool   $delete       True = Kanal entfernen statt schreiben.
 * @return bool
 */
function wi_invite_texts_merge_write_channel( $campaign_id, $channel, $clean, $main, $delete ) {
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

		$map = ( ! empty( $data->wi_invite_texts_json ) ) ? json_decode( (string) $data->wi_invite_texts_json, true ) : null;
		if ( ! is_array( $map ) || ! isset( $map['channels'] ) || ! is_array( $map['channels'] ) ) {
			$map = array(
				'v'            => 1,
				'channels'     => array(),
				'main_channel' => '',
			);
		}
		if ( $delete ) {
			unset( $map['channels'][ $channel ] );
			if ( isset( $map['main_channel'] ) && (string) $map['main_channel'] === (string) $channel ) {
				$map['main_channel'] = '';
			}
		} else {
			$map['channels'][ $channel ] = $clean;
			if ( '' !== $main ) {
				$map['main_channel'] = $main;
			}
		}
		$map['v']          = 1;
		$map['built_at']   = time();
		$map['plugin_ver'] = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '';

		$data->wi_invite_texts_json = wp_json_encode( $map );
		$new                        = maybe_serialize( $data );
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
 * Die abgesegneten Einladungstexte in der Form, die das Faktenpanel braucht.
 *
 * Wird von wi_agent_facts_from_campaign() unter facts.invite_texts mitgegeben — die EINE
 * Leseweise fuer Frontend (Panel-Untermenue) und Backend-Agent.
 *
 * @param int $campaign_id Kampagne.
 * @return array<string,mixed> {main_channel, channels:{channel:{kind:{subject,body}}}} — leer, wenn nichts da.
 */
function wi_invite_texts_for_facts( $campaign_id ) {
	$map = wi_invite_texts_get( $campaign_id );
	if ( ! is_array( $map ) || empty( $map['channels'] ) || ! is_array( $map['channels'] ) ) {
		return array();
	}
	// Uebersetzte Kanal-Bezeichnungen mitgeben, damit das Panel in der Profil-Sprache des
	// Gastgebers spricht (§35) statt auf hartcodierte englische Namen zurueckzufallen.
	$labels = array();
	foreach ( array_keys( $map['channels'] ) as $ch ) {
		$labels[ (string) $ch ] = wi_invite_texts_channel_label( (string) $ch );
	}
	$out = array(
		'main_channel' => isset( $map['main_channel'] ) ? (string) $map['main_channel'] : '',
		'channels'     => $map['channels'],
		'labels'       => $labels,
	);
	return $out;
}

/**
 * E4 — die Dashboard-Webinar-Edit-Anzeige: je Kanal die abgesegneten Texte.
 *
 * Wird aus dem Overview-Tab (UI/app/tab1.php) gerufen und rendert eine kompakte, nur-lesbare
 * Liste. Leer-Zustand bleibt freundlich und kurz — kein Text, kein Drama.
 *
 * @param int $campaign_id Kampagne.
 * @return void
 */
function wi_invite_texts_render_dashboard_block( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return;
	}
	$map = wi_invite_texts_get( $campaign_id );
	if ( ! is_array( $map ) || empty( $map['channels'] ) || ! is_array( $map['channels'] ) ) {
		return;
	}
	$kinds = wi_invite_texts_kinds();
	echo '<div class="wi-invite-texts-dash">';
	echo '<h2 style="margin-top:24px;">' . esc_html__( 'Invitation texts', 'webinar-ignition' ) . '</h2>';
	echo '<p class="description">' . esc_html__( 'The invitation texts you approved for each channel.', 'webinar-ignition' ) . '</p>';
	foreach ( $map['channels'] as $channel => $entries ) {
		if ( ! is_array( $entries ) ) {
			continue;
		}
		$is_main = ( isset( $map['main_channel'] ) && (string) $map['main_channel'] === (string) $channel );
		echo '<div class="wi-invite-texts-dash__channel" style="margin:14px 0 0;padding:12px 14px;border:1px solid #dcdcde;border-radius:4px;background:#fff;">';
		echo '<h3 style="margin:0 0 6px;">' . esc_html( wi_invite_texts_channel_label( (string) $channel ) );
		if ( $is_main ) {
			echo ' <span style="font-size:11px;font-weight:600;background:#2271b1;color:#fff;padding:2px 8px;border-radius:3px;margin-left:6px;vertical-align:middle;">' . esc_html__( 'Main channel', 'webinar-ignition' ) . '</span>';
		}
		echo '</h3>';

		// QR for this channel's short tracking link. The host drops the SVG next to the text into
		// Canva or another design tool. Built in the browser (assets/wi-short-link-qr.js) from the
		// short URL, with the site icon centred.
		if ( function_exists( 'wi_short_link_find_for_campaign' ) ) {
			$wi_qr_link = wi_short_link_find_for_campaign( $campaign_id, (string) $channel );
			if ( ! $wi_qr_link && function_exists( 'wi_short_link_create' ) ) {
				$wi_qr_created = wi_short_link_create( $campaign_id, array( 'channel' => (string) $channel ) );
				if ( ! is_wp_error( $wi_qr_created ) && ! empty( $wi_qr_created['code'] ) && function_exists( 'wi_short_link_resolve' ) ) {
					$wi_qr_link = wi_short_link_resolve( (string) $wi_qr_created['code'] );
				}
			}
			if ( $wi_qr_link && ! empty( $wi_qr_link->code ) ) {
				$wi_qr_url  = home_url( '/' . $wi_qr_link->code );
				$wi_qr_logo = function_exists( 'wi_short_link_logo_data_uri' ) ? wi_short_link_logo_data_uri() : '';
				echo '<div class="wi-invite-qr" data-wi-qr-url="' . esc_attr( $wi_qr_url ) . '" data-wi-qr-logo="' . esc_attr( $wi_qr_logo ) . '" style="display:flex;align-items:center;gap:14px;margin:10px 0 0;padding:10px 12px;background:#f6f7f7;border-radius:4px;">';
				echo '<div class="wi-invite-qr__code" style="flex:0 0 auto;width:120px;height:120px;background:#fff;border:1px solid #dcdcde;border-radius:4px;"></div>';
				echo '<div class="wi-invite-qr__meta">';
				echo '<div style="font-size:12px;font-weight:600;color:#1d2327;margin-bottom:4px;">' . esc_html__( 'QR code for this channel', 'webinar-ignition' ) . '</div>';
				echo '<code style="font-size:12px;color:#50575e;">' . esc_html( $wi_qr_url ) . '</code>';
				echo '<div style="margin-top:8px;"><button type="button" class="button button-secondary wi-invite-qr__dl">' . esc_html__( 'Download SVG', 'webinar-ignition' ) . '</button></div>';
				echo '</div>';
				echo '</div>';
			}
		}

		foreach ( $kinds as $kind => $label ) {
			if ( empty( $entries[ $kind ] ) ) {
				continue;
			}
			$entry = $entries[ $kind ];
			$manual = ( 'missed_it' === $kind && ! wi_invite_texts_channel_is_automated( (string) $channel ) );
			echo '<div style="margin:8px 0 0;padding-top:8px;border-top:1px dotted #e2e2e2;">';
			echo '<strong>' . esc_html( $label );
			if ( $manual ) {
				echo ' <span style="font-size:11px;font-weight:500;background:#f0f0f1;color:#646970;padding:1px 6px;border-radius:3px;margin-left:4px;">' . esc_html__( 'manual', 'webinar-ignition' ) . '</span>';
			}
			echo '</strong>';
			if ( ! empty( $entry['subject'] ) ) {
				echo '<p style="margin:4px 0 0;color:#1d2327;">' . esc_html( $entry['subject'] ) . '</p>';
			}
			if ( ! empty( $entry['body'] ) ) {
				echo '<p style="margin:2px 0 0;color:#50575e;white-space:pre-wrap;">' . esc_html( $entry['body'] ) . '</p>';
			}
			echo '</div>';
		}
		echo '</div>';
	}
	echo '</div>';
}
