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
	 * aus. Die Schreiboperationen sind zwei Aufraeumungen: ein ueberholter Grund faellt, sobald
	 * die Seite verbunden ist (siehe wi_ai_relay_gate_reason()), und ein gemerktes `license`
	 * weicht der unbestaetigten Adresse ueber wi_ai_relay_notice_forget(), das `min_version`
	 * stehen laesst.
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
		// 22.11.2026 (OPTIN-40, Schritt 25): der Grund wird UNBEDINGT gelesen. Bis heute stand
		// er hinter `'' === $kind`, und ein gemerktes `license` verdeckte damit eine
		// unbestaetigte Adresse. Die Reihenfolge ist `update` vor `email_unverified` vor
		// `license`: ein Update-Gate bleibt, wie es ist.
		$wi_gate_reason = function_exists( 'wi_ai_relay_gate_reason' ) ? (string) wi_ai_relay_gate_reason() : '';
		if ( in_array( $wi_gate_reason, array( 'free_allowance_used', 'connect', 'email_unverified' ), true ) ) {
			if ( '' === $kind ) {
				$kind = 'connect';
			} elseif ( 'email_unverified' === $wi_gate_reason && 'update' !== $kind && ! $needs ) {
				// Die unbestaetigte Adresse schlaegt den gemerkten Lizenz-Hinweis. Der ueberholte
				// `license` wird einzeln aus dem Transienten genommen; `min_version` bleibt.
				$kind = 'connect';
				if ( function_exists( 'wi_ai_relay_notice_forget' ) ) {
					wi_ai_relay_notice_forget( 'license' );
				}
			}
		}
		// Tobias 2026-11-11: auch ohne gespeicherte Ablehnung ist eine angelegte, aber nicht
		// bestaetigte Installation noch nicht verbunden. Ohne das verschwand der Hinweis im
		// Assistenten vor der Bestaetigung, waehrend das Menue weiter "Seite verbinden" zeigte.
		if ( '' === $kind && function_exists( 'wi_agent_site_connection_state' ) && 'pending' === wi_agent_site_connection_state() ) {
			$kind = 'connect';
		}
		// Tobias 2026-11-13, Entscheidung C: steht die Installation schon und fehlt nur der
		// Klick in der Mail, ist "Connect site" der falsche Weg und der Lizenzsatz auch.
		// Gegenpruefung Opus: bei Premium-Bauart ohne Lizenz feuerte der Lizenzzweig zuerst und
		// zeigte "Lizenz nicht bestaetigt" samt Knopf "Activate license" ueber einer Karte, die
		// den Mail-Satz trug. Deshalb steht die Lage hier einmal, vor beiden Zweigen.
		$wi_mail_waiting = ( 'email_unverified' === $wi_gate_reason )
			|| ( function_exists( 'wi_agent_site_connection_state' ) && 'pending' === wi_agent_site_connection_state() );

		// OPTIN-49 (Tobias 2026-11-23): der Widerruf hat seinen eigenen Rueckkehrer, und er liest
		// den ZUSTAND, nicht einen gemerkten Grund. Ohne ihn gibt die Funktion bei leerem `$kind`
		// `null` (`:144`), dann fehlt das Banner UND `blocking`, und das Eingabefeld bliebe offen.
		// Ein anstehendes Update behaelt seinen Vorrang (OPTIN-40). Kein Funnel-Schritt: der Host
		// hat nicht ueber das Kontingent entschieden, er hat die Datenfreigabe abgewaehlt.
		// Der Grund reist nicht mit, beim Rueckweg faellt also nichts zu raeumen.
		if ( 'update' !== $kind
			&& function_exists( 'wi_agent_site_connection_state' )
			&& 'opted_out' === wi_agent_site_connection_state() ) {
			return array(
				'kind'        => 'connect',
				'text'        => function_exists( 'wi_ai_relay_license_notice' ) ? (string) wi_ai_relay_license_notice() : '',
				'chips'       => array(
					array(
						'label'   => __( 'Connect site', 'webinar-ignition' ),
						'url'     => wi_agent_connect_card_url(),
						'new_tab' => false,
						'primary' => true,
						'action'  => 'connect_site',
					),
				),
				'min_version' => '',
				'blocking'    => true,
			);
		}

		// 20.11.2026: eine abgelehnte Lizenz ist kein Ersatz fuer die Verbindung. Ist die Seite
		// gar nicht verbunden, gibt es kein Konto und keine Lizenz zu pruefen; der Weg ist die
		// Verbinden-Karte. Der Lizenzschirm bleibt nur fuer eine verbundene Seite.
		if ( 'license' === $kind
			&& function_exists( 'wi_agent_site_connection_state' )
			&& 'verified' !== wi_agent_site_connection_state() ) {
			$kind           = 'connect';
			$wi_gate_reason = 'connect';
		}

		// Tobias 2026-11-15 (§11y 3): der Ausweis entscheidet mit. Steht die Seite auf verified
		// und der Token laesst sich nicht holen, schwieg die Karte, waehrend die Panel-Flaeche
		// "KI wartet" sagte. Jetzt zeigen beide denselben Satz.
		if ( '' === $kind
			&& function_exists( 'wi_agent_site_connection_state' ) && 'verified' === wi_agent_site_connection_state()
			&& function_exists( 'wi_ai_relay_auth_enabled' ) && wi_ai_relay_auth_enabled() ) {
			$wi_token = function_exists( 'wi_ai_relay_token_get' ) ? (string) wi_ai_relay_token_get() : '';
			if ( '' === $wi_token ) {
				$wi_remembered = get_transient( 'wi_ai_relay_notice' );
				$wi_kind       = ( is_array( $wi_remembered ) && isset( $wi_remembered['notice'] ) )
					? sanitize_key( (string) $wi_remembered['notice'] )
					: '';
				if ( in_array( $wi_kind, array( 'license', 'connect' ), true ) ) {
					$kind = $wi_kind;
				} else {
					// 22.11.2026 (Schritt 32): ohne Aussage des Relays kein Lizenzsatz. Ein fehlender
					// Token ist keine abgelehnte Lizenz. Die Antwort nennt denselben Satz wie die
					// Verbindung, traegt keinen Knopf (er bote eine Handlung an, die hier nicht hilft)
					// und zaehlt keinen Funnel-Schritt. `kind=license` gibt es nur noch nach einer
					// Ablehnung des Relays, also wenn `wi_ai_relay_version_notice()` sie meldet.
					return array(
						'kind'        => 'connect',
						'text'        => function_exists( 'wi_ai_relay_license_notice' ) ? (string) wi_ai_relay_license_notice() : '',
						'chips'       => array(),
						'min_version' => '',
						'blocking'    => true,
					);
				}
			}
		}

		// Der Hinweis kann auch ohne Versions-Gate anstehen: `connect` (die Seite hat sich
		// nicht ausgewiesen) und `license` (der Relay hat eine Lizenz abgelehnt).
		if ( ! $needs && '' === $kind ) {
			return null;
		}

		// Tobias 2026-11-16 (Schnitt): Premium ohne Lizenz verhaelt sich wie Free. Die Bauart
		// allein ist kein Grund fuer einen Lizenzschirm. Der Relay behandelt eine
		// Premium-Installation ohne Lizenz ohnehin als free (src/token/issuer.js:113-119) und
		// gibt ihr die freien Antworten, danach kommt der Opt-in. Bis heute setzte
		// wi_ai_relay_premium_build() && ! can_use_premium_code() genau diesen Schirm mit
		// blocking => true, und der Host konnte nicht tippen, bevor er je eine Antwort sah
		// (gemessen auf /lab, 16.11.). Der Lizenzzweig steht deshalb nur noch, wenn der Relay
		// selbst eine Lizenz ablehnt, und er sperrt den Chat nie.
		if ( 'license' === $kind && ! $wi_mail_waiting ) {
			// Zwei Lagen, zwei Saetze: steht ein Versions-Gate an, ist das Update gesperrt und
			// der Satz sagt das. Kommt der Lizenz-Fall ohne Update (KI allein gesperrt, Relay
			// meldet `license`), waere "for the update" falsch; dann gilt der Satz, den das
			// Produkt schon hat (wortgleich mit wi_ai_relay_license_notice()).
			$text = $needs
				? __( 'An active licence is required for the update.', 'webinar-ignition' )
				: ( function_exists( 'wi_ai_relay_license_notice' ) ? (string) wi_ai_relay_license_notice() : __( 'The AI Agent cannot confirm an active WebinarIgnition license right now. If yours is already active, try again in a minute. If not, activate or renew it here.', 'webinar-ignition' ) );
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
				// Tobias 2026-11-20: eine abgelehnte Lizenz ist ein Widerruf. Der Chat geht zu,
				// sonst tippt der Host gegen eine Wand, und die Karte mit dem Weg bleibt ohne
				// Wirkung. Vorher stand hier `false` (16.11.), weil die Bauart allein nicht
				// sperren sollte; dieser Zweig laeuft aber nur, wenn der Relay selbst ablehnt.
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
			if ( ! $wi_mail_waiting ) {
				$chips[] = array(
					'label'   => __( 'Connect site', 'webinar-ignition' ),
					'url'     => wi_agent_connect_card_url(),
					'new_tab' => false,
					'primary' => true,
					'action'  => 'connect_site',
				);
			}
			// Die Verbinden-Karte wird wirklich hingehalten: der Funnel-Schritt geht raus.
			// Zwei Wege, zwei Schritte, damit sie vergleichbar bleiben (Tobias 2026-11-09):
			// freies Kontingent aufgebraucht = neuer Weg (ab Frage 3), das Nein eines
			// fehlgeschlagenen Zuges = alter Weg.
			if ( function_exists( 'wi_agent_optin_funnel_seen' ) ) {
				wi_agent_optin_funnel_seen( 'free_allowance_used' === $wi_gate_reason ? 'after_two' : 'activation' );
			}
			// Tobias 2026-11-11 und 13.11.: steht die Installation schon, ist der Satz der
			// Bestaetigung richtig, nicht der Aufforderung zum Verbinden.
			// 22.11.2026 (OPTIN-44): der Mail-Satz hat EINE Quelle, wi_ai_relay_license_notice()
			// in inc/wi-ai-relay-auth.php. Der kurze Satz "Almost there: confirm your email and
			// the assistant starts" faellt als Doppelung weg.
			$wi_connect_text = __( 'Connect this site for the assistant', 'webinar-ignition' );
			if ( $wi_mail_waiting ) {
				$wi_mail_text = function_exists( 'wi_ai_relay_license_notice' ) ? (string) wi_ai_relay_license_notice() : '';
				if ( '' !== $wi_mail_text ) {
					$wi_connect_text = $wi_mail_text;
				}
			}
			return array(
				'kind'        => 'connect',
				'text'        => $wi_connect_text,
				'chips'       => $chips,
				'min_version' => '',
				'blocking'    => ! $wi_mail_waiting,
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
	 * Deshalb: die Karte steht immer im HTML, solange die Seite nicht bestaetigt ist. Sie ist
	 * versteckt, bis jemand sie aufdeckt (vierte Frage, Chip, `?wi_connect=1`).
	 *
	 * 21.11.2026 (Tobias, gemessen): die alte Bedingung fragte nach Install-ID UND Lizenz. Sobald
	 * der Relay beim ersten Zug eine Install-ID vergab, die Seite aber unbestaetigt blieb, war
	 * die Karte gar nicht mehr im Markup — und die vierte Frage konnte sie nicht aufdecken.
	 * Jetzt entscheidet der Zustand allein: alles ausser `verified` bekommt die Karte ins HTML.
	 *
	 * @return bool
	 */
	function wi_agent_connect_card_needed() {
		if ( ! function_exists( 'wi_agent_site_connection_state' ) ) {
			return false;
		}
		return 'verified' !== (string) wi_agent_site_connection_state();
	}

	/**
	 * Ist die Verbinden-Karte jetzt offen? (Plan 39; Fassung 2, Tobias 2026-11-23)
	 *
	 * WARUM EINE ZWEITE FRAGE: `wi_agent_connect_card_needed()` sagt, ob die Karte ins HTML
	 * gehoert. Sie gehoert auch dorthin, wenn der Relay nur `connect` gemeldet hatte; dieses
	 * `connect` entsteht bei JEDEM Relay-Nein (`site_not_activated`), also schon beim ersten
	 * Aufbau einer frischen Seite. Offen ist sie deshalb nur, wenn der Opt-in ansteht.
	 *
	 * 23.11.2026 (Tobias): die Sichtbarkeit liest den ZUSTAND, nicht das spaetere Ereignis
	 * (Skill `wi-zustand-vor-ereignis`). Die Gegenpruefung vom 17.11. hatte `remaining === 0`
	 * hier bewusst ausgeschlossen, mit dem Satz "Die Karte kommt mit der vierten gehaltenen
	 * Frage, nicht vorher". Auf `/funnel4` stand danach `used=3`, `remaining=0`,
	 * `reveal=false`, und der Host sah im Chat nichts, obwohl sein Kontingent laengst
	 * verbraucht war. Tobias hat diese Entscheidung gekippt: der Zaehler sagt es, der Aufbau
	 * zeigt es, ein Neuladen nimmt es nicht weg. Kein Klick, keine vierte Frage noetig.
	 *
	 * Der Rumpf ist deshalb nur noch die eine Frage aus `wi_agent_connect_card_mode()`:
	 * `pending`, `opted_out` (OPTIN-49), die zwei Gate-Gruende und `0 === remaining`.
	 * Verbunden ('verified') braucht sie nie. Zwei Fragen, eine Antwort, eine Funktion.
	 *
	 * @return bool
	 */
	function wi_agent_connect_card_reveal() {
		if ( ! function_exists( 'wi_agent_site_connection_state' ) ) {
			return false;
		}
		return '' !== (string) wi_agent_connect_card_mode();
	}

	/**
	 * Welche Flaeche der Mini im Chat zeigt (Tobias 2026-11-21).
	 *
	 * `pending`  = die Adresse wartet auf die Bestaetigung. Im Mini steht dieselbe Karte wie im
	 *              `capture`, nur offen: der Host kann die Adresse hier aendern (22.11.2026).
	 * `capture`  = die Adresse fehlt oder das freie Kontingent ist verbraucht. Die Karte aus
	 *              dem Partial wartet versteckt im Slot und kommt mit der vierten Frage.
	 * `''`       = keine Flaeche.
	 *
	 * WARUM NEBEN `wi_agent_connect_card_reveal()`: die alte Funktion bleibt fuer den grossen
	 * Assistenten, dort ist das Feld zum Aendern der Adresse gewollt. Der Mini braucht die
	 * Unterscheidung "Zeile offen" gegen "Karte versteckt", und die kann nur der Server treffen.
	 *
	 * Der letzte Zweig ist der lokale Fall: im Mini haelt der Browser die vierte Frage selbst
	 * (`feaFreeTurnsExhausted`), der Relay lehnt dort nie ab. Ohne `remaining === 0` oeffnete
	 * die vierte Frage die Karte nie.
	 *
	 * @return string 'pending' | 'capture' | ''
	 */
	function wi_agent_connect_card_mode() {
		if ( ! function_exists( 'wi_agent_site_connection_state' ) ) {
			return '';
		}
		$state = (string) wi_agent_site_connection_state();
		if ( 'verified' === $state ) {
			return '';
		}
		// OPTIN-49: der Widerruf braucht die Adresse wieder, also die Karte im `capture`.
		if ( 'opted_out' === $state ) {
			return 'capture';
		}
		if ( 'pending' === $state ) {
			return 'pending';
		}
		$reason = function_exists( 'wi_ai_relay_gate_reason' ) ? (string) wi_ai_relay_gate_reason() : '';
		if ( in_array( $reason, array( 'free_allowance_used', 'email_unverified' ), true ) ) {
			return 'capture';
		}
		if ( function_exists( 'wi_ai_relay_free_turns_state' ) ) {
			$turns = wi_ai_relay_free_turns_state();
			if ( is_array( $turns ) && isset( $turns['remaining'] ) && 0 === (int) $turns['remaining'] ) {
				return 'capture';
			}
		}
		return '';
	}

	/**
	 * Die Zeile ueber der Karte, EINE Quelle fuer Server und Browser (Plan 39).
	 *
	 * Sie sitzt IM Slot ueber der Karte, nicht im Verlauf: ein Neuaufbau des Verlaufs wirft sie
	 * damit nicht weg, und sie steht immer direkt ueber dem Feld, zu dem sie fuehrt.
	 *
	 * Drei Lagen, zwei Saetze (22.11.2026, OPTIN-40/44):
	 *   - die Adresse ist unbestaetigt: der Bestaetigungssatz aus wi_ai_relay_license_notice(),
	 *     EINE Quelle. Das gilt auch im Zustand `pending`; der fruehe Rueckkehr-Zweig fuer
	 *     `pending` ist weg, `pending` ist jetzt ein Unterfall des Gate-Grundes.
	 *   - freie Antworten verbraucht: leer, der Satz steht seit 21.11.2026 in der Karte selbst.
	 * Sonst die Einladung: der Host hat den Chip gedrueckt, es fehlt nur die Adresse. Kein
	 * Status, keine Behauptung ueber eine Mail.
	 *
	 * @return string Unescaped text, der Aufrufer escaped.
	 */
	function wi_agent_connect_card_line() {
		// OPTIN-49: der Widerruf steht VOR der Kontingent-Wache. Bei 3 von 3 behauptete der Kopf
		// sonst "I'll answer your saved question", und nach einem Opt-out gibt es keine gemerkte
		// Frage. Auch vor dem Mail-Zweig: der Satz des Widerrufs ist die Lage.
		if ( function_exists( 'wi_agent_site_connection_state' ) && 'opted_out' === wi_agent_site_connection_state() ) {
			return function_exists( 'wi_ai_relay_license_notice' ) ? (string) wi_ai_relay_license_notice() : '';
		}
		$wi_reason = function_exists( 'wi_ai_relay_gate_reason' ) ? (string) wi_ai_relay_gate_reason() : '';
		if ( 'email_unverified' === $wi_reason ) {
			return function_exists( 'wi_ai_relay_license_notice' ) ? (string) wi_ai_relay_license_notice() : '';
		}
		if ( function_exists( 'wi_ai_relay_free_turns_state' ) ) {
			$turns = wi_ai_relay_free_turns_state();
			if ( is_array( $turns ) && isset( $turns['remaining'] ) && 0 === (int) $turns['remaining'] ) {
				// 21.11.2026: der Satz steht jetzt als erste Zeile in der Karte, zwei Bloecke mit
				// derselben Bitte waren einer zu viel. Der Slot ueber der Karte bleibt leer.
				return '';
			}
		}
		return __( 'Connect this site for the assistant', 'webinar-ignition' );
	}

	/**
	 * Die Zeile statt nichts bei freiem Kontingent (Plan 39, Fassung 2, Tobias 2026-11-23).
	 *
	 * WARUM: `wi_agent_connect_card_reveal()` oeffnet die Karte bei `pending`, `opted_out`,
	 * den zwei Gate-Gruenden und `0 === remaining`. Bei freiem Kontingent bleibt sie versteckt
	 * im HTML, und ohne diese Zeile sieht der Host keinen Weg, sie zu oeffnen. Die Zeile traegt
	 * den BESTEHENDEN Satz aus `wi_agent_connect_card_line()`, keinen zweiten Wortlaut.
	 *
	 * Sie gibt leer zurueck, sobald die Karte selbst schon der naechste Schritt ist
	 * (`wi_agent_connect_card_mode()` nicht leer), und auf einer verbundenen Seite. Nur der
	 * Server entscheidet, der Browser deckt auf. Im Skript verschwindet die Zeile, sobald die
	 * Karte sichtbar ist (`wiSyncConnectPrompt`, `feaSyncConnectPrompt`).
	 *
	 * @return string Escaped markup; leer, wenn keine Zeile ansteht.
	 */
	function wi_agent_connect_card_prompt() {
		if ( ! wi_agent_connect_card_needed() ) {
			return '';
		}
		if ( '' !== (string) wi_agent_connect_card_mode() ) {
			return '';
		}
		$line = (string) wi_agent_connect_card_line();
		if ( '' === $line ) {
			return '';
		}
		return '<button type="button" class="wi-agent-connect-prompt" data-wi-connect-open="1">' . esc_html( $line ) . '</button>';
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
		return 'https://webinarignition.com/#pricing';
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
