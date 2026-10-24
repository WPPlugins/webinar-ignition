<?php
/**
 * Teilnehmer-Standardtexte (Labels) in der Kampagnen-Sprache — zur Laufzeit statt eingefroren.
 *
 * DAS PROBLEM (gemessen, Tobias 2026-10-03):
 * Die Registrierungs- und Danke-Seiten sind WordPress-Seiten (Gutenberg/legacy), deren feste
 * Beschriftungen EINMALIG beim Anlegen in den SEITENINHALT (DB) geschrieben wurden — über
 * `inc/wi-template-manager.php` (`webinarignition_get_ty_default_page_markup()`), die
 * Registrierungs-Vorlagen (`templates/registration/template-*.php`) und historische LP-Vorlagen.
 * Beim Schreiben galten die damals aktiven Übersetzungen (oft Englisch, weil die Seite unter der
 * Seitensprache gebaut wurde). Danach werden diese Wörter nie wieder übersetzt: auf einer deutschen
 * Kampagne steht mitten im deutschen Satz „Session:", „Host:", „Your join link:", „Please fill the
 * required fields *" — gemischte Sprache, obwohl die deutsche Übersetzung in der `.mo` liegt.
 *
 * DIE LÖSUNG — zwei Wege, ein Prinzip „zur Laufzeit übersetzen, nicht einfrieren":
 *
 *  Weg A (Zukunft): `[wi_label key="…"]` — die Vorlage schreibt KEINEN fertigen Text mehr in den
 *  Inhalt, sondern den Shortcode. Der Shortcode löst bei jedem Aufruf die Übersetzung der
 *  Kampagnen-Sprache auf. Neue Seiten können so nie wieder einfrieren.
 *
 *  Weg B (Bestand): `wi_localize_participant_default_labels()` ersetzt beim Rendern die bekannten
 *  englischen Standard-Beschriftungen im Seiteninhalt durch die Übersetzung der Kampagnen-Sprache.
 *  Nur ein EXAKTER Treffer wird getauscht — eigener Text des Hosts bleibt unangetastet (dasselbe
 *  Muster wie `wi_is_builtin_default_privacy_label()` / `wi_build_consent_label_html()` in
 *  `inc/Functions/extra_functions.php`).
 *
 * Beide Wege nutzen den vorhandenen Locale-Arm
 * `WebinarignitionManager::webinarignition_arm_participant_campaign_locale()`.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! function_exists( 'wi_participant_default_labels' ) ) {
	/**
	 * Die bekannten Standard-Beschriftungen der Teilnehmer-Flächen.
	 *
	 * `text`    = der englische Quelltext, genau so, wie er in den Seitenspeicher geschrieben wurde.
	 * `context` = der gettext-Kontext, mit dem das Frontend denselben Text auflöst (`''` = kein Kontext).
	 * `compose` = optional: die Live-Fläche setzt die Beschriftung aus Wort + Zeichen zusammen
	 *             (`_x('Session','user_journey') . ':'` in ty-ticket-webinar.php). Dann entspricht
	 *             die Ausgabe exakt der frisch gerenderten Seite — auch wenn für die zusammengesetzte
	 *             Form kein eigener Katalog-Eintrag existiert.
	 * `strict`  = true: die kurze Beschriftung wird nur direkt hinter einem `>` getauscht (z. B.
	 *             `<strong>Session:</strong>`), damit mitten im Satz stehende Wörter wie
	 *             „Webinar Session:" NICHT getroffen werden. Lange, eindeutige Sätze brauchen das nicht.
	 * `html`    = true: die Auflösung enthält Markup und wird ungefiltert ausgegeben.
	 *
	 * @return array<string, array{text:string, context:string, compose?:array{msgid:string,suffix:string}, strict?:bool, html?:bool}>
	 */
	function wi_participant_default_labels() {
		return array(
			'session'         => array(
				'text'    => 'Session:',
				'context' => 'user_journey',
				'compose' => array( 'msgid' => 'Session', 'suffix' => ':' ),
				'strict'  => true,
			),
			'date'            => array(
				'text'    => 'Date:',
				'context' => '',
				'strict'  => true,
			),
			'host'            => array(
				'text'    => 'Host:',
				'context' => 'user_journey',
				'compose' => array( 'msgid' => 'Host', 'suffix' => ':' ),
				'strict'  => true,
			),
			'join_link'       => array(
				'text'    => 'Your join link:',
				'context' => 'user_journey',
			),
			'bookmark'        => array(
				'text'    => 'Bookmark this page so you can find your link easily on the day.',
				'context' => 'user_journey',
			),
			'calendar_hint'   => array(
				'text'    => 'Add this to your calendar so you do not miss the start:',
				'context' => '',
			),
			'registered'      => array(
				'text'    => 'You are registered. We are glad you are joining us',
				'context' => 'user_journey',
			),
			'everything'      => array(
				'text'    => 'Everything you need is below. Save your link and add the date to your calendar.',
				'context' => 'user_journey',
			),
			'starts_in'       => array(
				'text'    => 'Webinar Starts In:',
				'context' => 'user_journey',
			),
			'required_fields' => array(
				'text'    => 'Please fill the required fields *',
				'context' => '',
			),
			'privacy_note'    => array(
				// The line under the registration form. It is baked into a page as finished words
				// when the page is built (wi_registration_content_apply_privacy_note), so a page
				// created while English was active keeps the English sentence (measured live
				// 2026-10-05, Michael: page 290 carried the English line on a de_DE campaign).
				// Rendering-time replacement of the exact stored default keeps it in the webinar
				// language like every other standard label.
				'text'    => 'Your details stay private. We only use them for your link and reminders.',
				'context' => 'user_journey',
			),
			'looking_forward' => array(
				'text'    => '<h3>Looking Forward To Seeing You</h3><p>An email is being sent to you with all the information.</p>',
				'context' => 'user_journey',
				'html'    => true,
			),
		);
	}
}

if ( ! function_exists( 'wi_participant_label_override_field' ) ) {
	/**
	 * Der Feldname auf dem Kampagnen-Objekt, der die Label-Overrides haelt.
	 *
	 * Eine Zeile JSON (`{"required_fields":"…"}`) — dasselbe Muster wie `wi_invite_texts_json`:
	 * pro Kampagne, keine neue Tabelle, kein globaler Options-Schluessel. Bei einem Rebuild der
	 * Kampagne bleibt ein eigenes Feld erhalten; die Uebersetzung bleibt der Fallback.
	 *
	 * @return string
	 */
	function wi_participant_label_override_field() {
		return 'wi_label_overrides_json';
	}
}

if ( ! function_exists( 'wi_participant_label_overrides' ) ) {
	/**
	 * Die Label-Overrides EINER Kampagne als `key => value`.
	 *
	 * Es werden nur Schluessel aus `wi_participant_default_labels()` zurueckgegeben und nur
	 * nicht-leere Werte; alles andere faellt weg. Das Ergebnis wird je Kampagne statisch
	 * zwischengespeichert (ein Render-Lauf liest viele Labels).
	 *
	 * @param int $webinar_id Kampagnen-ID.
	 * @return array<string,string>
	 */
	function wi_participant_label_overrides( $webinar_id ) {
		$webinar_id = (int) $webinar_id;
		if ( $webinar_id < 1 ) {
			return array();
		}
		if ( ! isset( $GLOBALS['wi_participant_label_overrides_cache'] ) || ! is_array( $GLOBALS['wi_participant_label_overrides_cache'] ) ) {
			$GLOBALS['wi_participant_label_overrides_cache'] = array();
		}
		if ( isset( $GLOBALS['wi_participant_label_overrides_cache'][ $webinar_id ] ) ) {
			return $GLOBALS['wi_participant_label_overrides_cache'][ $webinar_id ];
		}

		$map   = array();
		$field = wi_participant_label_override_field();
		if ( class_exists( 'WebinarignitionManager' ) ) {
			$data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
			if ( is_object( $data ) && isset( $data->{$field} ) && is_string( $data->{$field} ) && '' !== trim( $data->{$field} ) ) {
				$decoded = json_decode( (string) $data->{$field}, true );
				if ( is_array( $decoded ) ) {
					$labels = wi_participant_default_labels();
					foreach ( $decoded as $label_key => $label_value ) {
						$label_key = sanitize_key( (string) $label_key );
						if ( ! isset( $labels[ $label_key ] ) || ! is_scalar( $label_value ) ) {
							continue;
						}
						$label_value = (string) $label_value;
						if ( '' === trim( $label_value ) ) {
							continue;
						}
						$map[ $label_key ] = $label_value;
					}
				}
			}
		}

		$GLOBALS['wi_participant_label_overrides_cache'][ $webinar_id ] = $map;
		return $map;
	}
}

if ( ! function_exists( 'wi_participant_label_overrides_flush' ) ) {
	/**
	 * Den Override-Zwischenspeicher leeren (0 = alle) — nach jedem Schreibvorgang.
	 *
	 * @param int $webinar_id Kampagnen-ID oder 0 fuer alle.
	 * @return void
	 */
	function wi_participant_label_overrides_flush( $webinar_id = 0 ) {
		if ( ! isset( $GLOBALS['wi_participant_label_overrides_cache'] ) || ! is_array( $GLOBALS['wi_participant_label_overrides_cache'] ) ) {
			return;
		}
		$webinar_id = (int) $webinar_id;
		if ( $webinar_id > 0 ) {
			unset( $GLOBALS['wi_participant_label_overrides_cache'][ $webinar_id ] );
			return;
		}
		$GLOBALS['wi_participant_label_overrides_cache'] = array();
	}
}

if ( ! function_exists( 'wi_participant_label_write_overrides' ) ) {
	/**
	 * Die Override-Map EINER Kampagne schreiben (leere Map loescht das Feld).
	 *
	 * Byte-Waechter wie `wi_invite_texts_merge_write_channel()`: erst frisch aus der Options-Zeile
	 * lesen, dann lesend-vergleichend schreiben (`CAST( option_value AS BINARY )`) — eine parallele
	 * Aenderung am selben Objekt geht dabei nicht verloren. `updated_option` flusht den
	 * Kampagnen-Cache (WebinarignitionManager::webinarignition_flush_webinar_data_cache).
	 *
	 * @param int                $webinar_id Kampagnen-ID.
	 * @param array<string,string> $map      key => value.
	 * @return bool True, wenn geschrieben (oder nichts zu tun war).
	 */
	function wi_participant_label_write_overrides( $webinar_id, $map ) {
		global $wpdb;
		$webinar_id = (int) $webinar_id;
		if ( $webinar_id < 1 || ! is_array( $map ) ) {
			return false;
		}

		$labels = wi_participant_default_labels();
		$clean  = array();
		foreach ( $map as $label_key => $label_value ) {
			$label_key = sanitize_key( (string) $label_key );
			if ( ! isset( $labels[ $label_key ] ) || ! is_scalar( $label_value ) ) {
				continue;
			}
			$label_value = (string) $label_value;
			if ( '' === trim( $label_value ) ) {
				continue;
			}
			$clean[ $label_key ] = $label_value;
		}
		ksort( $clean );
		$json = empty( $clean ) ? '' : wp_json_encode( $clean );

		$field = wi_participant_label_override_field();
		$name  = 'webinarignition_campaign_' . $webinar_id;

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

			if ( '' === $json ) {
				unset( $data->{$field} );
			} else {
				$data->{$field} = $json;
			}
			$new = maybe_serialize( $data );
			if ( (string) $new === (string) $raw ) {
				wi_participant_label_overrides_flush( $webinar_id );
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
				if ( function_exists( 'wi_launch_kit_forget_campaign_caches' ) ) {
					wi_launch_kit_forget_campaign_caches( $name );
				}
				do_action( 'updated_option', $name, $old, $data );
				wi_participant_label_overrides_flush( $webinar_id );
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_get_participant_default_label' ) ) {
	/**
	 * Eine Standard-Beschriftung in der gerade aktiven (Kampagnen-)Sprache.
	 *
	 * Ein gesetzter Kampagnen-Override schlaegt die Uebersetzung; ohne Override bleibt der
	 * bisherige Weg unveraendert.
	 *
	 * @param string $key        Label-Schlüssel aus wi_participant_default_labels().
	 * @param int    $webinar_id Optionale Kampagnen-ID; 0 = ueber die aktuelle Seite aufloesen.
	 * @return string Übersetzter Text; '' bei unbekanntem Schlüssel.
	 */
	function wi_get_participant_default_label( $key, $webinar_id = 0 ) {
		$labels = wi_participant_default_labels();
		if ( ! isset( $labels[ $key ] ) ) {
			return '';
		}
		$def = $labels[ $key ];

		// KAMPAGNEN-OVERRIDE ZUERST (Tobias 2026-10-03): ein pro Kampagne gesetzter Wert schlaegt
		// die Uebersetzung — fuer JEDEN Aufrufer dieser Funktion (Shortcode, the_content und die
		// direkt angebundenen Formularzeilen). Nur ein EXAKTER Key-Treffer greift; sonst bleibt
		// der Uebersetzungsweg unveraendert (Fallback).
		$wi_override_id = (int) $webinar_id;
		if ( $wi_override_id < 1 && function_exists( 'wi_participant_labels_resolve_webinar_data' ) ) {
			$wi_override_data = wi_participant_labels_resolve_webinar_data();
			if ( is_object( $wi_override_data ) && isset( $wi_override_data->id ) ) {
				$wi_override_id = (int) $wi_override_data->id;
			}
		}
		if ( $wi_override_id > 0 ) {
			$wi_overrides = wi_participant_label_overrides( $wi_override_id );
			if ( isset( $wi_overrides[ $key ] ) ) {
				return (string) $wi_overrides[ $key ];
			}
		}

		// Zusammengesetzte Beschriftung („Session" + ":") — exakt wie die Live-Fläche sie baut.
		if ( ! empty( $def['compose'] ) ) {
			$word = '' !== $def['context']
				? _x( $def['compose']['msgid'], $def['context'], 'webinar-ignition' )
				: __( $def['compose']['msgid'], 'webinar-ignition' );
			if ( (string) $word === (string) $def['compose']['msgid'] ) {
				// Kein Eintrag für das Einzelwort: fällt auf die Übersetzung des vollen Textes
				// zurück, damit eine Sprache nicht nur wegen der Schreibweise englisch bleibt.
				$fallback = '' !== $def['context']
					? _x( $def['text'], $def['context'], 'webinar-ignition' )
					: __( $def['text'], 'webinar-ignition' );
				if ( (string) $fallback !== (string) $def['text'] ) {
					return (string) $fallback;
				}
			}
			return (string) $word . (string) $def['compose']['suffix'];
		}

		if ( '' !== $def['context'] ) {
			return (string) _x( $def['text'], $def['context'], 'webinar-ignition' );
		}
		return (string) __( $def['text'], 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_participant_labels_resolve_webinar_data' ) ) {
	/**
	 * Kampagne für einen Label-Shortcode/Seiteninhalt auflösen.
	 *
	 * Reihenfolge: Shortcode-Attribut `id` → verlinkte Kampagne der aktuellen Seite.
	 *
	 * @param int $id Optional explizite Kampagnen-ID.
	 * @return object|null
	 */
	function wi_participant_labels_resolve_webinar_data( $id = 0 ) {
		if ( ! class_exists( 'WebinarignitionManager' ) ) {
			return null;
		}
		$id = (int) $id;
		if ( $id <= 0 && is_singular() ) {
			$qid = (int) get_queried_object_id();
			$id  = (int) get_post_meta( $qid, 'webinarignitionx_webinar_id', true );
			if ( ! $id ) {
				$id = (int) get_post_meta( $qid, 'webinarignitionx_meta_box_select', true );
			}
		}
		if ( $id <= 0 ) {
			return null;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $id );
		return is_object( $webinar_data ) ? $webinar_data : null;
	}
}

if ( ! function_exists( 'wi_sc_wi_label' ) ) {
	/**
	 * Shortcode `[wi_label key="session"]` bzw. kurz `[wi_label session]`.
	 *
	 * Gibt die Standard-Beschriftung in der Sprache der Kampagne aus, in der die Seite liegt.
	 * Wird von `webinarignition_get_ty_default_page_markup()` genutzt, damit neue Danke-Seiten
	 * keine festen Wörter mehr speichern.
	 *
	 * @param array|string $atts Shortcode-Attribute.
	 * @return string
	 */
	function wi_sc_wi_label( $atts ) {
		$id  = 0;
		$key = '';

		if ( is_array( $atts ) ) {
			if ( isset( $atts['key'] ) && '' !== $atts['key'] ) {
				$key = (string) $atts['key'];
			} elseif ( isset( $atts['label'] ) && '' !== $atts['label'] ) {
				$key = (string) $atts['label'];
			} elseif ( isset( $atts[0] ) && '' !== $atts[0] ) {
				$key = (string) $atts[0];
			}
			if ( isset( $atts['id'] ) ) {
				$id = (int) $atts['id'];
			}
		}

		$key = sanitize_key( $key );
		if ( '' === $key ) {
			return '';
		}

		$labels = wi_participant_default_labels();
		if ( ! isset( $labels[ $key ] ) ) {
			return '';
		}

		// Kampagnen-Sprache sicherstellen (idempotent): ist sie schon gesetzt, bleibt sie.
		$webinar_data = wi_participant_labels_resolve_webinar_data( $id );
		if ( $webinar_data ) {
			WebinarignitionManager::webinarignition_arm_participant_campaign_locale( $webinar_data );
		}

		$text = wi_get_participant_default_label( $key, $webinar_data ? (int) $webinar_data->id : 0 );
		if ( ! empty( $labels[ $key ]['html'] ) ) {
			return $text;
		}
		return esc_html( $text );
	}
}
add_shortcode( 'wi_label', 'wi_sc_wi_label' );

if ( ! function_exists( 'wi_localize_participant_default_labels' ) ) {
	/**
	 * Weg B: eingefrorene englische Standard-Beschriftungen im gerenderten Seiteninhalt übersetzen.
	 *
	 * Getauscht wird nur ein EXAKTER Treffer des englischen Standards. Text, den der Host selbst
	 * geschrieben hat, weicht vom Standard ab und bleibt unverändert. Ist die Zielsprache Englisch,
	 * ist die Übersetzung gleich dem Quelltext — dann passiert nichts.
	 *
	 * @param string $content    Gerendertes HTML.
	 * @param int    $webinar_id Optionale Kampagnen-ID fuer einen Override (0 = aufloesen).
	 * @return string
	 */
	function wi_localize_participant_default_labels( $content, $webinar_id = 0 ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return $content;
		}

		foreach ( wi_participant_default_labels() as $key => $def ) {
			$translated = wi_get_participant_default_label( $key, $webinar_id );
			if ( '' === $translated || $translated === $def['text'] ) {
				continue;
			}

			if ( ! empty( $def['strict'] ) ) {
				// Kurze Beschriftung: nur direkt hinter einem Tag-`>` tauschen, damit ein Wort
				// mitten im Satz („Webinar Session:") nicht getroffen wird. Über einen Callback,
				// damit ein `$` in einer Übersetzung nicht als Rückverweis gelesen wird.
				$pattern = '/(?<=>)' . preg_quote( $def['text'], '/' ) . '/';
				$content = preg_replace_callback(
					$pattern,
					static function () use ( $translated ) {
						return $translated;
					},
					$content
				);
			} else {
				$content = str_replace( $def['text'], $translated, $content );
			}
		}

		// #P6 (Tobias 2026-10-14): die Datenschutz-Zeile unter dem Formular steht auf vielen
		// Seiten als FERTIGER Satz im Inhalt (Paragraph mit der Klasse `wi-reg-privacy-note`) —
		// und zwar in der Sprache, die beim Bauen aktiv war. Der exakte englische Treffer oben
		// trifft eine eingefrorene DEUTSCHE Zeile also nie. Hat der Host für DIESE Kampagne einen
		// eigenen Wortlaut gesetzt (wi_set_participant_label, key "privacy_note"), dann ist DAS
		// seine Zeile und ersetzt den eingefrorenen Satz, egal in welcher Sprache er steht.
		// Angefasst wird ausschliesslich der Text INNERHALB genau dieses markierten Absatzes.
		$wi_privacy_id = (int) $webinar_id;
		if ( $wi_privacy_id < 1 && function_exists( 'wi_participant_labels_resolve_webinar_data' ) ) {
			$wi_privacy_data = wi_participant_labels_resolve_webinar_data();
			if ( is_object( $wi_privacy_data ) && isset( $wi_privacy_data->id ) ) {
				$wi_privacy_id = (int) $wi_privacy_data->id;
			}
		}
		if ( $wi_privacy_id > 0 && false !== strpos( $content, 'wi-reg-privacy-note' ) ) {
			$wi_privacy_overrides = wi_participant_label_overrides( $wi_privacy_id );
			if ( ! empty( $wi_privacy_overrides['privacy_note'] ) ) {
				$wi_privacy_text = (string) $wi_privacy_overrides['privacy_note'];
				$content         = (string) preg_replace_callback(
					'/<p\b[^>]*\bwi-reg-privacy-note\b[^>]*>.*?<\/p>/is',
					static function ( $m ) use ( $wi_privacy_text ) {
						$tag = (string) $m[0];
						// Der ÖFFNENDE Tag bleibt Zeichen für Zeichen stehen (Ausrichtung,
						// Schriftgröße, die Klasse, an der das Formular die Zeile erkennt) — nur
						// der Inhalt ZWISCHEN den Tags wird getauscht (alles nach dem ersten `>`).
						$open_end = strpos( $tag, '>' );
						if ( false === $open_end ) {
							return $tag;
						}
						return substr( $tag, 0, $open_end + 1 ) . esc_html( $wi_privacy_text ) . '</p>';
					},
					$content
				);
			}
		}

		return $content;
	}
}

if ( ! function_exists( 'wi_localize_participant_page_content' ) ) {
	/**
	 * `the_content`-Filter: Standard-Beschriftungen einer WI-Teilnehmer-Seite in der Kampagnen-Sprache.
	 *
	 * Läuft nur für die Hauptabfrage einer einzelnen Seite, die über die Kampagnen-Metafelder an
	 * ein Webinar hängt (Registrierung, Danke, geschlossene Seite). Kein URL-Parameter entscheidet —
	 * die Zugehörigkeit steht in der Seite selbst.
	 *
	 * @param string $content Seiteninhalt.
	 * @return string
	 */
	function wi_localize_participant_page_content( $content ) {
		if ( is_admin() || is_feed() || ! is_singular( 'page' ) ) {
			return $content;
		}
		if ( function_exists( 'is_main_query' ) && ! is_main_query() ) {
			return $content;
		}

		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 || (int) get_the_ID() !== $post_id ) {
			return $content;
		}

		$webinar_id = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		if ( $webinar_id <= 0 ) {
			$webinar_id = (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true );
		}
		if ( $webinar_id <= 0 || ! class_exists( 'WebinarignitionManager' ) ) {
			return $content;
		}

		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( ! is_object( $webinar_data ) ) {
			return $content;
		}

		// Der vorhandene, idempotente Locale-Arm (Tobias 2026-10-03): die Teilnehmer-Fläche bleibt
		// für den Rest ihres Renders in der Kampagnen-Sprache — so steht auch der spät (im Footer)
		// lokalisierte Countdown-Status („Webinar Is In Progress") in der Webinar-Sprache. Ist die
		// Sprache schon gesetzt, tut der Arm nichts (kein zweiter Frame).
		if ( method_exists( 'WebinarignitionManager', 'webinarignition_arm_participant_campaign_locale' ) ) {
			WebinarignitionManager::webinarignition_arm_participant_campaign_locale( $webinar_data );
		}

		return wi_localize_participant_default_labels( $content, (int) $webinar_data->id );
	}

	// Spät genug, dass Shortcodes (Priorität 11) und die meisten Text-Filter gelaufen sind,
	// früh genug vor dem LP-Token-Strip (9999).
	add_filter( 'the_content', 'wi_localize_participant_page_content', 998 );
}
