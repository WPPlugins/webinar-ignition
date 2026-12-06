<?php
/**
 * Frontend Edit Agent (P136 · W3–W6).
 *
 * A small, floating edit prompt on WebinarIgnition-rendered participant surfaces
 * (registration first) that is visible ONLY to logged-in admins. The host types
 * (or speaks) what he wants to change, optionally quotes the exact text he selected,
 * and the request goes through the existing chat engine (POST wi/v1/agent/chat) —
 * this file is only a new SHELL, not a second brain. The kernel's own tools
 * (wi_improve_webinar / wi_configure_webinar / wi_update_settings) do the writing.
 *
 * Reuses the wi_host_task_bar gate verbatim: is_admin() / ! is_user_logged_in() /
 * ! current_user_can( 'manage_options' ) + wi_user_can_bypass_wi_funnel_guest_redirects()
 * — so a logged-out visitor gets ZERO markup and ZERO enqueued CSS/JS. The enqueue
 * decision runs early (wp_enqueue_scripts), the markup prints late (wp_footer 99) with a
 * `hidden` attribute, exactly like inc/wi-host-task-bar.php.
 *
 * Verlauf: one deterministic session id per campaign (`fe<campaign_id>`) through the
 * existing REST /agent/sessions GET/POST store, so the history survives reloads.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_frontend_edit_agent_current_url' ) ) {
	/**
	 * The current request URL without its query string (path only), for surface detection.
	 *
	 * @return string
	 */
	function wi_frontend_edit_agent_current_url() {
		$path = '';
		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			$path = (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );
		}
		return untrailingslashit( home_url( '' !== $path ? $path : '/' ) );
	}
}

if ( ! function_exists( 'wi_frontend_edit_agent_surface' ) ) {
	/**
	 * Which participant surface we are on: registration | thankyou | webinar. Defaults to
	 * 'registration' — the reg shortcode is often embedded on an arbitrary page whose URL does
	 * not match any of the three campaign permalinks.
	 *
	 * @param int $webinar_id Campaign id.
	 * @param int $post_id    Queried post id (0 when unknown).
	 * @return string
	 */
	function wi_frontend_edit_agent_surface( $webinar_id, $post_id ) {
		$surface = 'registration';
		if ( ! class_exists( 'WebinarignitionManager' ) || ! method_exists( 'WebinarignitionManager', 'webinarignition_get_webinar_data' ) || ! method_exists( 'WebinarignitionManager', 'webinarignition_get_permalink' ) ) {
			return $surface;
		}
		$data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( ! is_object( $data ) ) {
			return $surface;
		}
		$current = untrailingslashit( wi_frontend_edit_agent_current_url() );
		foreach ( array( 'registration' => 'registration', 'thankyou' => 'thankyou', 'webinar' => 'webinar' ) as $kind => $surface_name ) {
			$link = (string) WebinarignitionManager::webinarignition_get_permalink( $data, $kind );
			if ( '' === $link ) {
				continue;
			}
			$link_path = untrailingslashit( (string) wp_parse_url( $link, PHP_URL_PATH ) );
			if ( '' === $link_path ) {
				$link_path = untrailingslashit( $link );
			}
			if ( $current === untrailingslashit( home_url( $link_path ) ) || $current === $link_path ) {
				return $surface_name;
			}
		}
		return $surface;
	}
}

if ( ! function_exists( 'wi_frontend_edit_agent_admin_campaign_id' ) ) {
	/**
	 * Campaign id behind an admin request, when the host is on the je-Webinar editor screen
	 * (admin.php?page=webinarignition-dashboard&id=<id>). 0 on every other admin screen.
	 *
	 * @return int
	 */
	function wi_frontend_edit_agent_admin_campaign_id() {
		if ( ! is_admin() || ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return 0;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '';
		if ( 'webinarignition-dashboard' !== $page ) {
			return 0;
		}
		$webinar_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		return $webinar_id;
	}
}

if ( ! function_exists( 'wi_frontend_edit_agent_admin_settings_module' ) ) {
	/**
	 * Stufe 2 (2026-09-06): steht der Host auf einer globalen Einstellungs-Seite
	 * (admin.php?page=webinarignition_settings&tab=...), liefert diese Funktion den Modul-Slug DER
	 * offenen Settings-Tab-Seite ('settings-general' | 'settings-email-templates' |
	 * 'settings-webhooks'). Auf jedem anderen Admin-Schirm ''.
	 *
	 * Das Modul-Register ist eine Quelle: der Slug muss vom Relay als agent-chat-module-<slug>.txt
	 * mitgeliefert werden (wi_agent_chat_prompt_module); kennt das Plugin den Slug nicht, faellt
	 * die Mini-Antwort auf die schlanke Basis zurueck (bisheriges Verhalten, keine Regression).
	 *
	 * @return string Modul-Slug oder ''.
	 */
	function wi_frontend_edit_agent_admin_settings_module() {
		if ( ! is_admin() || ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '';
		if ( 'webinarignition_settings' !== $page ) {
			return '';
		}
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( (string) wp_unslash( $_GET['tab'] ) ) : '';
		$slug = '';
		switch ( $tab ) {
			case 'webhooks':
				$slug = 'settings-webhooks';
				break;
			case 'email-templates':
				$slug = 'settings-email-templates';
				break;
			case 'general':
			default:
				$slug = 'settings-general';
				break;
		}
		// Nur Slugs, die der Relay wirklich liefert (eine Quelle) — sonst leer.
		if ( function_exists( 'wi_agent_chat_prompt_module' ) && '' === wi_agent_chat_prompt_module( $slug ) ) {
			$slug = '';
		}
		return $slug;
	}
}

if ( ! function_exists( 'wi_frontend_edit_agent_console_campaign_id' ) ) {
	/**
	 * Stufe 2 (2026-09-06): steht der Host auf der Live-Konsole (Frontend-Pfad /wi-console/<id>/
	 * bzw. ?wi_console=1&wi_console_id=<id>), liefert diese Funktion die Kampagnen-Id. Sonst 0.
	 *
	 * Die Konsole ist eine Frontend-Route (wi-console-routing.php), aber admin-gated — der Mini
	 * darf dort als Modul 'console' stehen (Teilnehmerzahl/Raum), Session fe<id> wie auf der
	 * Teilnehmer-Seite derselben Kampagne.
	 *
	 * @return int Kampagnen-Id oder 0.
	 */
	function wi_frontend_edit_agent_console_campaign_id() {
		if ( is_admin() || ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return 0;
		}
		$is_console = absint( get_query_var( 'wi_console' ) );
		if ( $is_console < 1 && isset( $_GET['console'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$is_console = 1;
		}
		if ( $is_console < 1 ) {
			return 0;
		}
		$id = absint( get_query_var( 'wi_console_id' ) );
		if ( $id > 0 ) {
			return $id;
		}
		// ?console=<id> (Alt-Login der Konsole) als Fallback.
		$qid = isset( $_GET['console'] ) ? absint( $_GET['console'] ) : 0;
		return $qid;
	}
}

if ( ! function_exists( 'wi_agent_ask_link' ) ) {
	/**
	 * Global rule (Tobias 2026-09-14): a HINT the assistant could answer becomes a LINK that opens
	 * the Mini agent with the instruction already typed in — the host only sends it, and may edit
	 * the wording first. Where the Mini IS on the screen (campaign editor, live console) the link
	 * stays on the page and opens it directly; ONLY when no Mini is on the screen (e.g. the WP
	 * dashboard) does the link point to the webinar overview, where the Mini loads and fills the
	 * same prompt (hash #wi-ask=). One helper, so every hint behaves the same.
	 *
	 * @param string $prompt      Instruction to pre-fill (already translated by the caller).
	 * @param int    $campaign_id Optional campaign; when given, the prompt names it, because the
	 *                            overview Mini does not know which webinar a hint was about.
	 * @param string $label       Visible link text. Empty = the prompt itself.
	 * @param string $class       Extra CSS class(es).
	 * @return string Escaped <a> markup, or '' when there is no prompt.
	 */
	function wi_agent_ask_link( $prompt, $campaign_id = 0, $label = '', $class = '' ) {
		$prompt = trim( (string) $prompt );
		if ( '' === $prompt ) {
			return '';
		}
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id > 0 && false === strpos( $prompt, '#' . $campaign_id ) ) {
			$title = '';
			if ( class_exists( 'WebinarignitionManager' ) ) {
				$data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
				if ( is_object( $data ) && ! empty( $data->appname ) ) {
					$title = (string) $data->appname;
				}
			}
			$prompt .= ' (Webinar #' . $campaign_id . ( '' !== $title ? ': ' . $title : '' ) . ')';
		}
		$label = ( '' !== trim( (string) $label ) ) ? (string) $label : $prompt;
		// Nur wenn KEIN Mini auf dieser Seite ist, zeigt der Link auf die Webinar-Uebersicht (dort
		// oeffnet der Mini per #wi-ask=). Ist der Mini hier, bleibt der Link auf der Seite und
		// oeffnet ihn direkt. Die Entscheidung liest dieselbe Aufloesung, die auch ueber den Mini
		// entscheidet — eine Quelle, kein zweites Raten.
		$mini_here = false;
		if ( function_exists( 'wi_frontend_edit_agent_resolve' ) ) {
			$resolved  = wi_frontend_edit_agent_resolve();
			$mini_here = ( is_array( $resolved ) && ! empty( $resolved['surface'] ) );
		}
		$href = ( $mini_here ? '' : admin_url( 'admin.php?page=webinarignition-dashboard' ) ) . '#wi-ask=' . rawurlencode( $prompt );
		$cls  = 'wi-agent-ask' . ( '' !== trim( (string) $class ) ? ' ' . (string) $class : '' );
		return '<a href="' . esc_url( $href ) . '" class="' . esc_attr( $cls ) . '" data-wi-ask="' . esc_attr( $prompt ) . '" rel="nofollow">' . esc_html( $label ) . '</a>';
	}
}

if ( ! function_exists( 'wi_agent_ask_bootstrap' ) ) {
	/**
	 * Print (once) the small script every ask-link needs: open the Mini and fill the prompt, or —
	 * when the Mini is not on this screen — navigate to the webinar overview with the prompt in the
	 * hash, where the Mini then opens and fills it. Deliberately self-contained: it drives only the
	 * DOM the Mini already exposes (#wi-fea-fab / #wi-fea-panel / #wi-fea-input), never its JS
	 * internals, so a change to the Mini cannot break a hint link.
	 *
	 * @return void
	 */
	function wi_agent_ask_bootstrap() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done   = true;
		$target = admin_url( 'admin.php?page=webinarignition-dashboard' );
		?>
<script>
( function () {
	var TARGET = <?php echo wp_json_encode( $target ); ?>;
	// Tobias 2026-11-12: der Mini muss auf DIESER Seite aufgehen, nicht im Studio.
	// Der Grund fuer die alte Ausweichung war eine Wettlaufsituation, kein fehlender Mini:
	// die Hinweis-Links stehen im Seiteninhalt, das Mini-Markup kommt erst im Footer
	// (wp_footer, Prioritaet 99). Ein Tipp in diesem Fenster fand #wi-fea-input noch nicht,
	// der Link lief auf seinen #wi-ask-Anker, und der 500-ms-Lauf unten schickte die Seite
	// ins wp-admin. Deshalb: immer preventDefault, und auf das Mini warten statt springen.
	var WAIT_MS = 3000, STEP_MS = 100;
	function withInput( cb, onFail, waited ) {
		waited = waited || 0;
		var input = document.getElementById( 'wi-fea-input' );
		if ( input ) { cb( input ); return; }
		if ( waited >= WAIT_MS ) { onFail(); return; }
		window.setTimeout( function () { withInput( cb, onFail, waited + STEP_MS ); }, STEP_MS );
	}
	function fillAndOpen( input, prompt ) {
		var panel = document.getElementById( 'wi-fea-panel' );
		var fab = document.getElementById( 'wi-fea-fab' );
		if ( panel && panel.hidden && fab ) { fab.click(); }
		try {
			input.value = prompt;
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			input.focus();
			input.setSelectionRange( prompt.length, prompt.length );
		} catch ( e ) { /* ignore */ }
	}
	function feaAsk( prompt ) {
		if ( ! prompt ) { return; }
		withInput( function ( input ) {
			fillAndOpen( input, prompt );
		}, function () {
			// Erst wenn das Mini nach 3 s wirklich nicht da ist, ist die Uebergabe ehrlich.
			window.location.href = TARGET + '#wi-ask=' + encodeURIComponent( prompt );
		} );
	}
	window.wiFeaAsk = window.wiFeaAsk || feaAsk;
	document.addEventListener( 'click', function ( ev ) {
		var a = ev.target && ev.target.closest ? ev.target.closest( 'a[data-wi-ask]' ) : null;
		if ( ! a ) { return; }
		// Immer abfangen: ohne preventDefault laeuft der Link auf den Anker und die Seite
		// landet beim naechsten Laden im Studio, obwohl der Mini hier steht.
		ev.preventDefault();
		window.wiFeaAsk( a.getAttribute( 'data-wi-ask' ) || '' );
	} );
	try {
		var m = /[#&]wi-ask=([^&]+)/.exec( window.location.hash || '' );
		if ( m ) {
			var p = decodeURIComponent( m[ 1 ].replace( /\+/g, ' ' ) );
			window.setTimeout( function () {
				withInput( function ( input ) {
					fillAndOpen( input, p );
					// Anker aus der Adresse nehmen, sonst fuellt ein Neuladen dieselbe Frage erneut.
					try {
						history.replaceState( null, '', window.location.pathname + window.location.search );
					} catch ( e ) { /* ignore */ }
				}, function () {} );
			}, 300 );
		}
	} catch ( e ) { /* ignore */ }
} )();
</script>
		<?php
	}
}

if ( ! function_exists( 'wi_agent_ask_footer_bootstrap' ) ) {
	/**
	 * Print the ask-bootstrap on every WI admin screen (after the Mini markup, priority 100), so a
	 * link that navigated here with #wi-ask=… can open the Mini and fill the prompt even on a page
	 * that renders no funnel hint itself (e.g. the webinar overview). Harmless elsewhere: the script
	 * only acts on `a[data-wi-ask]` and on the #wi-ask hash.
	 *
	 * @return void
	 */
	function wi_agent_ask_footer_bootstrap() {
		if ( ! is_admin() || ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 0 !== strpos( (string) $page, 'webinarignition' ) ) {
			return;
		}
		wi_agent_ask_bootstrap();
	}
	add_action( 'admin_footer', 'wi_agent_ask_footer_bootstrap', 100 );
}

if ( ! function_exists( 'wi_agent_freemius_connect_page_mark' ) ) {
	/**
	 * Merkt, dass Freemius in diesem Request seine Verbindungsseite zeichnet.
	 *
	 * Das SDK ersetzt den Menuepunkt der Seite durch "Connect the assistant?", solange die Seite
	 * nicht verbunden ist (`override_plugin_menu_with_activation` -> templates/connect.php). Auf
	 * dieser Seite gibt es den Mini-Agenten nicht (Tobias, 2026-11-20): er braucht erst das
	 * Opt-in, das genau diese Seite anbietet.
	 *
	 * Gemessen am 20.11.: `is_activation_mode()` allein taugt nicht, lokal ist es true, waehrend
	 * das Dashboard normal zeichnet. Deshalb der Filter, den das SDK um das Template legt:
	 * `fs_templates/connect.php_webinar-ignition` (fs_apply_filter(), Affix = Slug).
	 *
	 * @param string $html Gerendertes Template.
	 * @return string Unveraendert.
	 */
	function wi_agent_freemius_connect_page_mark( $html ) {
		$GLOBALS['wi_fs_connect_page_rendered'] = true;
		return $html;
	}
	add_filter( 'fs_templates/connect.php_webinar-ignition', 'wi_agent_freemius_connect_page_mark', 1 );
}

if ( ! function_exists( 'wi_frontend_edit_agent_resolve' ) ) {
	/**
	 * Decide whether this request gets the edit agent, and gather its context. Pure decision —
	 * no output and no enqueue, so it can run early while the markup still prints late.
	 *
	 * Frontend: on a resolved participant page (registration/thankyou/webinar) for a logged-in
	 * admin. Backend: on the je-Webinar editor screen of that campaign. Jeder Admin bekommt eine
	 * EIGENE Zeile (fea<campaign_id>u<uid>) — der Mini nutzt die geteilte Studio-Zeile
	 * fe<campaign_id> nicht mehr, sonst ueberschreiben sich Mini- und Studio-Verlauf auf derselben
	 * Kampagne.
	 *
	 * @return array Empty when the agent must not show; otherwise webinar_id / surface / page_url / session_id.
	 */
	function wi_frontend_edit_agent_resolve() {
		// Stufe 2 (2026-09-06): Einstellungs-Seiten und Live-Konsole sind EIGENE Oberflaechen des
		// Mini — sie tragen das Modul DER offenen Seite, nicht eine Kampagnen-Seite. Ohne einen
		// dieser Schirme verhaelt sich resolve() exakt wie bisher (Reg/TY/Raum + je-Editor).
		if ( is_admin() ) {
			// Globale Einstellungs-Seite (webinarignition_settings + tab) — keine Kampagne.
			$settings_module = wi_frontend_edit_agent_admin_settings_module();
			if ( '' !== $settings_module ) {
				return array(
					'webinar_id' => 0,
					'surface'    => 'settings',
					'page_url'   => '',
					'session_id' => 'feasettingsu' . (int) get_current_user_id(),
					'module'     => $settings_module,
				);
			}
			$webinar_id = wi_frontend_edit_agent_admin_campaign_id();
			if ( $webinar_id < 1 ) {
				// Support/Übersicht (Tobias 2026-09-12): die Webinar-Liste (webinarignition-dashboard
				// ohne id) bekommt den Mini als Support-Assistenten. Session fesupport, Modul
				// 'support' (kommt vom Relay; kennt der Relay den Slug nicht, bleibt das Modul leer
				// und die Antwort fällt auf die schlanke Basis zurück — kein Fehler).
				$wi_fea_page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '';
				if ( 'webinarignition-dashboard' === $wi_fea_page && ! isset( $_GET['create'] ) ) {
					return array(
						'webinar_id' => 0,
						'surface'    => 'overview',
						'page_url'   => '',
						'session_id' => 'feasupportu' . (int) get_current_user_id(),
						'module'     => ( function_exists( 'wi_agent_chat_prompt_module' ) && '' !== wi_agent_chat_prompt_module( 'support' ) ) ? 'support' : '',
					);
				}
				return array();
			}
			return array(
				'webinar_id' => $webinar_id,
				'surface'    => 'editor',
				'page_url'   => '',
				'session_id' => 'fea' . $webinar_id . 'u' . (int) get_current_user_id(),
			);
		}
		// Live-Konsole (Frontend-Route /wi-console/<id>/) — Kampagne vorhanden, Modul console.
		$console_id = wi_frontend_edit_agent_console_campaign_id();
		if ( $console_id > 0 ) {
			return array(
				'webinar_id' => $console_id,
				'surface'    => 'console',
				'page_url'   => wi_frontend_edit_agent_current_url(),
				'session_id' => 'fea' . $console_id . 'u' . (int) get_current_user_id(),
				'module'     => ( function_exists( 'wi_agent_chat_prompt_module' ) && '' !== wi_agent_chat_prompt_module( 'console' ) ) ? 'console' : '',
			);
		}
		// Same gate as wi_host_task_bar_collect_tasks(): the WI dashboard capability. Do not relax.
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return array();
		}
		$post_id = function_exists( 'get_queried_object_id' ) ? (int) get_queried_object_id() : 0;
		if ( ! function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' ) || ! wi_user_can_bypass_wi_funnel_guest_redirects( $post_id ) ) {
			return array();
		}
		if ( ! function_exists( 'wi_host_task_bar_resolve_campaign_id' ) ) {
			return array();
		}
		$webinar_id = (int) wi_host_task_bar_resolve_campaign_id( $post_id );
		if ( $webinar_id < 1 ) {
			return array();
		}
		return array(
			'webinar_id' => $webinar_id,
			'surface'    => wi_frontend_edit_agent_surface( $webinar_id, $post_id ),
			'page_url'   => wi_frontend_edit_agent_current_url(),
			'session_id' => 'fea' . $webinar_id . 'u' . (int) get_current_user_id(),
		);
	}
}

if ( ! function_exists( 'wi_frontend_edit_agent_permalinks' ) ) {
	/**
	 * Die drei Kampagnen-Permalinks (Registrierung / Danke / Raum), damit der Mini-Agent weiss, wo
	 * er steht und wohin er den Host schicken kann.
	 *
	 * @param int $webinar_id Campaign id.
	 * @return array<string,string> Keys reg | ty | room, leer wenn nicht aufloesbar.
	 */
	function wi_frontend_edit_agent_permalinks( $webinar_id ) {
		$links = array( 'reg' => '', 'ty' => '', 'room' => '' );
		if ( class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'webinarignition_get_webinar_data' ) && method_exists( 'WebinarignitionManager', 'webinarignition_get_permalink' ) ) {
			$data = WebinarignitionManager::webinarignition_get_webinar_data( (int) $webinar_id );
			if ( is_object( $data ) ) {
				$links['reg'] = (string) WebinarignitionManager::webinarignition_get_permalink( $data, 'registration' );
				$links['ty']  = (string) WebinarignitionManager::webinarignition_get_permalink( $data, 'thankyou' );
				// room (THEMA-mini-nav-links, A1): 'webinarignition_get_permalink( $data, 'webinar' )'
				// liefert nur die Reg-Basis ohne wi_state — Raum-Link == Reg-Link (Bug). Den Raum
				// stattdessen ueber die kanonische Admin-Raum-Preview-Aufloesung bauen (dieselbe
				// Quelle wie die Dashboard-Previews, tab1.php/tab2.php): echte Raum-Basis + 
				// wi_state=live&lid=11111&preview=true. Fallback auf Reg-Basis + Query-Args nur,
				// wenn die kanonische Funktion fehlt (aeltere Freemius-Staende).
				$room_url = '';
				if ( function_exists( 'wi_webinar_admin_dashboard_preview_url' ) ) {
					$room_url = (string) wi_webinar_admin_dashboard_preview_url( $data, ! empty( $data->postID ) ? (int) $data->postID : 0 );
				}
				if ( '' === $room_url && function_exists( 'wi_admin_safe_preview_url_from_base' ) ) {
					$room_url = (string) wi_admin_safe_preview_url_from_base(
						(string) WebinarignitionManager::webinarignition_get_permalink( $data, 'registration' ),
						array(
							'wi_id'    => (int) $webinar_id,
							'wi_state' => 'live',
							'lid'      => '11111',
							'preview'  => 'true',
						)
					);
				}
				$links['room'] = $room_url;
			}
		}
		return $links;
	}
}

if ( ! function_exists( 'wi_frontend_edit_agent_undo_available' ) ) {
	/**
	 * Prüfer-NIEDRIG-3 (2026-09-05): is there a text_draft undo state (post_meta
	 * `_wi_fea_text_draft_undo`) on the target post of THIS page that the revert could really
	 * restore?
	 *
	 * The host sees the applied change after the reload on the participant page, but the undo
	 * button of the apply bubble is gone with the reload. This field lets the UI offer a reload
	 * undo after loading. The target post is resolved exactly like the write path
	 * (wi_surface_post_id, falling back to wi_fea_surface_post), over the same five surfaces, so
	 * the offered button never looks at another page than the revert does. The clobber guard of
	 * wi_fea_revert_text_draft is mirrored (after === current post_content), so a button never
	 * appears that would fail with undo_stale. In the backend editor (surface 'editor') the
	 * target post is only known through the active tab: 'editor' is not in the whitelist, so the
	 * field stays false there (the apply bubble undo covers the editor).
	 *
	 * @param int    $webinar_id Campaign id.
	 * @param string $surface    registration|thankyou|webinar|replay|closed|editor.
	 * @return bool
	 */
	function wi_frontend_edit_agent_undo_available( $webinar_id, $surface ) {
		$surface = (string) $surface;
		if ( ! in_array( $surface, array( 'registration', 'thankyou', 'webinar', 'replay', 'closed' ), true ) ) {
			return false;
		}
		if ( ! function_exists( 'wi_surface_post_id' ) && ! function_exists( 'wi_fea_surface_post' ) ) {
			return false;
		}
		$post_id = function_exists( 'wi_surface_post_id' ) ? (int) wi_surface_post_id( (int) $webinar_id, $surface ) : 0;
		if ( $post_id < 1 && function_exists( 'wi_fea_surface_post' ) ) {
			$post_id = (int) wi_fea_surface_post( (int) $webinar_id, $surface );
		}
		if ( $post_id < 1 ) {
			return false;
		}
		$undo = get_post_meta( $post_id, '_wi_fea_text_draft_undo', true );
		if ( ! is_array( $undo ) || empty( $undo['content'] ) || ! is_string( $undo['content'] ) || '' === trim( $undo['content'] ) ) {
			return false;
		}
		$post = get_post( $post_id );
		if ( ! $post || ! isset( $undo['after'] ) || (string) $undo['after'] !== (string) $post->post_content ) {
			return false;
		}
		return true;
	}
}

if ( ! function_exists( 'wi_frontend_edit_agent_module_headline' ) ) {
	/**
	 * Stufe 2 (2026-09-06): surface-abhaengige Panel-Beschriftung — der Mini zeigt, auf welcher
	 * Seite/Modul er steht. Statische EN-Source-Map (i18n-Buendelung am Themen-Ende via Loco);
	 * unbekannte Module/Seiten fallen auf die bisherige neutrale Beschriftung zurueck.
	 *
	 * @param array $resolved Resolve-Ergebnis (surface, module, webinar_id).
	 * @return array{title:string,hint:string}
	 */
	function wi_frontend_edit_agent_module_headline( $resolved ) {
		$surface = isset( $resolved['surface'] ) ? (string) $resolved['surface'] : '';
		$module  = isset( $resolved['module'] ) ? (string) $resolved['module'] : '';
		$title   = __( 'Edit this webinar', 'webinar-ignition' );
		$hint    = __( 'Change text, titles, colours and small details on this page or webinar.', 'webinar-ignition' );
		if ( 'settings' === $surface ) {
			switch ( $module ) {
				case 'settings-general':
					$title = __( 'Settings — General', 'webinar-ignition' );
					$hint  = __( 'Change the install-wide WebinarIgnition options that apply to every webinar.', 'webinar-ignition' );
					break;
				case 'settings-email-templates':
					$title = __( 'Settings — Email Templates', 'webinar-ignition' );
					$hint  = __( 'Change the sender identity, signature and email design used for every webinar.', 'webinar-ignition' );
					break;
				case 'settings-webhooks':
					$title = __( 'Settings — Webhooks', 'webinar-ignition' );
					$hint  = __( 'See and manage the outgoing webhooks that fire for every webinar.', 'webinar-ignition' );
					break;
				default:
					$title = __( 'WebinarIgnition Settings', 'webinar-ignition' );
					$hint  = __( 'Change the install-wide options on this Settings page.', 'webinar-ignition' );
					break;
			}
		} elseif ( 'console' === $surface ) {
			$title = __( 'Live console', 'webinar-ignition' );
			$hint  = __( 'See who is here and run the room for this webinar.', 'webinar-ignition' );
		} elseif ( 'overview' === $surface ) {
			$title = __( 'Support', 'webinar-ignition' );
			$hint  = __( 'Hi! I am your WebinarIgnition assistant. Ask me anything about the plugin, or tell me what you want to set up.', 'webinar-ignition' );
		} elseif ( 'editor' === $surface ) {
			// Im je-Editor haengt die Beschriftung am aktiven Tab — das uebernimmt das JS (siehe
			// cfg.moduleHeadlines). Hier nur der neutrale Fall.
			$title = __( 'Edit this webinar', 'webinar-ignition' );
			$hint  = __( 'Ask the assistant to change this webinar — it knows the tab you are on.', 'webinar-ignition' );
		}
		return array( 'title' => $title, 'hint' => $hint );
	}
}

if ( ! function_exists( 'wi_frontend_edit_agent_enqueue' ) ) {
	/**
	 * Decide + enqueue on wp_enqueue_scripts. Must NOT move into wp_footer (same reason as
	 * wi_host_task_bar_enqueue(): footer scripts are printed at priority 20, so an enqueue from
	 * the priority-99 render callback would register after printing and never load).
	 *
	 * @return void
	 */
	function wi_frontend_edit_agent_enqueue() {
		$resolved = wi_frontend_edit_agent_resolve();
		// Stufe 2 (2026-09-06): Einstellungs-Seiten haben keine Kampagne (webinar_id 0) — das
		// entscheidende Signal ist die surface, nicht webinar_id. Ohne surface kein Mini.
		if ( empty( $resolved['surface'] ) ) {
			return;
		}
		$GLOBALS['wi_frontend_edit_agent_resolved'] = $resolved;

		// Capture the raw locales BEFORE the host-locale scope: switch_to_locale() inside it would
		// make get_locale() report the host locale, and the JS uses userLang vs siteLang to decide
		// the dictation language (feaHostSpeechLangGuess).
		$wi_fea_user_lang = function_exists( 'get_user_locale' ) ? (string) get_user_locale() : '';
		$wi_fea_site_lang = function_exists( 'get_locale' ) ? (string) get_locale() : '';

		// Host tool: this payload is the mini-agent's chrome (labels, headlines, hints) and belongs
		// to the host, so it reads in the WP user locale, not the campaign language (§35).
		$wi_fea_locale_restore = function_exists( 'wi_room_host_locale_enter' ) ? wi_room_host_locale_enter() : null;

		// Phase 3 (2026-08-31): die drei Kampagnen-Permalinks, damit der Mini-Agent weiss, wo er
		// ist und wohin er den Host schicken kann (oder die Seite einfach neu laedt, wenn er schon
		// dort steht).
		$perm_links = wi_frontend_edit_agent_permalinks( (int) $resolved['webinar_id'] );

		// Deploy-frische Assets (Tobias 2026-09-29): the URL carried WEBINARIGNITION_VERSION, which does
		// not change on every deploy — so the browser kept serving the OLD JS/CSS and a fix looked dead
		// until a version bump. The file's own mtime is used when it can be read; on hosts where the
		// web process cannot stat the file, the version below is the reliable fallback (bump it with
		// every asset change — it is the one that counts when mtime is unavailable).
		$wi_fea_css_file = WEBINARIGNITION_PATH . 'assets/wi-frontend-edit-agent.css';
		$wi_fea_js_file  = WEBINARIGNITION_PATH . 'assets/wi-frontend-edit-agent.js';
		$wi_fea_mtimes   = array();
		if ( @is_readable( $wi_fea_css_file ) ) { $wi_fea_mtimes[] = (int) @filemtime( $wi_fea_css_file ); }
		if ( @is_readable( $wi_fea_js_file ) ) { $wi_fea_mtimes[] = (int) @filemtime( $wi_fea_js_file ); }
		// The version MUST end in "-<6+ digits>" (the file-mtime fingerprint form): the global
		// filter wi_script_loader_src_use_plugin_header_version() (inc/assets/class-common-scripts.php,
		// prio 999) only keeps a ?ver= that matches /-\d{6,}$/ — anything else is overwritten with
		// the plugin HEADER version, and the browser keeps the cached file until the next release.
		// That is exactly why a bare mtime looked "dead" here. Same convention as wi-builder-panel.
		if ( $wi_fea_mtimes ) {
			$wi_fea_asset_ver = WEBINARIGNITION_VERSION . '-' . max( $wi_fea_mtimes );
		} else {
			$wi_fea_asset_ver = WEBINARIGNITION_VERSION . '-2026092901';
		}
		wp_enqueue_style(
			'wi-frontend-edit-agent',
			WEBINARIGNITION_URL . 'assets/wi-frontend-edit-agent.css',
			array(),
			$wi_fea_asset_ver
		);
		// S3 (Plan spracheingabe.md): das gemeinsame Modul entscheidet VOR dem Klick, ob live
		// oder Aufnahme hier geht, und liefert den Grund. Es laeuft vor dem Mini-Agenten.
		if ( function_exists( 'wi_voice_input_enqueue' ) ) {
			wi_voice_input_enqueue();
		}
		// EIN FLUSS FUER ALLE TUEREN (Tobias 2026-11-28): derselbe Adapter, hier fuer die
		// Mini-Tuer. Er steht vor dem Agenten-Skript, damit die Wiederaufnahme beim Laden laeuft.
		wp_enqueue_script(
			'wi-flow-client',
			WEBINARIGNITION_URL . 'assets/wi-flow-client.js',
			array(),
			$wi_fea_asset_ver,
			true
		);
		wp_localize_script(
			'wi-flow-client',
			'WIFlowConfig',
			array(
				'door'    => 'mini',
				'mode'    => 'rest',
				'restUrl' => esc_url_raw( rest_url( 'wi/v1' ) ),
				'locale'  => function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale(),
			)
		);
		wp_enqueue_script(
			'wi-frontend-edit-agent',
			WEBINARIGNITION_URL . 'assets/wi-frontend-edit-agent.js',
			array( 'wi-voice-input', 'wi-flow-client' ),
			$wi_fea_asset_ver,
			true
		);
		$headline = wi_frontend_edit_agent_module_headline( $resolved );
		// Option A (Tobias 2026-09-10): the resolved webinar's participant language, so the
		// mini-agent can tell the HOST's language from the WEBINAR's and, when they differ, let
		// on-device Whisper auto-detect give the final result. Read through the same loader the
		// rest of this file already uses (wi_frontend_edit_agent_surface()) — no new loader.
		$wi_fea_webinar_lang = '';
		if ( ! empty( $resolved['webinar_id'] ) && class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'webinarignition_get_webinar_data' ) ) {
			$wi_fea_webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( (int) $resolved['webinar_id'] );
			if ( is_object( $wi_fea_webinar_data ) && isset( $wi_fea_webinar_data->webinar_lang ) ) {
				$wi_fea_webinar_lang = (string) $wi_fea_webinar_data->webinar_lang;
			}
		}
		// #HC-Migration-Usability (Tobias 2026-09-29): PROACTIVE. On a legacy HC campaign the Mini
		// must show the migration offer the moment it opens — not only after the host typed an
		// edit request into a dead end. Text and chips come from the SAME server helper the turn
		// path uses (wi_agent_chat_hc_offer_line), so there is exactly one wording. Empty for every
		// non-HC campaign → the Mini is byte-for-byte as before.
		$wi_fea_hc_intro = array( 'say' => '', 'chips' => array() );
		if ( ! empty( $resolved['webinar_id'] )
			&& function_exists( 'wi_agent_chat_hc_offer_line' )
			&& function_exists( 'wi_get_campaign_type' ) ) {
			$wi_fea_hc_id = (int) $resolved['webinar_id'];
			$wi_fea_hc_data = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $wi_fea_hc_id ) : null;
			$wi_fea_hc_exists = ( is_object( $wi_fea_hc_data ) || ( is_array( $wi_fea_hc_data ) && ! empty( $wi_fea_hc_data ) ) );
			if ( $wi_fea_hc_exists && 'gb' !== wi_get_campaign_type( $wi_fea_hc_id, false ) ) {
				$wi_fea_hc_intro = wi_agent_chat_hc_offer_line( $wi_fea_hc_id );
			}
		}
		wp_localize_script(
			'wi-frontend-edit-agent',
			'wiFea',
			array(
				'restRoot'  => esc_url_raw( rest_url( 'wi/v1/agent' ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'webinarId' => (int) $resolved['webinar_id'],
				'surface'   => (string) $resolved['surface'],
				// Support (Tobias 2026-09-12): freundliche erste Zeile auf der Support-/Übersichts-
				// Fläche. Leer auf allen anderen Flächen — dort zeigt der Mini keine Begrüßung.
				'supportIntro' => ( isset( $resolved['surface'] ) && 'overview' === $resolved['surface'] )
					? __( 'Hi! I am your WebinarIgnition assistant. Ask me anything about the plugin, or tell me what you want to set up.', 'webinar-ignition' )
					: '',
				// #HC-Migration-Usability (Tobias 2026-09-29): proactive HC opening. When this campaign
				// is a legacy HC one, the Mini shows the migration offer the moment it opens (see the
				// JS feaMaybeHcGreeting) — the host does not have to type first. Same wording and same
				// chips as the turn path (one helper). Both empty for every non-HC campaign.
				'hcIntro'   => ( isset( $wi_fea_hc_intro['say'] ) && '' !== (string) $wi_fea_hc_intro['say'] ) ? (string) $wi_fea_hc_intro['say'] : '',
				'hcChips'   => ( ! empty( $wi_fea_hc_intro['options'] ) && is_array( $wi_fea_hc_intro['options'] ) ) ? array_values( array_map( 'strval', $wi_fea_hc_intro['options'] ) ) : array(),
				// Stufe 2 (2026-09-06): Modul der offenen Seite (settings-<tab> / console). Leer auf
				// den bisherigen Oberflaechen (Reg/TY/Raum, je-Editor) — dort entscheidet der aktive
				// Tab (cfg.moduleHeadlines), nicht die cfg.
				'module'    => isset( $resolved['module'] ) ? sanitize_key( (string) $resolved['module'] ) : '',
				'headTitle' => $headline['title'],
				'headHint'  => $headline['hint'],
				'pageUrl'   => esc_url_raw( $resolved['page_url'] ),
				'regUrl'    => esc_url_raw( $perm_links['reg'] ),
				'tyUrl'     => esc_url_raw( $perm_links['ty'] ),
				'roomUrl'   => esc_url_raw( $perm_links['room'] ),
				// E3 (Tobias 2026-11-09): Basis fuer die lokalen Vendor-Skripte (pdf.js, JSZip),
				// die erst beim ersten PDF/Office-Anhang geladen werden. Kein CDN (wp.org-Regel).
				'assetsUrl' => WEBINARIGNITION_URL,
				// sessionId ist die EIGENE Mini-Zeile (fea…u<uid>) — sie geht unveraendert ans JS:
				// der Mini darf die geteilte Studio-Zeile fe<campaign_id> nicht mehr benutzen, sonst
				// ueberschreiben sich die beiden Verlaeufe derselben Kampagne (Beleg: Store
				// wi_agent_session_history_v1, User 1, fe99029 = Mini, fe8 = Studio unter fe-Id).
				'sessionId' => (string) $resolved['session_id'],
				// #Links (Stufe 12, 2026-11-21): welche Adressen der Fliesstext als Link zeichnen
				// darf. Dieselbe Liste wie wi_agent_link_is_safe_url serverseitig — http:// und
				// fremde Hosts bleiben Text.
				'linkPrefixes' => function_exists( 'wi_agent_link_safe_prefixes' ) ? array_values( wi_agent_link_safe_prefixes() ) : array(),
				'pluginVer' => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '',
				// #studio-link (Tobias 2026-09-12): der Agent-Tab DERSELBEN Kampagne als Link
				// neben [Vorschau]/[Neu laden] unter einer Editor-Antwort. Leer ohne Kampagne
				// (z. B. Settings-Oberflaeche) — dann zeigt die Aktionszeile keinen Studio-Link.
				'studioUrl' => ( ! empty( $resolved['webinar_id'] ) )
					? esc_url_raw( admin_url( 'admin.php?page=webinarignition-dashboard&id=' . (int) $resolved['webinar_id'] . '&wi_tab=tabAgent' ) )
					: '',
				// Option A (Tobias 2026-09-10): the live recognizer listens in the host's own
				// language; when that differs from the webinar language the final result is
				// re-checked with Whisper auto-detect (same setup as the Studio agent).
				'userLang'    => $wi_fea_user_lang,
				'siteLang'    => $wi_fea_site_lang,
				'webinarLang' => $wi_fea_webinar_lang,
				// S3 (Plan spracheingabe.md): Grund und Handgriff je Ursache aus derselben Quelle
				// wie im Studio und im Raum (inc/wi-voice-input.php). Die Zuordnung entscheidet
				// wiVoice.guide(); hier reisen nur die Saetze.
				'voiceHints'  => function_exists( 'wi_voice_input_hint_strings' ) ? wi_voice_input_hint_strings() : array(),
				'flameUrl'  => WEBINARIGNITION_URL . 'images/logo-avatar.png',
				// Prüfer-NIEDRIG-3 (2026-09-05): Reload-Undo. Liegt auf dem Ziel-Post der aktuellen
				// Teilnehmer-Seite noch ein text_draft-Undo-Stand, zeigt die UI nach dem Laden eine
				// Undo-Zeile (der Apply-Bubble-Undo ueberlebt den Reload nicht). Backend-Editor
				// (surface 'editor'): immer false — der Ziel-Post haengt am aktiven Tab.
				'undoAvailable' => wi_frontend_edit_agent_undo_available( (int) $resolved['webinar_id'], (string) $resolved['surface'] ),
				// VERSIONS-GATE (Tobias 2026-10-15): der EINE Versions-Hinweis aus
				// inc/wi-agent-version-notice.php. null, wenn nichts ansteht — dann zeigt der
				// Mini keinen Banner (Default: kein Byte Unterschied). Traegt Text + fertige Chips,
				// damit das JS nur rendert und nichts entscheidet.
				'versionNotice' => wi_agent_version_notice(),
				// Sperre haengt an der Bestaetigung (Tobias 2026-11-11): 'verified' | 'pending' | 'none'.
				// Der Mini fragt nur nach, solange 'pending' steht, nicht bei jedem anderen Hinweis.
				'agentState' => function_exists( 'wi_agent_site_connection_state' ) ? wi_agent_site_connection_state() : 'none',
				// OPTIN-35, A5 (Tobias 2026-11-14): derselbe lokale Zaehler wie im Studio. Der Mini
				// haelt die vierte Frage einer unverbundenen Seite zurueck und deckt die Karte auf,
				// statt den Host in die Sperre des Relays laufen zu lassen.
				'freeTurns'  => function_exists( 'wi_ai_relay_free_turns_state' ) ? wi_ai_relay_free_turns_state() : array( 'limit' => 3, 'used' => 0, 'remaining' => 3 ),
				'freeHoldText' => function_exists( 'wi_ai_relay_free_turns_hold_notice' ) ? wp_strip_all_tags( (string) wi_ai_relay_free_turns_hold_notice() ) : '',
				// Welche Flaeche der Chat zeigt (21.11.2026): `pending` druckt der Server als eine
				// offene Zeile mit Adresse und "Erneut senden", `capture` stellt die Karte aus dem
				// Partial versteckt in den Slot, `''` gar nichts. Die Entscheidung liegt in
				// `wi_agent_connect_card_mode()`, damit Server und Browser denselben Wert lesen.
				'connectCardMode' => function_exists( 'wi_agent_connect_card_mode' ) ? (string) wi_agent_connect_card_mode() : '',
				'i18n'      => array(
					'open'        => __( 'Edit webinar', 'webinar-ignition' ),
					'title'       => __( 'Edit this webinar', 'webinar-ignition' ),
					'close'       => __( 'Close', 'webinar-ignition' ),
					'placeholder' => __( 'What would you like to change?', 'webinar-ignition' ),
					'send'        => __( 'Send', 'webinar-ignition' ),
					'quoteAction' => __( 'Quote in prompt', 'webinar-ignition' ),
					// #BildPrompt (Tobias 2026-09-26): Knopf/Streifen-Titel, wenn der Host ein Bild
					// der Seite anklickt ("Bild im Prompt") — der verdeckte image_ctx reist mit dem
					// Turn, der Server loest den core/image-Block auf.
					'imageAction' => __( 'Image in prompt', 'webinar-ignition' ),
					'quoteClear'  => __( 'Remove quote', 'webinar-ignition' ),
					'micStart'    => __( 'Speak', 'webinar-ignition' ),
					'micStop'     => __( 'Stop', 'webinar-ignition' ),
					'micFailed'   => __( 'Could not transcribe speech. Please type instead.', 'webinar-ignition' ),
					// S4 (Plan spracheingabe.md): Grund und Handgriff aus der einen Satzquelle,
					// keine eigene Formulierung und kein Browser-Name im Mini-Agenten.
					'micNoMic'    => wi_voice_input_sentence( 'no-device' ),
					'micNoSpeech' => __( 'No speech detected. Please try again.', 'webinar-ignition' ),
					'micDenied'   => wi_voice_input_sentence( 'denied' ),
					'micNoSupport' => wi_voice_input_sentence( 'none' ),
					'micLoading'  => __( 'Loading speech recognition… (first time only)', 'webinar-ignition' ),
					'micTranscribing' => __( 'Transcribing…', 'webinar-ignition' ),
					// #sprachwahl (Tobias 2026-09-14): Kauderwelsch-Zeile, waehrend das Sprachenmenue
					// aufgeht. Derselbe Satz wie im Studio (wi-agent-rest.php), damit beide gleich klingen.
					'micUnclearSpeech' => __( 'That did not come through clearly. Wrong listening language?', 'webinar-ignition' ),
					// #sprachwechsel (Tobias 2026-09-14): Hinweis, wenn die KI die Sprechsprache aus dem
					// Text erkannt und gesetzt hat. %s = Sprachname z. B. "Türkisch".
					'micLangDetected' => __( 'I heard %s — set as your language. Speak again and it will be better.', 'webinar-ignition' ),
					'micBraveFallback' => __( 'Live dictation is not available in this browser, so I will write your words down once you stop speaking.', 'webinar-ignition' ),
					// E3 (Tobias 2026-11-09): Datei/PDF/Office/Bild in der Leiste des Mini-Agenten.
					// Gleiche Worte wie im Studio (wi-agent-admin.js), damit beide Tueren gleich klingen.
					'uploadReading'   => __( 'Reading %s…', 'webinar-ignition' ),
					'uploadAdded'     => __( 'Added %s to the context below. Edit before you send.', 'webinar-ignition' ),
					'uploadTooBig'    => __( '%s is too large (over 2 MB). Paste the key parts instead.', 'webinar-ignition' ),
					'uploadUnsupported' => __( '%s is not a text file. Drop a .txt, .md, .csv or paste the text.', 'webinar-ignition' ),
					'uploadImagePrivacy' => __( 'Your image goes to the AI service for analysis. Do not attach personal data such as contact lists or card numbers.', 'webinar-ignition' ),
					'uploadImageTooBig' => __( '%s is over 5 MB. Please use a smaller image.', 'webinar-ignition' ),
					'uploadImageUnsupported' => __( '%s is not a supported image.', 'webinar-ignition' ),
					'uploadMaxImages' => __( 'Up to 5 images per message. Remove one first.', 'webinar-ignition' ),
					'pdfReading'      => __( 'Reading the text in %s…', 'webinar-ignition' ),
					'pdfNoText'       => __( '%s: no text found. It may be a scanned image PDF, so attach a screenshot instead.', 'webinar-ignition' ),
					'officeReading'   => __( 'Reading %s…', 'webinar-ignition' ),
					'officeNoText'    => __( 'No text found in %s.', 'webinar-ignition' ),
					'removeFile'      => __( 'Remove file', 'webinar-ignition' ),
					'removeImage'     => __( 'Remove image', 'webinar-ignition' ),
					'error'       => __( 'Something went wrong. Please try again.', 'webinar-ignition' ),
					// §9 Schritt 1, zweite Flaeche (Tobias 2026-11-13): dieselben Worte wie im
					// Studio (wi-agent-rest.php), damit beide Tueren gleich klingen. Der
					// WordPress-Rohsatz ("Cookie check failed") kommt nie in die Blase.
					'sessionRenewing'     => __( 'Your session has expired. The page refreshes and your question goes through right after.', 'webinar-ignition' ),
					'sessionStillExpired' => __( 'Your session is still expired. Reload the page, then send your question again.', 'webinar-ignition' ),
					'signInExpired'       => __( 'Your sign-in has expired. Sign in again, then your question goes through.', 'webinar-ignition' ),
					// #relay-502 (Tobias 2026-09-25): the AI relay answering 5xx is a short
					// overload, not a broken request — the JS retries once and then says this
					// instead of the bland generic line.
					'busy'        => __( 'The AI service is briefly busy. Please send your message once more in a moment.', 'webinar-ignition' ),
					'retrying'    => __( 'One moment — trying that again…', 'webinar-ignition' ),
					// #sichtbar (2026-09-15): fehlgeschlagenes Speichern des Verlaufs nicht still
					// schlucken — kurze ehrliche Zeile im Chat (einmal pro Fehlerserie).
					// Uebersetzungs-Buendelung in alle 23 Sprachen am Themen-Ende.
					'saveFailed'  => __( 'I could not save this conversation. The chat still works, but it may not be here after a reload.', 'webinar-ignition' ),
					'thinking'    => __( 'Working…', 'webinar-ignition' ),
					'taskWorking' => __( 'Working on:', 'webinar-ignition' ),
					// TEILE (Tobias 2026-11-09): der Satz, den ein Tipp auf einen Schritt in den Chat
					// schickt. Er nennt genau EINEN Teil, damit der Agent nur den ausfuehrt.
					/* translators: 1: step number, 2: step label. */
					'pieceRun'    => __( 'Step %1$d: %2$s. Only this step now, the others stay as they are.', 'webinar-ignition' ),
					'applying'    => __( 'Applying your change…', 'webinar-ignition' ),
					'appliedReload' => __( 'Applied — reloading to show it…', 'webinar-ignition' ),
					'appliedDone' => __( 'Done — the change is saved. Reload to show it.', 'webinar-ignition' ),
					// #E3b (Tobias 2026-11-07): das Angebot nach einem Faktenwechsel ist ein Chip,
					// kein Absatz.
					'rewriteTexts' => __( 'Re-write the texts', 'webinar-ignition' ),
					'hardReload'  => __( 'Reload to show it', 'webinar-ignition' ),
					// VERSIONS-GATE (Tobias 2026-10-15): sekundaerer Reload-Knopf im Versions-Banner.
					// Nutzt denselben ?wi_refresh-Cache-Bust wie #hardreload (feaHardReload), damit
					// der Kunde nach dem Update wirklich die neue Fassung sieht statt die alte aus
					// Breeze/nginx/bfcache. Eigener Text (nicht 'hardReload'), weil dort "to show it"
					// an eine Aenderung gebunden ist — hier geht es um die neue Plugin-Fassung.
					'versionReload' => __( 'Reload the page', 'webinar-ignition' ),
					'nothingChanged' => __( 'Nothing was changed. Please tell me again more precisely what you want changed.', 'webinar-ignition' ),
					'controlNeedsConfirm' => __( 'This change needs your confirmation — open it in the studio.', 'webinar-ignition' ),
					'pencilDate'  => __( 'Change the date, time, timezone or format to …', 'webinar-ignition' ),
					'pencilImage' => __( 'Change the image to …', 'webinar-ignition' ),
					'pencilVideo' => __( 'Change the video to …', 'webinar-ignition' ),
					// #VideoWahl (Tobias 2026-09-26): der Stift am Video (.ctaArea) oeffnet eine
					// Auswahl mit drei Chips (Animation / Video / Bild); jeder Chip schickt die
					// passende Anweisung als Chat-Nachricht. Die Anweisungstexte sind bewusst
					// deutsch formuliert — "Tausche das Video gegen die Animation" trifft das
					// deterministische Animations-Netz (wi_agent_chat_parse_animation_swap)
					// woertlich. Uebersetzungs-Buendelung am Themen-Ende.
					'videoChoiceAnimation'   => __( 'Animation', 'webinar-ignition' ),
					'videoChoiceVideo'       => __( 'Video', 'webinar-ignition' ),
					'videoChoiceImage'       => __( 'Image', 'webinar-ignition' ),
					'videoChoiceAskAnimation' => __( 'Swap the video for the built-in animation', 'webinar-ignition' ),
					'videoChoiceAskVideo'     => __( 'Set the video as the registration CTA', 'webinar-ignition' ),
					'videoChoiceAskImage'     => __( 'Set an image as the registration CTA', 'webinar-ignition' ),
					'resultPreview' => __( 'Preview', 'webinar-ignition' ),
					'resultReload'  => __( 'Reload', 'webinar-ignition' ),
					// #studio-link (Tobias 2026-09-12): kurzes Label des Studio-Links neben
					// [Vorschau]/[Neu laden]. Uebersetzungs-Buendelung am Themen-Ende.
					'resultStudio'  => __( 'Studio', 'webinar-ignition' ),
					// THEMA-mini-ki-text-erzeugung-ux (Option A, 2026-09-05): Uebernehmen-Klick
					// unter einem KI-Textentwurf (Ergebnis-Bubble). Uebersetzungs-Buendelung in
					// alle 23 Sprachen macht der Planer am Themen-Ende.
					'textDraftApply' => __( 'Apply', 'webinar-ignition' ),
					// Prüfer-Fixrunde (MITTEL-3/MITTEL-4, 2026-09-05): nach erfolgreicher Uebernahme
					// wird der Apply-Knopf zum "Übernommen"-Zustand (kein Doppel-Klick-Duplikat) und
					// daneben erscheint der "Rückgängig"-Knopf. Uebersetzungs-Buendelung in alle 23
					// Sprachen macht der Planer am Themen-Ende.
					'textDraftApplied' => __( 'Applied', 'webinar-ignition' ),
					'textDraftUndo'    => __( 'Undo', 'webinar-ignition' ),
					// Prüfer-NIEDRIG-3 (2026-09-05): Reload-Undo-Zeile — der Undo-Stand liegt
					// serverseitig am Ziel-Post und ueberlebt den Reload, der Knopf der Bubble nicht.
					'textDraftUndoReload' => __( 'You applied a change to this page. Undo it?', 'webinar-ignition' ),
					// #Verlauf (Tobias 2026-10-14): die mehrstufige Versionsliste. EIGENE Keys —
					// historyTitle/historyEmpty/historyLoading sind im Studio-Chat (wi-agent-rest.php)
					// bereits mit anderer Bedeutung belegt (gespeicherte Sitzungen).
					'versionsTitle'        => __( 'Earlier versions', 'webinar-ignition' ),
					'versionsEmpty'        => __( 'No earlier versions yet.', 'webinar-ignition' ),
					'versionsLoading'      => __( 'Loading the versions…', 'webinar-ignition' ),
					'versionsTextTag'      => __( 'Text', 'webinar-ignition' ),
					'versionsFieldTag'     => __( 'Setting', 'webinar-ignition' ),
					'versionsRestore'      => __( 'Restore this version', 'webinar-ignition' ),
					'versionsRestored'     => __( 'Restored. Reload the page to see that earlier version.', 'webinar-ignition' ),
					'versionsNoPage'       => __( 'There are no page versions here — the versions belong to a registration, thank-you or room page.', 'webinar-ignition' ),
					// Tobias 2026-09-12 (Mail-only Entwurf): der Mini-Agent liefert auf dem
					// E-Mails-Tab neue Mailtexte als Entwurf (nichts gespeichert). EIN
					// [Uebernehmen]-Klick schreibt ausschliesslich die Mail-Felder; danach
					// [Uebernommen] + Undo. Uebersetzungs-Buendelung in alle Sprachen am Themen-Ende.
					'mailDraftTitle'    => __( 'Email draft — nothing is saved yet', 'webinar-ignition' ),
					'mailDraftApply'    => __( 'Apply to the emails', 'webinar-ignition' ),
					'mailDraftApplied'  => __( 'Applied', 'webinar-ignition' ),
					'mailDraftSlotSignup'   => __( 'Confirmation email', 'webinar-ignition' ),
					/* translators: %d: reminder slot number 1-5 */
					'mailDraftSlotReminder' => __( 'Reminder %d', 'webinar-ignition' ),
					'mailDraftSubject'  => __( 'Subject', 'webinar-ignition' ),
					'mailDraftHeading'  => __( 'Heading', 'webinar-ignition' ),
					'mailDraftPreview'  => __( 'Preview text', 'webinar-ignition' ),
					'mailDraftBody'     => __( 'Text', 'webinar-ignition' ),
					// #MailAnsicht (Tobias 2026-09-30): note=mail_read — der Server hat die
					// gespeicherten Mails nur GELESEN (kein Write); dieselben Karten wie der
					// Entwurf, aber ohne [Uebernehmen]/Undo. Uebersetzungs-Buendelung am Themen-Ende.
					'mailReadTitle'     => __( 'Your stored emails — nothing is changed here', 'webinar-ignition' ),
					'textDraftUndoDone' => __( 'Undone.', 'webinar-ignition' ),
					// #status-undo (Tobias 2026-09-15): "Rückgängig"-Knopf an der Antwort-Bubble
					// nach einem Status-Schalter (res.status_switched). Uebersetzungs-Buendelung
					// in alle 23 Sprachen macht der Planer am Themen-Ende.
					'undoStatus' => __( 'Undo', 'webinar-ignition' ),
					// WP-3 (2026-09-05): persistenter Datenschutz-Banner bei offener Privacy-Frage.
					'privacyPendingTitle' => __( 'Privacy confirmation pending', 'webinar-ignition' ),
					'privacyManualImport' => __( 'Manual import', 'webinar-ignition' ),
					// THEMA-mini-titel-anfuegen-demo-reset (2026-09-06): Chat-Reset = manueller Schnitt.
					// Tobias 2026-09-06: nicht "inhaltliches Thema", sondern Anweisung-fuer-Anweisung —
					// ist eine Anweisung abgeschlossen, leert der Host den Chat selbst (Knopf
					// "Reset") und die naechste Anweisung startet mit leerem Kontext. Chat und
					// Server-Session werden geleert, die Seite bleibt unveraendert.
					'resetLabel'   => __( 'Reset', 'webinar-ignition' ),
					'resetTitle'   => __( 'Finish this instruction and start fresh — the chat is cleared so your next instruction starts clean (this page’s chat history is deleted)', 'webinar-ignition' ),
					'resetDone'    => __( 'Okay. What should we do next?', 'webinar-ignition' ),
					// Tobias 2026-09-13: der Host muss den Chatverlauf kopieren koennen (wie in
					// jedem KI-Chat), um ihn z. B. an den Support zu schicken. Der Knopf kopiert
					// den GANZEN Verlauf als Klartext in die Zwischenablage.
					// Uebersetzungs-Buendelung in alle 23 Sprachen am Themen-Ende.
					'copyLabel'    => __( 'Copy chat', 'webinar-ignition' ),
					'copyTitle'    => __( 'Copy the whole chat to the clipboard', 'webinar-ignition' ),
					'copyDone'     => __( 'Copied', 'webinar-ignition' ),
					'copyFailed'   => __( 'Copy failed', 'webinar-ignition' ),
					'copyYou'      => __( 'You', 'webinar-ignition' ),
					'copyAgent'    => __( 'Assistant', 'webinar-ignition' ),
					// #hostfeedback (Tobias 2026-10-03, Michael Blömeke): der Host meldet direkt
					// auf seiner Seite eine schwache Agent-Antwort ("Das war nicht gut"). Der Knopf
					// sitzt neben [Copy chat]/[Reset], stoppt den Chat NICHT und bestaetigt sichtbar.
					// Uebersetzungs-Buendelung in alle 23 Sprachen am Themen-Ende.
					'badLabel'     => __( 'This was not good', 'webinar-ignition' ),
					'badTitle'     => __( 'Send this answer to the developers for review', 'webinar-ignition' ),
					'badSending'   => __( 'Sending…', 'webinar-ignition' ),
					'badThanks'    => __( 'Thank you, it arrived.', 'webinar-ignition' ),
					'badFailed'    => __( 'Could not send. Please try again.', 'webinar-ignition' ),
					// 22.11.2026 (OPTIN-43): derselbe Satz wie im Studio, wenn das Absenden der
					// Verbinden-Karte scheitert. Vorhandene msgid, kein neuer Satz.
					'connectCardFailed' => __( 'We could not connect that email right now. Please try again.', 'webinar-ignition' ),
					// #savedirty (Tobias 2026-09-14): der Mini bietet offene, ungespeicherte
					// Aenderungen im wp-admin-Editor als Knopf an ("Aenderungen speichern"), der
					// ueber den vorhandenen Weg (window.webinarignition_saveIt) speichert.
					// Uebersetzungs-Buendelung in alle 23 Sprachen am Themen-Ende.
					'saveDirty'      => __( 'Save changes', 'webinar-ignition' ),
					'saveDirtyTitle' => __( 'You have unsaved changes on this page. Save them now?', 'webinar-ignition' ),
					'saveDirtyBusy'  => __( 'Saving…', 'webinar-ignition' ),
					'saveDirtyDone'  => __( 'Saved', 'webinar-ignition' ),
					'saveDirtyFailed' => __( 'Could not save. Please try again.', 'webinar-ignition' ),
					// Stufe 2 (2026-09-06): surface-abhaengige Panel-Beschriftung im je-Editor.
					// Das JS ersetzt Titel/Hilfetext, sobald der Host den Tab wechselt; die Module
					// zeigen, auf welcher Seite der Mini gerade steht. i18n-Buendelung am Themen-Ende.
					'moduleHeadlines' => array(
						'tab2'  => array(
							'title' => __( 'Video & 100ms', 'webinar-ignition' ),
							'hint'  => __( 'Video, live room and 100ms streaming for this webinar.', 'webinar-ignition' ),
						),
						'tab8'  => array(
							'title' => __( 'Emails', 'webinar-ignition' ),
							'hint'  => __( 'Confirmation and reminder emails for this webinar.', 'webinar-ignition' ),
						),
					),
				),
			)
		);
		if ( is_callable( $wi_fea_locale_restore ) ) {
			call_user_func( $wi_fea_locale_restore );
		}
	}
}
add_action( 'wp_enqueue_scripts', 'wi_frontend_edit_agent_enqueue' );
add_action( 'admin_enqueue_scripts', 'wi_frontend_edit_agent_enqueue' );

if ( ! function_exists( 'wi_frontend_edit_agent_render' ) ) {
	/**
	 * Print the host-only floating edit prompt in wp_footer. Output only — the decision and the
	 * enqueue already happened in wi_frontend_edit_agent_enqueue(); without that stored result
	 * nothing prints, so the markup can never appear without its stylesheet and script.
	 *
	 * @return void
	 */
	function wi_frontend_edit_agent_render() {
		// Freemius' Verbindungsseite ("Connect the assistant?") bekommt keinen Mini-Chat
		// (Tobias, 2026-11-20). Das Flag setzt der Filter um templates/connect.php; er laeuft
		// im Seiteninhalt, also vor admin_footer.
		if ( ! empty( $GLOBALS['wi_fs_connect_page_rendered'] ) ) {
			return;
		}
		$resolved = isset( $GLOBALS['wi_frontend_edit_agent_resolved'] ) ? $GLOBALS['wi_frontend_edit_agent_resolved'] : array();
		// Stufe 2 (2026-09-06): settings-Oberflaeche hat webinar_id 0 — Signal ist die surface.
		if ( empty( $resolved['surface'] ) ) {
			return;
		}
		$surface = (string) $resolved['surface'];
		$has_campaign = ( 'settings' !== $surface && ! empty( $resolved['webinar_id'] ) );

		// Host-only chrome: the floating edit prompt follows the WP user locale (§35).
		$wi_fea_render_restore = function_exists( 'wi_room_host_locale_enter' ) ? wi_room_host_locale_enter() : null;

		$open_label  = ( 'overview' === $surface ) ? __( 'Support', 'webinar-ignition' ) : __( 'Edit webinar', 'webinar-ignition' );
		$hl          = wi_frontend_edit_agent_module_headline( $resolved );
		$title       = $hl['title'];
		$close_label = __( 'Close', 'webinar-ignition' );
		// GROSS/KLEIN (Tobias 2026-11-09): die Arbeitsflaeche fuer einen Auftrag mit mehreren
		// Teilen. Klein bleibt der gewohnte 380px-Zettel; gross ist Chat links und Teile rechts.
		/* translators: button that enlarges the floating assistant panel. */
		$grow_label  = __( 'Enlarge', 'webinar-ignition' );
		/* translators: button that shrinks the large floating assistant panel again. */
		$shrink_label = __( 'Shrink', 'webinar-ignition' );
		/* translators: heading of the right-hand column that lists the steps of a running job. */
		$pieces_label = __( 'Your plan, step by step', 'webinar-ignition' );
		// Support (Tobias 2026-09-12): die Support-Fläche fragt nicht nach einer Änderung,
		// sondern lädt zum Fragen ein. Platzhalter + FAB-Symbol deshalb surface-abhängig.
		$placeholder = ( 'overview' === $surface )
			? __( 'Ask me anything about WebinarIgnition…', 'webinar-ignition' )
			: __( 'What would you like to change?', 'webinar-ignition' );
		$fab_glyph   = ( 'overview' === $surface ) ? '&#63;' : '&#9998;';
		$send_label  = __( 'Send', 'webinar-ignition' );

		// E3 (Tobias 2026-11-09): die 8 zuletzt geaenderten Seiten, dieselbe Liste wie auf der
		// Startseite und in der Studio-Startkarte. Serverseitig gerendert, damit der Klick ohne
		// Netzwerk auskommt. Die Seite, auf der der Host gerade steht, faellt raus: ihr Text
		// reist ohnehin schon als page_text mit (wi_agent_frontend_page_text).
		$wi_fea_pages   = array();
		$wi_fea_current = isset( $resolved['page_url'] ) ? (string) $resolved['page_url'] : '';
		if ( function_exists( 'get_pages' ) ) {
			$wi_fea_page_rows = get_pages(
				array(
					'post_status' => 'publish',
					'number'      => 8,
					'sort_column' => 'post_modified',
					'sort_order'  => 'DESC',
				)
			);
			foreach ( (array) $wi_fea_page_rows as $wi_fea_page_row ) {
				$wi_fea_page_url = get_permalink( $wi_fea_page_row );
				if ( ! is_string( $wi_fea_page_url ) || '' === $wi_fea_page_url || $wi_fea_page_url === $wi_fea_current ) {
					continue;
				}
				$wi_fea_pages[] = array(
					'title' => get_the_title( $wi_fea_page_row ),
					'url'   => $wi_fea_page_url,
				);
			}
		}

		echo '<div id="wi-fea-root" class="wi-fea-root" hidden>';
		echo '<button type="button" id="wi-fea-fab" class="wi-fea-fab" aria-label="' . esc_attr( $open_label ) . '" title="' . esc_attr( $open_label ) . '"><span aria-hidden="true">' . $fab_glyph . '</span></button>';
		// #Links (Stueck 7, 2026-11-21; Entscheidung Tobias 2026-11-21): der Studio-Weg sitzt
		// NICHT mehr im Kopf des Panels. Der Chat traegt ihn als Knopf in der Antwort, wo die
		// Uebergabe wirklich passiert — ein Weg statt zwei. Das Feld studioUrl in der cfg bleibt
		// als Rueckfall fuer aeltere Server-Antworten ohne res.studio.
		echo '<div id="wi-fea-panel" class="wi-fea-panel" role="dialog" aria-label="' . esc_attr( $title ) . '" hidden>';
		echo '<div class="wi-fea-head">';
		// GROSS/KLEIN oben links (Tobias 2026-11-09): der Blick landet zuerst dort, und der
		// Zustand bleibt ueber das Neuladen (localStorage, dasselbe Muster wie offen/zu).
		echo '<button type="button" id="wi-fea-max" class="wi-fea-max-btn" aria-pressed="false"'
			. ' data-label-grow="' . esc_attr( $grow_label ) . '"'
			. ' data-label-shrink="' . esc_attr( $shrink_label ) . '"'
			. ' aria-label="' . esc_attr( $grow_label ) . '" title="' . esc_attr( $grow_label ) . '">'
			. '<span aria-hidden="true">&#10530;</span></button>';
		echo '<span class="wi-fea-head-title" id="wi-fea-head-title">' . esc_html( $title ) . '</span>';
		echo '<button type="button" id="wi-fea-close" class="wi-fea-close" aria-label="' . esc_attr( $close_label ) . '">&times;</button></div>';
		// DIE ARBEITSFLAECHE (Tobias 2026-11-09): Chat und Teile-Spalte liegen in EINEM Koerper,
		// damit die grosse Form sie nebeneinander stellen kann. Klein ist die Spalte unsichtbar
		// (hidden), gross zeigt sie die Teile des laufenden Auftrags.
		echo '<div class="wi-fea-body">';
		echo '<div id="wi-fea-thread" class="wi-fea-thread" aria-live="polite"></div>';
		echo '<aside id="wi-fea-side" class="wi-fea-side" aria-label="' . esc_attr( $pieces_label ) . '" hidden>';
		echo '<div class="wi-fea-side__head">' . esc_html( $pieces_label ) . '</div>';
		echo '<div class="wi-fea-side__list" id="wi-fea-pieces"></div>';
		echo '</aside>';
		echo '</div>';
		// Verbinden-Flaeche im Mini (OPTIN-30, A5 2026-11-14; eine Karte seit 22.11.2026):
		// der Server entscheidet ueber `wi_agent_connect_card_mode()`.
		//   - `pending` und `capture`: DIESELBE Karte aus dem Partial wie Studio und Dashboard.
		//     Im `pending` steht sie offen (die Adresse wartet auf die Bestaetigung, der Host
		//     kann sie hier aendern), im `capture` versteckt im Slot und aufgedeckt erst von der
		//     vierten gehaltenen Frage (assets/wi-frontend-edit-agent.js, feaShowFreeHold).
		// Ein eigener Pending-Zweig mit versteckten Feldern ist weg (OPTIN-42/43): der
		// Wegwerf-Haken ist das Kaestchen der Karte, und die Karte bindet der Mini selbst.
		// §5.9, Schritt 3 (Tobias 2026-11-23): bei freiem Kontingent steht statt nichts eine
		// Zeile ueber dem Feld. Dieselbe Funktion, derselbe Satz wie im Studio.
		$wi_fea_connect_prompt = '';
		if ( function_exists( 'wi_agent_connect_card_prompt' ) ) {
			$wi_fea_connect_prompt = (string) wi_agent_connect_card_prompt();
		}
		if ( function_exists( 'wi_agent_connect_card_needed' ) && wi_agent_connect_card_needed() ) {
			$wi_fea_connect_mode = function_exists( 'wi_agent_connect_card_mode' ) ? (string) wi_agent_connect_card_mode() : '';
			$wi_connect_compact  = true;
			$wi_connect_mode     = ( 'pending' === $wi_fea_connect_mode ) ? 'pending' : 'capture';
			// OPTIN-49: derselbe Kartenkopf wie im Studio. Der Server hat ihn entschieden, das
			// Skript zieht ihn nicht nach (Wache auf data-wi-head-lock).
			$wi_connect_opted_out = ( function_exists( 'wi_agent_site_connection_state' ) && 'opted_out' === wi_agent_site_connection_state() );
			ob_start();
			include WEBINARIGNITION_PATH . 'UI/opt-in/wi-optin-connect-card.php';
			$wi_fea_connect_card = (string) ob_get_clean();
			$wi_connect_compact  = false;
			// OPTIN-49: nach einem Widerruf ist der Chat gesperrt, also oeffnet der SERVER den
			// Slot. Seit §5.9 (23.11.2026) ist das keine eigene Rechnung mehr: dieselbe Funktion
			// wie im Studio entscheidet, ein Zustand, eine Antwort.
			$wi_fea_connect_open = ( function_exists( 'wi_agent_connect_card_reveal' ) && wi_agent_connect_card_reveal() );
			echo '<div id="wi-fea-connect-slot" class="wi-fea-connect-slot" data-wi-connect-mode="' . esc_attr( $wi_connect_mode ) . '"' . ( $wi_fea_connect_open ? '' : ' hidden' ) . '>' . $wi_fea_connect_card . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fertiges, escaped Markup aus dem Partial.
		}
		echo '<div id="wi-fea-quote" class="wi-fea-quote" hidden><span id="wi-fea-quote-text" class="wi-fea-quote-text"></span><button type="button" id="wi-fea-quote-clear" class="wi-fea-quote-clear" aria-label="' . esc_attr__( 'Remove quote', 'webinar-ignition' ) . '">&times;</button></div>';
		// §5.9, Schritt 3 (Tobias 2026-11-23): die Zeile ueber dem Feld, wenn die Karte versteckt
		// wartet. Markup escaped in wi_agent_connect_card_prompt(), kein zweiter Satz.
		if ( '' !== $wi_fea_connect_prompt ) {
			echo $wi_fea_connect_prompt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in wi_agent_connect_card_prompt().
		}
		echo '<div class="wi-fea-composer">';
		// E3 (Tobias 2026-11-09): dieselben Quellen wie die Startkarte im Studio, hier in der
		// Leiste unter dem Feld. Jeder Knopf tut genau das, was er sagt — und nur, was dieser
		// Endpunkt wirklich kann: Text/PDF/Office liest der Browser selbst und legt den Inhalt
		// ins Feld, ein Bild reist als base64 im Turn mit (/agent/chat nimmt "images" fuer jede
		// Flaeche), Link schreibt "https://" ins Feld und der Server oeffnet die Adresse
		// (wi_agent_collect_url_refs, unabhaengig von der Flaeche), eigene Seite schreibt die
		// Permalink-URL hinein, Sprechen startet das Mikrofon, das hier schon sitzt.
		echo '<div class="wi-fea-sources" id="wi-fea-sources">';
		echo '<button type="button" class="wi-fea-src" id="wi-fea-src-file" title="' . esc_attr__( 'Attach a file. Text, PDF, Word, a table or a picture is read with you.', 'webinar-ignition' ) . '"><span class="dashicons dashicons-paperclip" aria-hidden="true"></span>' . esc_html__( 'File', 'webinar-ignition' ) . '</button>';
		echo '<button type="button" class="wi-fea-src" id="wi-fea-src-link" title="' . esc_attr__( 'Paste a link to your own page', 'webinar-ignition' ) . '"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span>' . esc_html__( 'Link', 'webinar-ignition' ) . '</button>';
		if ( ! empty( $wi_fea_pages ) ) {
			echo '<button type="button" class="wi-fea-src" id="wi-fea-src-page" aria-expanded="false" aria-controls="wi-fea-src-pages" title="' . esc_attr__( 'Pick one of your pages and I read it with you', 'webinar-ignition' ) . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span>' . esc_html__( 'Own page', 'webinar-ignition' ) . '</button>';
		}
		echo '<button type="button" class="wi-fea-src" id="wi-fea-src-speak" title="' . esc_attr__( 'Speak: record now, then it is written into the box.', 'webinar-ignition' ) . '"><span class="dashicons dashicons-microphone" aria-hidden="true"></span>' . esc_html__( 'Speak', 'webinar-ignition' ) . '</button>';
		echo '</div>';
		if ( ! empty( $wi_fea_pages ) ) {
			echo '<div class="wi-fea-pages" id="wi-fea-src-pages" hidden>';
			echo '<p class="wi-fea-pages__title">' . esc_html__( 'Pick a page, I read it with you:', 'webinar-ignition' ) . '</p>';
			foreach ( $wi_fea_pages as $wi_fea_page ) {
				echo '<button type="button" class="wi-fea-pages__item" data-url="' . esc_url( $wi_fea_page['url'] ) . '">' . esc_html( $wi_fea_page['title'] ) . '</button>';
			}
			echo '</div>';
		}
		echo '<input type="file" id="wi-fea-upload-input" class="wi-fea-upload-input" accept=".txt,.md,.markdown,.csv,.tsv,.json,.log,.rtf,.html,.htm,.xml,.yml,.yaml,text/*,image/png,image/jpeg,image/webp,image/gif,.png,.jpg,.jpeg,.webp,.gif,.pdf,.docx,.pptx,.xlsx,.odt,.ods,.odp,application/pdf,text/plain,text/csv,text/markdown,text/html,application/rtf" hidden />';
		echo '<div id="wi-fea-attachments" class="wi-fea-attachments" hidden aria-live="polite"></div>';
		echo '<textarea id="wi-fea-input" class="wi-fea-input" rows="2" placeholder="' . esc_attr( $placeholder ) . '"></textarea>';
		echo '<div class="wi-fea-actions">';
		// Sprachwahl (Tobias 2026-09-14): der Mikrofon-Knopf bekommt einen kleinen Pfeil und ein
		// Menue mit denselben Sprachen wie das Studio (wi_agent_mic_lang_choices) — der Host waehlt
		// seine Sprechsprache selbst, statt dass im Browser ein Modell nachrechnet. "Automatic"
		// zuerst (Browsersprache), dann die volle Liste. Die Wahl merkt sich das JS im Browser.
		echo '<span class="wi-fea-mic-wrap" id="wi-fea-mic-wrap">';
		echo '<button type="button" id="wi-fea-mic" class="wi-fea-mic" aria-label="' . esc_attr__( 'Speak', 'webinar-ignition' ) . '"><span aria-hidden="true">&#127908;</span></button>';
		echo '<button type="button" id="wi-fea-mic-caret" class="wi-fea-mic__caret" aria-haspopup="true" aria-expanded="false" aria-controls="wi-fea-mic-menu" title="' . esc_attr__( 'Dictation language', 'webinar-ignition' ) . '" aria-label="' . esc_attr__( 'Dictation language', 'webinar-ignition' ) . '"><span aria-hidden="true">&#9662;</span></button>';
		echo '<div class="wi-fea-mic-menu" id="wi-fea-mic-menu" hidden>';
		echo '<button type="button" class="wi-fea-mic-menu__lang" data-lang="" title="' . esc_attr__( 'Uses your browser\'s own language, or the closest one it understands.', 'webinar-ignition' ) . '"><span class="wi-fea-mic-menu__check" aria-hidden="true"></span>' . esc_html__( 'Automatic', 'webinar-ignition' ) . '</button>';
		if ( function_exists( 'wi_agent_mic_lang_choices' ) ) {
			foreach ( wi_agent_mic_lang_choices() as $wi_fea_lang_code => $wi_fea_lang_label ) {
				echo '<button type="button" class="wi-fea-mic-menu__lang" data-lang="' . esc_attr( $wi_fea_lang_code ) . '"><span class="wi-fea-mic-menu__check" aria-hidden="true"></span>' . esc_html( strtoupper( $wi_fea_lang_code ) . ' — ' . $wi_fea_lang_label ) . '</button>';
			}
		}
		echo '</div>';
		echo '</span>';
		echo '<button type="button" id="wi-fea-send" class="wi-fea-send">' . esc_html( $send_label ) . '</button>';
		echo '</div>';
		echo '<div id="wi-fea-stt-note" class="wi-fea-stt-note" role="status" aria-live="polite" hidden></div>';
		echo '</div>';
		// Phase 3 (2026-08-31): echte Links zu den drei Kampagnen-Seiten statt einer Text-URL im
		// Chat. Der Host, der "Registrierungsseite ansehen" will, klickt hier — steht er schon auf
		// der Seite, ist es ein Reload auf sich selbst. Stufe 2: Einstellungs-Seiten haben keine
		// Kampagnen-Seiten-Links (kein webinar_id).
		$nav  = array();
		if ( $has_campaign ) {
			$perm = wi_frontend_edit_agent_permalinks( (int) $resolved['webinar_id'] );
			if ( '' !== $perm['reg'] ) {
				$nav[] = '<a class="wi-fea-nav" href="' . esc_url( $perm['reg'] ) . '">' . esc_html__( 'Registration page', 'webinar-ignition' ) . '</a>';
			}
			if ( '' !== $perm['ty'] ) {
				$nav[] = '<a class="wi-fea-nav" href="' . esc_url( $perm['ty'] ) . '">' . esc_html__( 'Thank-you page', 'webinar-ignition' ) . '</a>';
			}
			if ( '' !== $perm['room'] ) {
				$nav[] = '<a class="wi-fea-nav" href="' . esc_url( $perm['room'] ) . '">' . esc_html__( 'Webinar room', 'webinar-ignition' ) . '</a>';
			}
		}
		// Die Fußzeile ist IMMER da (Reset/neue Anweisung darf nie fehlen — Tobias 2026-09-06);
		// die Seiten-Links stehen davor, kompakt mit " | " getrennt, damit Links + Reset in eine
		// Zeile passen.
		$reset_label = __( 'Reset', 'webinar-ignition' );
		$reset_title = __( 'Finish this instruction and start fresh — the chat is cleared so your next instruction starts clean (this page’s chat history is deleted)', 'webinar-ignition' );
		echo '<div class="wi-fea-navrow">';
		if ( ! empty( $nav ) ) {
			echo '<span class="wi-fea-navlinks">' . implode( ' | ', $nav ) . '</span>';
		}
		// Tobias 2026-09-13: Verlauf in die Zwischenablage kopieren (wie in jedem KI-Chat). Der
		// Knopf sitzt neben [Reset]; sein Label wechselt kurz auf "Copied".
		$copy_label = __( 'Copy chat', 'webinar-ignition' );
		$copy_title = __( 'Copy the whole chat to the clipboard', 'webinar-ignition' );
		echo '<button type="button" id="wi-fea-copy" class="wi-fea-copy" aria-label="' . esc_attr( $copy_title ) . '" title="' . esc_attr( $copy_title ) . '"><span class="wi-fea-copy-icon" aria-hidden="true">&#128203;</span><span class="wi-fea-copy-label">' . esc_html( $copy_label ) . '</span></button>';
		// #hostfeedback (Tobias 2026-10-03, Michael Blömeke): Daumen-runter neben [Copy chat]/[Reset].
		// Ein Klick schickt die letzte Agent-Antwort + die letzte Host-Nachricht + Kampagnen-ID +
		// Seite an POST /agent/feedback — der Server legt den Fall in den bestehenden Feedback-Store
		// (Kanal B) UND mailt ihn intern an den Betreiber (Kanal C). Der Chat laeuft danach
		// unveraendert weiter; das Label bestaetigt kurz. Nur im Admin-Panel (host-only).
		$bad_label = __( 'This was not good', 'webinar-ignition' );
		$bad_title = __( 'Send this answer to the developers for review', 'webinar-ignition' );
		echo '<button type="button" id="wi-fea-bad" class="wi-fea-bad" aria-label="' . esc_attr( $bad_title ) . '" title="' . esc_attr( $bad_title ) . '"><span class="wi-fea-bad-icon" aria-hidden="true">&#128078;</span><span class="wi-fea-bad-label">' . esc_html( $bad_label ) . '</span></button>';
		// #Verlauf (Tobias 2026-10-14): mehrstufiges Rueckgaengig neben [Reset]. Öffnet die letzten
		// Staende der Seite (WordPress-Revisionen) und der Kampagnen-Felder (eigener Server-Stapel)
		// als lesbare Liste — je Zeile Zeit, Autor, sichtbarer Text und [Wiederherstellen].
		$hist_label = __( 'Versions', 'webinar-ignition' );
		$hist_title = __( 'Show earlier versions and go back to one', 'webinar-ignition' );
		echo '<button type="button" id="wi-fea-history" class="wi-fea-history-btn" aria-label="' . esc_attr( $hist_title ) . '" title="' . esc_attr( $hist_title ) . '"><span class="wi-fea-history-icon" aria-hidden="true">&#x21A9;</span><span class="wi-fea-history-btn-label">' . esc_html( $hist_label ) . '</span></button>';
		echo '<button type="button" id="wi-fea-reset" class="wi-fea-reset" aria-label="' . esc_attr( $reset_title ) . '" title="' . esc_attr( $reset_title ) . '"><span class="wi-fea-reset-icon" aria-hidden="true">&#x21BB;</span>' . esc_html( $reset_label ) . '</button>';
		echo '</div>';
		echo '</div>';
		echo '</div>';
		if ( is_callable( $wi_fea_render_restore ) ) {
			call_user_func( $wi_fea_render_restore );
		}
	}
}
add_action( 'wp_footer', 'wi_frontend_edit_agent_render', 99 );
add_action( 'admin_footer', 'wi_frontend_edit_agent_render', 99 );
