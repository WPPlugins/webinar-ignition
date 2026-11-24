<?php
/**
 * WI Agent — das Link-Register (Stück 3, 2026-11-21).
 *
 * EINE Stelle baut die Adressen, die ein Chat dem Host anbietet. Das Modell baut NIE eine URL:
 * es nennt einen Zielnamen ("studio", "webhooks", "webhook:4"), und der Server setzt daraus eine
 * echte Adresse zusammen. Damit kann kein erfundener Pfad und keine erfundene ID in einer
 * Antwort landen.
 *
 * Drei Tueren:
 *   wi_agent_link_catalog( $context )        alle Ziele, die für diese Lage wirklich existieren.
 *   wi_agent_links_for_targets( $t, $c )     genau diese Ziele als [{label, url, target}].
 *   wi_agent_links_from_text( $say, $c )     Rueckfall: der Satz nennt einen Ort, kein Modellfeld.
 *
 * REGELN DES REGISTERS:
 * - Jede Adresse entsteht aus admin_url() oder ist die eine feste Preis-Adresse. Nichts sonst.
 * - Ein Ziel, dessen Daten fehlen (keine Kampagne, keine echte Webhook-Zeile), fehlt im Katalog.
 *   Es wird nicht mit einem leeren oder geratenen Link aufgefüllt.
 * - "webhook:<id>" nur für eine ID, die in der echten Webhook-Liste steht. Eine erfundene ID
 *   öffnet ein leeres Formular, und Speichern legt dort neu an.
 * - Jeder Link öffnet einen neuen Tab ("target" => "_blank"), auch ein interner: das Panel des
 *   Hosts bleibt offen.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_agent_link_pricing_url' ) ) {
	/**
	 * Die eine feste Preis-Adresse. Kein Modell, kein Filter, kein Kampagnenbezug.
	 *
	 * Die Abfrage steht VOR dem Fragment: alles hinter "#" ist laut RFC 3986 Fragment und
	 * erreicht den Server nie. Stünde sie dahinter, wäre die Kampagne nicht messbar.
	 *
	 * @param string $channel Kanal für utm_source, z. B. "chat".
	 * @return string
	 */
	function wi_agent_link_pricing_url( $channel = 'chat' ) {
		$channel = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $channel ) : preg_replace( '/[^a-z0-9_\-]/i', '', (string) $channel );
		if ( '' === $channel ) {
			$channel = 'chat';
		}
		return 'https://webinarignition.com/?utm_source=' . rawurlencode( $channel ) . '&utm_medium=chat&utm_campaign=links#pricing';
	}
}

if ( ! function_exists( 'wi_agent_link_webhook_rows' ) ) {
	/**
	 * Die echten Webhook-Zeilen dieser Installation, id => Name.
	 *
	 * Gelesen wird dieselbe Tabelle wie in WI_Capability_Kernel::tool_list_webhooks(), damit
	 * Liste und Link nie zwei verschiedene Wahrheiten sind. Fehlt die Tabelle oder die
	 * Datenbank, ist die Antwort leer und nicht geraten.
	 *
	 * @return array<int,string>
	 */
	function wi_agent_link_webhook_rows() {
		global $wpdb;
		if ( ! is_object( $wpdb ) || empty( $wpdb->prefix ) || ! method_exists( $wpdb, 'get_results' ) ) {
			return array();
		}
		$table = $wpdb->prefix . 'webinarignition_webhooks';
		$rows  = $wpdb->get_results( "SELECT id, name FROM {$table} ORDER BY id DESC LIMIT 100" ); // phpcs:ignore WordPress.DB
		$out   = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$id = isset( $row->id ) ? absint( $row->id ) : 0;
				if ( $id > 0 ) {
					$out[ $id ] = isset( $row->name ) ? (string) $row->name : '';
				}
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_agent_link_context' ) ) {
	/**
	 * Die Lage in eine feste Form bringen. Ein Aufrufer darf eine Kampagnen-ID direkt oder ein
	 * Array übergeben; alles andere wird zu 0 und damit zu "kein Link".
	 *
	 * @param mixed $context Array oder Kampagnen-ID.
	 * @return array{campaign:int,user_id:int,channel:string,have:array}
	 */
	function wi_agent_link_context( $context = array() ) {
		if ( is_numeric( $context ) ) {
			$context = array( 'campaign' => $context );
		}
		if ( ! is_array( $context ) ) {
			$context = array();
		}
		$campaign = 0;
		if ( isset( $context['campaign'] ) ) {
			$campaign = absint( $context['campaign'] );
		} elseif ( isset( $context['id'] ) ) {
			$campaign = absint( $context['id'] );
		}
		$user_id = isset( $context['user_id'] ) ? absint( $context['user_id'] ) : 0;
		$channel = isset( $context['channel'] ) ? (string) $context['channel'] : 'chat';
		$have    = isset( $context['have'] ) && is_array( $context['have'] ) ? array_map( 'strval', $context['have'] ) : array();
		return array(
			'campaign' => $campaign,
			'user_id'  => $user_id,
			'channel'  => ( '' !== $channel ) ? $channel : 'chat',
			'have'     => $have,
		);
	}
}

if ( ! function_exists( 'wi_agent_link_catalog' ) ) {
	/**
	 * Alle Ziele, die diese Lage wirklich hergibt. Schlüssel = Zielname, Wert = label + url.
	 *
	 * Kampagnen-Ziele fehlen ohne Kampagne, Webhook-Zeilen fehlen ohne echte Zeile. Der Katalog
	 * ist damit ehrlich: was er nicht enthält, kann kein Chat anbieten.
	 *
	 * @param mixed $context Lage, siehe wi_agent_link_context().
	 * @return array<string,array{label:string,url:string}>
	 */
	function wi_agent_link_catalog( $context = array() ) {
		$ctx      = wi_agent_link_context( $context );
		$campaign = (int) $ctx['campaign'];
		$links    = array();

		// --- Studio -------------------------------------------------------------------------
		// Ohne Kampagne ist das die neue Sitzung; mit Kampagne steigt das Studio in genau diese
		// ein (?wi_start=<id>, gelesen von assets/wi-agent-admin.js).
		$agent_page = admin_url( 'admin.php?page=webinarignition_agent' );
		if ( $campaign > 0 ) {
			$links['studio'] = array(
				'label' => __( 'Open the studio', 'webinar-ignition' ),
				'url'   => $agent_page . '&wi_start=' . $campaign,
			);
		}
		$links['studio_new'] = array(
			'label' => __( 'Open a new studio session', 'webinar-ignition' ),
			'url'   => $agent_page,
		);

		// --- Das eine Kampagnen-Dashboard ----------------------------------------------------
		if ( $campaign > 0 ) {
			$editor = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $campaign );
			$links['campaign_editor'] = array(
				'label' => __( 'Open the campaign', 'webinar-ignition' ),
				'url'   => $editor,
			);
			$links['campaign_agent'] = array(
				'label' => __( 'Open the studio for this campaign', 'webinar-ignition' ),
				'url'   => $editor . '&wi_tab=tabAgent',
			);
			// Die drei Teilnehmer-Seiten kommen aus EINER Auflösung (wi-frontend-edit-agent.php),
			// damit Chat und Vorschau nie auf zwei verschiedene Adressen zeigen.
			if ( function_exists( 'wi_frontend_edit_agent_permalinks' ) ) {
				$pages = wi_frontend_edit_agent_permalinks( $campaign );
				$pages = is_array( $pages ) ? $pages : array();
				if ( ! empty( $pages['reg'] ) ) {
					$links['registration'] = array(
						'label' => __( 'Open the registration page', 'webinar-ignition' ),
						'url'   => (string) $pages['reg'],
					);
				}
				if ( ! empty( $pages['ty'] ) ) {
					$links['thankyou'] = array(
						'label' => __( 'Open the thank-you page', 'webinar-ignition' ),
						'url'   => (string) $pages['ty'],
					);
				}
				if ( ! empty( $pages['room'] ) ) {
					$links['room'] = array(
						'label' => __( 'Open the live room', 'webinar-ignition' ),
						'url'   => (string) $pages['room'],
					);
				}
			}
			// tab8 ist der Reiter "Benachrichtigungen und Mails", tab1 trägt das Host-Bild.
			$links['emails'] = array(
				'label' => __( 'Open the emails', 'webinar-ignition' ),
				'url'   => $editor . '&wi_tab=tab8',
			);
			$links['image'] = array(
				'label' => __( 'Open in dashboard', 'webinar-ignition' ),
				'url'   => $editor . '&wi_tab=tab1#lp_host_image',
			);
		}

		// --- Installation -------------------------------------------------------------------
		$settings = admin_url( 'admin.php?page=webinarignition_settings' );
		$links['settings'] = array(
			'label' => __( 'Open the settings', 'webinar-ignition' ),
			'url'   => $settings,
		);
		$links['webhooks'] = array(
			'label' => __( 'Open the webhook list', 'webinar-ignition' ),
			'url'   => $settings . '&tab=webhooks',
		);
		$links['account'] = array(
			'label' => __( 'Open your account', 'webinar-ignition' ),
			'url'   => admin_url( 'admin.php?page=webinarignition-dashboard-account' ),
		);

		// --- Preise -------------------------------------------------------------------------
		$links['pricing'] = array(
			'label' => __( 'Open the pricing page', 'webinar-ignition' ),
			'url'   => wi_agent_link_pricing_url( (string) $ctx['channel'] ),
		);

		// --- Die echten Webhook-Zeilen ------------------------------------------------------
		foreach ( wi_agent_link_webhook_rows() as $webhook_id => $webhook_name ) {
			$links[ 'webhook:' . (int) $webhook_id ] = array(
				/* translators: %s: webhook name, or its number when the row has no name */
				'label' => sprintf( __( 'Open webhook: %s', 'webinar-ignition' ), ( '' !== trim( $webhook_name ) ) ? $webhook_name : (string) (int) $webhook_id ),
				// Dieselbe Adresse wie der Bearbeiten-Link der Liste (admin/class-...-list-table.php:121).
				'url'   => $settings . '&tab=webhooks&action=edit&id=' . (int) $webhook_id,
			);
		}

		return $links;
	}
}

if ( ! function_exists( 'wi_agent_link_safe_prefixes' ) ) {
	/**
	 * Dieselben Praefixe wie wi_agent_link_is_safe_url(), aber als Liste fuer die Oberflaeche.
	 *
	 * Der Mini-Chat und das Studio zeichnen Adressen aus dem MODELLTEXT. Sie duerfen nur, was
	 * auch der Server bauen darf (Gegenpruefung 2026-11-21). Damit die Regel nur an EINER Stelle
	 * steht, gibt PHP den Renderern genau diese Liste mit; im JS bleibt nur der Vergleich.
	 *
	 * @return string[]
	 */
	function wi_agent_link_safe_prefixes() {
		$prefixes = array();
		if ( function_exists( 'admin_url' ) ) {
			$prefixes[] = (string) admin_url();
		}
		if ( function_exists( 'home_url' ) ) {
			$prefixes[] = (string) home_url();
		}
		$prefixes[] = 'https://webinarignition.com/?';
		return array_values( array_unique( array_filter( $prefixes, 'strlen' ) ) );
	}
}

if ( ! function_exists( 'wi_agent_link_is_safe_url' ) ) {
	/**
	 * Die letzte Sperre: nur https, nur die eigene Installation oder die feste Preis-Adresse.
	 * Was hier durchfällt, wird nicht gezeichnet. Damit kann kein Text und kein Filter je eine
	 * fremde oder unsichere Adresse in eine Host-Antwort schieben.
	 *
	 * Die Teilnehmer-Seiten (Registrierung, Danke, Raum) sind öffentliche Permalinks der EIGENEN
	 * Seite, deshalb zählt home_url() neben admin_url().
	 *
	 * @param string $url Adresse.
	 * @return bool
	 */
	function wi_agent_link_is_safe_url( $url ) {
		$url = (string) $url;
		if ( '' === $url || 0 !== strpos( $url, 'https://' ) ) {
			return false;
		}
		if ( 0 === strpos( $url, admin_url() ) ) {
			return true;
		}
		if ( function_exists( 'home_url' ) && 0 === strpos( $url, home_url() ) ) {
			return true;
		}
		return 0 === strpos( $url, 'https://webinarignition.com/?' );
	}
}

if ( ! function_exists( 'wi_agent_links_for_targets' ) ) {
	/**
	 * Zielnamen in fertige Links verwandeln: [{label, url, target:"_blank"}].
	 *
	 * Unbekannte Namen fallen still heraus (kein leerer Knopf), doppelte Adressen werden einmal
	 * gezeichnet. Die Reihenfolge der Anfrage bleibt erhalten, damit "erst Studio, dann Preise"
	 * auch so ankommt.
	 *
	 * @param array|string $targets Zielnamen als Liste oder Komma-String.
	 * @param mixed        $context Lage, siehe wi_agent_link_context().
	 * @return array<int,array{label:string,url:string,target:string}>
	 */
	function wi_agent_links_for_targets( $targets, $context = array() ) {
		if ( is_string( $targets ) ) {
			$targets = explode( ',', $targets );
		}
		if ( ! is_array( $targets ) ) {
			return array();
		}
		$catalog = wi_agent_link_catalog( $context );
		$out     = array();
		$seen    = array();
		foreach ( $targets as $target ) {
			$target = strtolower( trim( (string) $target ) );
			if ( '' === $target || ! isset( $catalog[ $target ] ) ) {
				continue;
			}
			$url = (string) $catalog[ $target ]['url'];
			if ( ! wi_agent_link_is_safe_url( $url ) || isset( $seen[ $url ] ) ) {
				continue;
			}
			$seen[ $url ] = true;
			$out[] = array(
				'label'  => (string) $catalog[ $target ]['label'],
				'url'    => $url,
				'target' => '_blank',
			);
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_agent_link_text_mentions' ) ) {
	/**
	 * Kommt eines der Wörter im Satz vor? Gross/klein egal, Umlaute inklusive.
	 *
	 * @param string   $haystack Satz des Hosts oder der Antwort.
	 * @param string[] $needles  Wörter.
	 * @return bool
	 */
	function wi_agent_link_text_mentions( $haystack, array $needles ) {
		foreach ( $needles as $needle ) {
			if ( '' === (string) $needle ) {
				continue;
			}
			$found = function_exists( 'mb_stripos' )
				? mb_stripos( $haystack, (string) $needle, 0, 'UTF-8' )
				: stripos( $haystack, (string) $needle );
			if ( false !== $found ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_agent_links_from_text' ) ) {
	/**
	 * Rückfall ohne Modellfeld: nennt die Antwort einen Ort, bekommt sie den passenden Link.
	 *
	 * Höchstens EIN Ziel je Turn (sonst wird aus einer Antwort eine Knopfwand), und nie ein
	 * Ziel, das in dieser Antwort schon steht ($context['have']). Die Reihenfolge ist die
	 * Reihenfolge der Prüfung: das genauere Wort gewinnt gegen das allgemeine ("danke-seite"
	 * vor "seite", "webhook" vor "einstellungen").
	 *
	 * Deckt die häufigen Orte ab, nicht jeden Bildschirm (§6 des Plans).
	 *
	 * @param string $say     Die Antwort des Agenten.
	 * @param mixed  $context Lage, siehe wi_agent_link_context().
	 * @return array<int,array{label:string,url:string,target:string}>
	 */
	function wi_agent_links_from_text( $say, $context = array() ) {
		$say = (string) $say;
		if ( '' === trim( $say ) ) {
			return array();
		}
		$ctx  = wi_agent_link_context( $context );
		$have = $ctx['have'];

		// Zielname => Wörter, die diesen Ort im Satz erkennen.
		$map = array(
			'webhooks'     => array( 'webhook', 'webhooks' ),
			'thankyou'     => array( 'danke-seite', 'danke seite', 'dankeseite', 'thank-you page', 'thank you page', 'thankyou page' ),
			'registration' => array( 'anmeldeseite', 'anmelde-seite', 'registrierungsseite', 'registration page', 'sign-up page', 'signup page' ),
			'room'         => array( 'webinar-raum', 'webinarraum', 'live-raum', 'liveraum', 'live room', 'the room' ),
			'emails'       => array( 'erinnerungsmail', 'erinnerungs-mails', 'benachrichtigungsmail', 'reminder email', 'the emails', 'die e-mails', 'die mails' ),
			'pricing'      => array( 'preise', 'preisen', 'pricing', 'price list', 'preisseite', 'kosten', 'plans' ),
			'account'      => array( 'konto', 'account', 'lizenz', 'licence', 'license', 'abrechnung', 'billing' ),
			'studio'       => array( 'studio', 'grosse agent', 'große agent', 'big agent' ),
			'settings'     => array( 'einstellungen', 'settings' ),
			'image'        => array( 'host-bild', 'hostbild', 'host image', 'dein bild', 'your photo', 'your image' ),
			'campaign_editor' => array( 'kampagnen-editor', 'campaign editor', 'editor deiner kampagne' ),
		);
		$catalog = wi_agent_link_catalog( $ctx );
		foreach ( $map as $target => $needles ) {
			// NACHTRAG (2026-11-21, Gegenpruefung): der Support hat keine Kampagne, dort
			// existiert nur "studio_new". Das Wort "Studio" im Satz muss also auch dann einen
			// Knopf ergeben, wenn das Kampagnen-Ziel fehlt.
			$use = $target;
			if ( ! isset( $catalog[ $use ] ) && 'studio' === $target && isset( $catalog['studio_new'] ) ) {
				$use = 'studio_new';
			}
			if ( ! isset( $catalog[ $use ] ) ) {
				continue;
			}
			if ( in_array( $target, $have, true ) || in_array( $use, $have, true ) ) {
				continue;
			}
			if ( wi_agent_link_text_mentions( $say, $needles ) ) {
				return wi_agent_links_for_targets( array( $use ), $ctx );
			}
		}
		return array();
	}
}
