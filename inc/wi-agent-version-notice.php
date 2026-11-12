<?php
/**
 * VERSIONS-HINWEIS IM AGENTEN (Tobias 2026-10-15).
 *
 * WARUM: Eine Funktion im Agenten/Relay kann eine neuere Plugin-Fassung brauchen, als der
 * Kunde installiert hat — am haeufigsten im Mini-Agenten, dessen JS im Browser des Kunden
 * liegt und deshalb alt bleiben kann. Statt eines stillen Fehlers oder eines nackten
 * Technik-Satzes sagt der Agent, was los ist, und bietet den naechsten Schritt als
 * klickbaren Chip an.
 *
 * EINE FUNKTION, ZWEI TUEREN (AGENTS.md-Muster): Diese Datei traegt die Entscheidung EINMAL.
 * Mini-Agent (inc/wi-frontend-edit-agent.php) und Backend-/Studio-Agent (inc/wi-agent-chat.php)
 * haengen sich hier an, statt die Logik je Tuer nachzubauen.
 *
 * MCP ist BEWUSST NICHT dabei (Tobias 2026-10-15): der MCP-Client holt die Faehigkeiten der
 * Gegenseite ohnehin frisch und erkennt Aenderungen am catalog.fingerprint (wi-mcp-server/
 * src/lib/wpconnect.js) — er braucht keinen Versions-Banner. Siehe auch §7 im Plan
 * (~/.opencode/plan/2026-10-15-PLAN-version-gate-banner-agent.md).
 *
 * ZWEI FAELLE, EIN TEXT JE FALL:
 *   A) Update moeglich   -> "Diese Funktion braucht eine neuere Plugin-Version."
 *                           Chip [Neue Version installieren] + sekundaerer [Reload]-Knopf
 *                           (derselbe ?wi_refresh-Cache-Bust wie #hardreload).
 *   B) Lizenz-Sonderfall -> "Fuer das Update wird eine aktive Lizenz benoetigt."
 *                           Chips [Lizenz aktivieren] (_blank -> Konto) + [Lizenz kaufen] (_blank -> Upgrade).
 *
 * Fall B kann NUR das Plugin erkennen: „Premium-Code aktiv, aber keine gueltige Lizenz"
 * bedeutet is_premium() && !can_use_premium_code(). Der Relay sieht das nie — er behandelt
 * diesen Fall bewusst als „free" (wi-node-ai-relay/src/token/issuer.js).
 *
 * @package WebinarIgnition
 */

if ( ! function_exists( 'wi_agent_version_notice' ) ) {

	/**
	 * Der aktuelle Versions-Hinweis, oder null wenn keiner ansteht.
	 *
	 * Liest nur: den vom Relay gemeldeten Hinweis (wi_ai_relay_version_notice()) und das
	 * gemerkte Nein des Relays (wi_ai_relay_gate_reason()). Loest selbst keinen Relay-Aufruf
	 * aus. Die einzige Schreiboperation ist das Aufraeumen eines ueberholten Signals, sobald
	 * die Seite verbunden ist (siehe wi_ai_relay_gate_reason()).
	 *
	 * `blocking` (Tobias 2026-11-09): true heisst, der Chat ist gesperrt, solange der Hinweis
	 * steht: der Host kann dann nicht tippen und nicht senden, weil jede Anfrage wieder an
	 * derselben Wand endet. Beide Oberflaechen (Backend-Agent und Mini-Agent) lesen diesen
	 * Schluessel, statt selbst zu raten, ob gesperrt wird.
	 *
	 * @return array{kind:string,text:string,chips:array<int,array{label:string,url:string,new_tab:bool,primary:bool,action:string}>,min_version:string,blocking:bool}|null
	 */
	function wi_agent_version_notice() {
		if ( ! function_exists( 'wi_ai_relay_version_notice' ) ) {
			return null;
		}
		$relay = wi_ai_relay_version_notice();
		$kind  = isset( $relay['kind'] ) ? (string) $relay['kind'] : '';
		$needs = ! empty( $relay['needs_version'] );
		// Tobias 2026-11-09: der Assistent antwortet zuerst, das freie Kontingent traegt die
		// ersten Zuege. Deshalb steht die Verbinden-Karte NICHT mehr allein wegen einer
		// fehlenden Install-ID da, sondern nur noch, wenn der Relay wirklich abgelehnt hat.
		// wi_ai_relay_gate_reason() merkt sich genau diesen Fall (freies Kontingent
		// aufgebraucht oder die Seite hat sich beim Relay nicht ausgewiesen) und raeumt sich
		// selbst weg, sobald die Seite verbunden ist.
		// Der Grund reist mit: er entscheidet, welcher Funnel-Schritt gezaehlt wird
		// (optin_seen_after_two fuer das freie Kontingent, optin_seen_activation fuer das Nein
		// eines fehlgeschlagenen Zuges). Einmal lesen, denn wi_ai_relay_gate_reason() loescht
		// die Merkung selbst, sobald die Seite verbunden ist.
		$wi_gate_reason = '';
		if ( '' === $kind && function_exists( 'wi_ai_relay_gate_reason' ) ) {
			$wi_gate_reason = (string) wi_ai_relay_gate_reason();
			if ( in_array( $wi_gate_reason, array( 'free_allowance_used', 'connect', 'email_unverified' ), true ) ) {
				$kind = 'connect';
			}
		}
		// Tobias 2026-11-11: auch ohne gespeicherte Ablehnung ist eine angelegte, aber nicht
		// bestaetigte Installation noch nicht verbunden. Ohne das verschwand der Hinweis im
		// Assistenten vor der Bestaetigung, waehrend das Menue weiter "Seite verbinden" zeigte.
		if ( '' === $kind && function_exists( 'wi_agent_site_connection_state' ) && 'pending' === wi_agent_site_connection_state() ) {
			$kind = 'connect';
		}

		// Der Hinweis kann auch ohne Versions-Gate anstehen: `connect` (die Seite hat sich
		// nicht ausgewiesen) und `license` (Premium-Bauart gemeldet, Lizenz nicht bestaetigt).
		if ( ! $needs && '' === $kind ) {
			return null;
		}

		// Fall B: Premium-Code liegt vor, aber keine gueltige Lizenz — das Update ist
		// gesperrt, bis die Lizenz aktiv ist. Nur das Plugin kann das beurteilen.
		// Die Bauart kommt aus dem einen Wrapper (wi_ai_relay_premium_build), nie direkt
		// aus $fs->is_premium(): Bauart, nicht Lizenz, und faelschbar.
		$premium_without_license = false;
		if ( function_exists( 'webinarignition_fs' ) && function_exists( 'wi_ai_relay_premium_build' ) ) {
			$fs = webinarignition_fs();
			if ( wi_ai_relay_premium_build() && is_object( $fs ) && method_exists( $fs, 'can_use_premium_code' ) ) {
				$premium_without_license = ! $fs->can_use_premium_code();
			}
		}

		if ( $premium_without_license || 'license' === $kind ) {
			// Zwei Lagen, zwei Saetze: steht ein Versions-Gate an, ist das Update gesperrt und
			// der Satz sagt das. Kommt der Lizenz-Fall ohne Update (KI allein gesperrt, Relay
			// meldet `license`), waere "for the update" falsch; dann gilt der Satz, den das
			// Produkt schon hat (wortgleich mit wi_ai_relay_license_notice()).
			$text = $needs
				? __( 'An active licence is required for the update.', 'webinar-ignition' )
				: __( 'The AI Agent cannot confirm an active WebinarIgnition license right now. If yours is already active, try again in a minute. If not, activate or renew it here, your webinars and emails keep running as usual.', 'webinar-ignition' );
			// Tobias 2026-11-09, gemessen auf einer TasteWP-Sandbox: bei einer nicht
			// verbundenen Seite ist die Konto-Seite nicht registriert, der Knopf "Lizenz
			// aktivieren" endete in "Du bist leider nicht berechtigt, auf diese Seite
			// zuzugreifen". Ohne Verbindung gibt es kein Konto, also ist der einzige Weg,
			// der dort funktioniert, die Verbindungskarte. Kaufen funktioniert immer.
			$wi_license_registered = function_exists( 'webinarignition_fs' ) && is_object( webinarignition_fs() )
				&& method_exists( webinarignition_fs(), 'is_registered' )
				&& webinarignition_fs()->is_registered();
			$wi_license_primary  = $wi_license_registered
				? array(
					'label'   => __( 'Activate license', 'webinar-ignition' ),
					'url'     => wi_agent_version_account_url(),
					'new_tab' => true,
					'primary' => true,
					'action'  => 'activate_license',
				)
				: array(
					'label'   => __( 'Connect site', 'webinar-ignition' ),
					'url'     => wi_agent_version_connect_url(),
					'new_tab' => false,
					'primary' => true,
					'action'  => 'connect_site',
				);
			// Die Lizenz-Karte wird wirklich hingehalten: der Funnel-Schritt geht raus
			// (optin_seen_license), hoechstens einmal je Nutzer in 12 Stunden.
			if ( function_exists( 'wi_agent_optin_funnel_seen' ) ) {
				wi_agent_optin_funnel_seen( 'license' );
			}
			return array(
				'kind'        => 'license',
				'text'        => $text,
				'chips'       => array(
					$wi_license_primary,
					array(
						'label'   => __( 'Buy license', 'webinar-ignition' ),
						'url'     => wi_agent_version_upgrade_url(),
						'new_tab' => true,
						'primary' => false,
						'action'  => 'buy_license',
					),
				),
				'min_version' => (string) $relay['min_version'],
				'blocking'    => true,
			);
		}

		// Fall C: der Relay hat die Seite abgelehnt (freies Kontingent aufgebraucht, oder die
		// Seite hat sich nicht ausgewiesen). Der Chip oeffnet die Verbindungskarte AN ORT UND
		// STELLE (das JS faengt den Klick ab und holt die Karte in den Banner-Slot), nicht die
		// Konto-Seite: die ist bei einer nicht verbundenen Seite gar nicht registriert
		// (inc/menu.php registriert sie nur bei is_registered()) und endet in "Cannot load".
		if ( 'connect' === $kind ) {
			// Der Update-Weg steht nur dann an erster Stelle, wenn WordPress wirklich eine neuere
			// Fassung kennt (Tobias 2026-11-09). Vorher stand der Knopf immer da und behauptete
			// ein Update, das es nicht gab. Danach kommt das Verbinden, das ist der eigentliche
			// Schritt. Es oeffnet die Karte AN ORT UND STELLE (das JS faengt den Klick ab),
			// statt auf eine andere Seite zu fuehren.
			$chips = array();
			if ( wi_agent_version_update_available() ) {
				$chips[] = array(
					'label'   => __( 'Update Plugins', 'webinar-ignition' ),
					'url'     => wi_agent_version_updates_url(),
					'new_tab' => false,
					'primary' => false,
					'action'  => 'install_update',
				);
			}
			$chips[] = array(
				'label'   => __( 'Connect site', 'webinar-ignition' ),
				'url'     => wi_agent_connect_card_url(),
				'new_tab' => false,
				'primary' => true,
				'action'  => 'connect_site',
			);
			// Die Verbinden-Karte wird wirklich hingehalten: der Funnel-Schritt geht raus.
			// Zwei Wege, zwei Schritte, damit sie vergleichbar bleiben (Tobias 2026-11-09):
			// freies Kontingent aufgebraucht = neuer Weg (ab Frage 3), das Nein eines
			// fehlgeschlagenen Zuges = alter Weg.
			if ( function_exists( 'wi_agent_optin_funnel_seen' ) ) {
				wi_agent_optin_funnel_seen( 'free_allowance_used' === $wi_gate_reason ? 'after_two' : 'activation' );
			}
			// Tobias 2026-11-11: steht die Installation schon, ist der Satz der Bestaetigung
			// richtig, nicht der Aufforderung zum Verbinden.
			$wi_connect_text = ( function_exists( 'wi_agent_site_connection_state' ) && 'pending' === wi_agent_site_connection_state() )
				? __( 'Almost there: unlock your success path', 'webinar-ignition' )
				: __( 'Connect this site for the assistant', 'webinar-ignition' );
			return array(
				'kind'        => 'connect',
				'text'        => $wi_connect_text,
				'chips'       => $chips,
				'min_version' => '',
				'blocking'    => true,
			);
		}

		// Fall A: Update moeglich. Der Chip fuehrt zur Update-Seite; der Reload-Knopf
		// (im JS an denselben ?wi_refresh-Cache-Bust gehaengt wie #hardreload) holt die
		// neue Fassung wirklich aus dem Cache.
		return array(
			'kind'        => 'version',
			'text'        => __( 'This feature needs a newer plugin version.', 'webinar-ignition' ),
			'chips'       => array(
				array(
					'label'   => __( 'Install the new version', 'webinar-ignition' ),
					'url'     => wi_agent_version_updates_url(),
					'new_tab' => true,
					'primary' => true,
					'action'  => 'install_update',
				),
			),
			'min_version' => (string) $relay['min_version'],
			'blocking'    => true,
		);
	}

	/**
	 * Kennt WordPress eine neuere Fassung dieses Plugins? (Tobias 2026-11-09)
	 *
	 * WARUM: Der Update-Knopf stand bisher immer im Verbinden-Hinweis und behauptete damit ein
	 * Update, das es gar nicht gab. Er gehoert nur dorthin, wenn die Update-Pruefung von
	 * WordPress wirklich eine Antwort fuer genau diese Plugin-Hauptdatei hat.
	 *
	 * Liest ausschliesslich den vorhandenen Transienten `update_plugins`. Kein Netzaufruf, kein
	 * eigener Transient, keine Schreiboperation: ist der Transient leer (frisch installiert,
	 * Pruefung noch nicht gelaufen), gilt "kein Update". Nie raten.
	 *
	 * @return bool
	 */
	function wi_agent_version_update_available() {
		$transient = get_site_transient( 'update_plugins' );
		if ( ! is_object( $transient ) || empty( $transient->response ) ) {
			return false;
		}

		// Die Hauptdatei nur aus vorhandenen Konstanten ableiten, nie aus dem Verzeichnisnamen
		// raten: bei einer umbenannten Installation (Free-Paket heisst anders als Premium)
		// waere ein geratener Basename still falsch.
		$file = '';
		if ( defined( 'WEBINARIGNITION_FILE' ) && WEBINARIGNITION_FILE ) {
			$file = (string) WEBINARIGNITION_FILE;
		} elseif ( defined( 'WEBINARIGNITION_PLUGIN_FILE' ) && WEBINARIGNITION_PLUGIN_FILE ) {
			$file = (string) WEBINARIGNITION_PLUGIN_FILE;
		} elseif ( defined( 'WEBINARIGNITION_PATH' ) && WEBINARIGNITION_PATH ) {
			$file = rtrim( (string) WEBINARIGNITION_PATH, '/\\' ) . '/webinarignition.php';
		} else {
			$file = dirname( __DIR__ ) . '/webinarignition.php';
		}

		$basename = plugin_basename( $file );
		if ( '' === $basename ) {
			return false;
		}

		return isset( $transient->response[ $basename ] );
	}

	/**
	 * Adresse der Verbinden-Karte im Assistenten (Tobias 2026-11-09).
	 *
	 * Der Knopf oeffnet die Karte an Ort und Stelle; diese Adresse ist der Weg ohne dieses JS
	 * und die Adresse, die ein Host kopieren kann. Sie zeigt auf die Agenten-Seite, die
	 * dieselbe Karte im Banner-Slot traegt, nicht auf die Konto-Seite (die ist ohne Verbindung
	 * gar nicht registriert, siehe wi_agent_version_connect_url()).
	 *
	 * Bedingung wie inc/menu.php:697: die Seite `webinarignition_agent` wird von
	 * wi_agent_admin_menu() nur bei aktivem Agenten registriert. Ohne Agent faellt der Weg auf
	 * den klassischen Wizard zurueck, statt in "Cannot load" zu enden.
	 *
	 * @return string
	 */
	function wi_agent_connect_card_url() {
		$agent_page = function_exists( 'wi_agent_is_enabled' ) && wi_agent_is_enabled();
		if ( ! $agent_page ) {
			return admin_url( 'admin.php?page=webinarignition-dashboard&create' );
		}
		return add_query_arg(
			array(
				'page'       => 'webinarignition_agent',
				'wi_connect' => '1',
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Konto-Seite des Kunden (Lizenz aktivieren). Nutzt die vorhandene Freemius-Konto-URL,
	 * faellt auf dieselbe Dashboard-Seite zurueck, die UI/index.php schon verwendet.
	 *
	 * @return string
	 */
	function wi_agent_version_account_url() {
		if ( function_exists( 'webinarignition_fs' ) ) {
			$fs = webinarignition_fs();
			if ( is_object( $fs ) && method_exists( $fs, 'get_account_url' ) ) {
				$url = (string) $fs->get_account_url();
				if ( '' !== $url ) {
					return $url;
				}
			}
		}
		return admin_url( 'admin.php?page=webinarignition-dashboard-account' );
	}

	/**
	 * Gehoert die Verbinden-Karte in den Assistenten? (Tobias 2026-11-10)
	 *
	 * WARUM NICHT NUR DER HINWEIS: das freie Kontingent geht waehrend eines Gespraechs zu
	 * Ende. Der Hinweis entsteht dann ERST mit der Antwort, also lange nach dem Seitenaufbau.
	 * Wer die Karte nur bei vorhandenem Hinweis baut, liefert einen leeren Slot, und der Klick
	 * auf [Seite verbinden] deckt nichts auf: auf der TasteWp-Sandbox gemessen, der Host
	 * drueckte und die Seite blieb stehen.
	 *
	 * Deshalb: die Karte steht immer im HTML, sobald die Seite sich beim Relay nicht
	 * ausweisen kann. Sie ist versteckt, bis jemand sie aufdeckt, und verschwindet mit der
	 * Sperre, sobald Install-ID oder Lizenz da sind (dieselbe Bedingung wie
	 * wi_ai_relay_gate_clear_if_connected()).
	 *
	 * @return bool
	 */
	function wi_agent_connect_card_needed() {
		if ( function_exists( 'wi_agent_version_notice' ) ) {
			$notice = wi_agent_version_notice();
			if ( is_array( $notice ) && isset( $notice['kind'] ) && 'connect' === (string) $notice['kind'] ) {
				return true;
			}
		}
		if ( ! function_exists( 'wi_ai_relay_install_id' ) || ! function_exists( 'wi_ai_relay_license_key' ) ) {
			return false;
		}
		return ( (int) wi_ai_relay_install_id() <= 0 && '' === (string) wi_ai_relay_license_key() );
	}

	/**
	 * Upgrade-Seite (Lizenz kaufen). Nutzt dieselbe Konstante, die UI/index.php
	 * als statusCheck->upgrade_url setzt.
	 *
	 * @return string
	 */
	function wi_agent_version_upgrade_url() {
		if ( function_exists( 'webinarignition_fs' ) ) {
			$fs = webinarignition_fs();
			if ( is_object( $fs ) && method_exists( $fs, 'get_upgrade_url' ) ) {
				$url = (string) $fs->get_upgrade_url();
				if ( '' !== $url ) {
					return $url;
				}
			}
		}
		if ( defined( 'WEBINARIGNITION_UPGRADE_LINK' ) && WEBINARIGNITION_UPGRADE_LINK ) {
			return (string) WEBINARIGNITION_UPGRADE_LINK;
		}
		return 'https://webinarignition.com/pricing/';
	}

	/**
	 * Ziel fuer den Verbinden-Chip: die Verbindungskarte wieder oeffnen.
	 *
	 * NICHT die Konto-Seite: die registriert inc/menu.php nur bei is_registered() und
	 * is_tracking_allowed(), eine nicht verbundene Seite landet dort in "Cannot load".
	 * Vorhandene Adresse aus inc/wi-optin-pending-ui.php (derselbe Weg wie der Menue-Eintrag
	 * vor dem Opt-in), also nicht ein zweites Mal gebaut.
	 *
	 * @return string
	 */
	function wi_agent_version_connect_url() {
		if ( function_exists( 'wi_optin_pending_ui_reopen_url' ) ) {
			$url = (string) wi_optin_pending_ui_reopen_url();
			if ( '' !== $url ) {
				return $url;
			}
		}
		return admin_url( 'admin.php?page=webinarignition-dashboard#opt-in-box' );
	}

	/**
	 * Update-Seite in wp-admin (Plugin-Updates). Der Kunde klickt, er aktualisiert selbst —
	 * die KI installiert nie.
	 *
	 * Gefilterte Plugin-Liste statt `plugins.php?plugin_status=upgrade`: der Host soll Free
	 * und Premium in EINER Liste sehen und selbst entscheiden, was er aktualisiert. Die alte
	 * Ansicht filtert auf "Update verfuegbar" und blendet die andere Fassung aus.
	 *
	 * @return string
	 */
	function wi_agent_version_updates_url() {
		return admin_url( 'plugins.php?s=WebinarIgnition' );
	}

	/**
	 * Prompt-Regel fuer den Agenten, wenn ein Versions-Hinweis ansteht — an JEDER Tuer
	 * anzuhaengen, sonst weiss das Modell nichts davon und raet.
	 *
	 * @return string Leer, wenn kein Hinweis ansteht.
	 */
	function wi_agent_version_section() {
		$notice = wi_agent_version_notice();
		if ( ! $notice ) {
			return '';
		}
		if ( 'license' === $notice['kind'] ) {
			return "\n\nVERSION GATE (hard, Tobias 2026-10-15): The host's plugin is older than this feature needs, AND his premium code runs without an active licence — so he cannot update until the licence is active. Do NOT try to work around it and do NOT invent another route. Say in ONE short line that the update needs an active licence, and point him at the two offered chips (activate licence / buy licence). Never claim the feature worked.";
		}
		if ( 'connect' === $notice['kind'] ) {
			return "\n\nCONNECT GATE (hard, Tobias 2026-11-07): This site has not connected itself to the WebinarIgnition service yet, so the assistant cannot run. Do NOT invent a workaround, do NOT ask for keys in the chat, and do NOT claim the feature worked. Say in ONE short line that the site has to be connected, and point him at the offered chip (connect site): it opens the account page where the connection card sits.";
		}
		return "\n\nVERSION GATE (hard, Tobias 2026-10-15): The host's plugin is older than the feature he is reaching for. Do NOT pretend it worked, do NOT invent a workaround, and do NOT blame him. Say in ONE short line that this needs a newer plugin version, and point him at the offered chip (install the new version) — he clicks and updates himself.";
	}
}
