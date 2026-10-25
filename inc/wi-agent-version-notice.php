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
	 * Liest nur: den vom Relay gemeldeten Hinweis (wi_ai_relay_version_notice()) und den
	 * lokalen Freemius-Zustand. Loest selbst keinen Relay-Aufruf aus und schreibt nichts.
	 *
	 * @return array{kind:string,text:string,chips:array<int,array{label:string,url:string,new_tab:bool,primary:bool,action:string}>,min_version:string}|null
	 */
	function wi_agent_version_notice() {
		if ( ! function_exists( 'wi_ai_relay_version_notice' ) ) {
			return null;
		}
		$relay = wi_ai_relay_version_notice();
		if ( empty( $relay['needs_version'] ) ) {
			return null;
		}

		// Fall B: Premium-Code liegt vor, aber keine gueltige Lizenz — das Update ist
		// gesperrt, bis die Lizenz aktiv ist. Nur das Plugin kann das beurteilen.
		$premium_without_license = false;
		if ( function_exists( 'webinarignition_fs' ) ) {
			$fs = webinarignition_fs();
			if ( is_object( $fs ) && method_exists( $fs, 'is_premium' ) && method_exists( $fs, 'can_use_premium_code' ) ) {
				$premium_without_license = (bool) $fs->is_premium() && ! $fs->can_use_premium_code();
			}
		}

		if ( $premium_without_license ) {
			return array(
				'kind'        => 'license',
				'text'        => __( 'An active licence is required for the update.', 'webinar-ignition' ),
				'chips'       => array(
					array(
						'label'   => __( 'Activate licence', 'webinar-ignition' ),
						'url'     => wi_agent_version_account_url(),
						'new_tab' => true,
						'primary' => true,
						'action'  => 'activate_license',
					),
					array(
						'label'   => __( 'Buy licence', 'webinar-ignition' ),
						'url'     => wi_agent_version_upgrade_url(),
						'new_tab' => true,
						'primary' => false,
						'action'  => 'buy_license',
					),
				),
				'min_version' => (string) $relay['min_version'],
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
	 * Update-Seite in wp-admin (Plugin-Updates). Der Kunde klickt, er aktualisiert selbst —
	 * die KI installiert nie.
	 *
	 * @return string
	 */
	function wi_agent_version_updates_url() {
		return admin_url( 'plugins.php?plugin_status=upgrade' );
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
		return "\n\nVERSION GATE (hard, Tobias 2026-10-15): The host's plugin is older than the feature he is reaching for. Do NOT pretend it worked, do NOT invent a workaround, and do NOT blame him. Say in ONE short line that this needs a newer plugin version, and point him at the offered chip (install the new version) — he clicks and updates himself.";
	}
}
