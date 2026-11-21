<?php
/**
 * Agent rail — quiet support column on the STANDALONE agent page.
 *
 * The full-screen agent (admin.php?page=webinarignition_agent WITHOUT wi_embed=1) already
 * lays the chat out as 2/3 + a 1/3 right column ("Your webinar" facts panel). This file
 * fills that column with the Dashboard-Onboarding Paket 2 modules, only while they are
 * useful, only on the standalone page:
 *
 *   - Opt-in (second chance): a compact card whenever the host is not fully connected
 *     (registered + tracking). It mirrors the states/gates of the dashboard rail/overlay
 *     (wi-optin-*.php) and never consumes the one-time recovery — presentation only, no
 *     new state flags, no email-capture duplicate. Every action reuses an existing
 *     handler/URL; this page has no overlay trigger, so a compact card + link is enough.
 *   - (The former "Support" link at the bottom of the column was removed 2026-09-12: the
 *     studio itself is the support, so linking out of it only went in a circle.)
 *
 * The "What is new" and "Live this week" blocks moved to the WP dashboard widget
 * (inc/wi-dashboard-overview.php); the rail no longer renders them.
 *
 * The embedded editor agent (wi_embed=1) stays untouched: nothing renders, nothing moves.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_agent_rail_render' ) ) {
	/**
	 * Render the standalone-only rail modules into the admin footer.
	 *
	 * The page markup itself lives in wi_agent_admin_page(); the rail DOM is injected here
	 * (after the page has rendered) and moved into the facts column by the small script at
	 * the end — so no existing JS selector or chat DOM logic is touched or renamed.
	 *
	 * @return void
	 */
	function wi_agent_rail_render() {
		if ( ! function_exists( 'wi_agent_is_admin_screen' ) || ! wi_agent_is_admin_screen() ) {
			return;
		}
		// Standalone only. The embedded editor tab (wi_embed=1) keeps today's column.
		if ( function_exists( 'wi_agent_is_embed' ) && wi_agent_is_embed() ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$wi_agent_rail_cards = '';
		if ( function_exists( 'wi_agent_rail_optin_card' ) ) {
			$wi_agent_rail_cards .= wi_agent_rail_optin_card();
		}
		$wi_agent_rail_links = function_exists( 'wi_agent_rail_links' ) ? wi_agent_rail_links() : '';
		if ( '' === $wi_agent_rail_cards && '' === $wi_agent_rail_links ) {
			return;
		}
		?>
		<?php if ( '' !== $wi_agent_rail_cards ) : ?>
		<div id="wi-agent-rail" class="wi-agent-rail" style="display:none">
			<?php
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each card escapes its own output.
			echo $wi_agent_rail_cards;
			?>
		</div>
		<?php endif; ?>
		<?php if ( '' !== $wi_agent_rail_links ) : ?>
			<?php
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- links escape their own output.
			echo $wi_agent_rail_links;
			?>
		<?php endif; ?>
		<script>
		(function () {
			/* Standalone only — the body classes mirror the server-side wi_agent_is_embed()
			 * check above, so an embed can never pick these nodes up.
			 */
			var body = document.body;
			if ( ! body || ! body.classList || ! body.classList.contains( 'wi-agent-admin-page' ) ) {
				return;
			}
			if ( body.classList.contains( 'wi-agent-admin-embed' ) ) {
				return;
			}
			var aside = document.getElementById( 'wi-agent-facts-panel' );
			if ( ! aside ) {
				return;
			}
			var rail = document.getElementById( 'wi-agent-rail' );
			if ( rail ) {
				aside.insertBefore( rail, aside.firstChild );
				rail.removeAttribute( 'style' );
			}
			var links = document.getElementById( 'wi-agent-rail-links' );
			if ( links ) {
				aside.appendChild( links );
				links.removeAttribute( 'style' );
			}
			// 20.11.2026: der Knopf nennt den Schritt, wenn die Adresse im Feld eine andere ist.
			// Dieselbe Regel wie im Panel, hier fuer das Formular der Leiste.
			function wiRailLabel( form ) {
				var button = form.querySelector( 'button[type="submit"]' );
				var field = form.querySelector( 'input[type="email"]' );
				if ( ! button || ! field ) { return; }
				var same = button.getAttribute( 'data-wi-label-same' ) || '';
				var fresh = button.getAttribute( 'data-wi-label-new' ) || '';
				var known = ( button.getAttribute( 'data-wi-address' ) || '' ).trim().toLowerCase();
				var typed = ( field.value || '' ).trim().toLowerCase();
				var label = ( known && typed && typed !== known ) ? fresh : same;
				if ( label ) { button.textContent = label; }
			}
			document.addEventListener( 'input', function ( ev ) {
				var field = ev.target;
				if ( ! field || 'email' !== field.type || ! field.form ) { return; }
				if ( ! field.form.classList || ! field.form.classList.contains( 'wi-agent-rail-card__form' ) ) { return; }
				wiRailLabel( field.form );
			} );
		})();
		</script>
		<?php
	}
	add_action( 'admin_footer', 'wi_agent_rail_render', 30 );
}

if ( ! function_exists( 'wi_agent_rail_host_optin_state' ) ) {
	/**
	 * Opt-in connection state of the current host, mirroring the dashboard gates.
	 *
	 * @return array{fully:bool,pending:bool,pending_dismissed:bool,should_ask:bool}
	 */
	function wi_agent_rail_host_optin_state() {
		$state = array(
			'fully'             => false,
			'pending'           => false,
			'pending_dismissed' => false,
			'should_ask'        => false,
		);
		if ( ! function_exists( 'webinarignition_fs' ) ) {
			return $state;
		}
		$fs = webinarignition_fs();
		if ( ! is_object( $fs ) ) {
			return $state;
		}
		$registered = method_exists( $fs, 'is_registered' ) && (bool) $fs->is_registered();
		$tracking   = method_exists( $fs, 'is_tracking_allowed' ) && (bool) $fs->is_tracking_allowed();
		$pending    = method_exists( $fs, 'is_pending_activation' ) && (bool) $fs->is_pending_activation();
		// Tobias 2026-11-13, Entscheidung C: Freemius meldet auf /fresh pending=false, obwohl
		// die Konto-Adresse unbestaetigt ist. Die Leiste fiel dann auf "Connect site" zurueck,
		// obwohl die Seite registriert ist und nur der Klick in der Mail fehlt. Der Zustand der
		// Seite ist die eine Quelle dafuer, nicht der Freemius-Merker allein.
		if ( ! $pending && function_exists( 'wi_agent_site_connection_state' ) && 'pending' === wi_agent_site_connection_state() ) {
			$pending = true;
		}

		// Tobias 2026-11-13, Entscheidung C: "fully" heisst nichts mehr zu tun, nicht "Konto da".
		// Vorher stand hier registriert plus Tracking. Auf /fresh war das true, also bekam der
		// Host gar keine Karte, obwohl die KI nicht antworten konnte. Jetzt entscheidet der eine
		// Zustand der Seite, und der kennt die bestaetigte Adresse.
		$state['fully']             = function_exists( 'wi_agent_site_is_fully_connected' )
			? (bool) wi_agent_site_is_fully_connected()
			: ( $registered && $tracking );
		$state['pending']           = $pending;
		$state['pending_dismissed'] = function_exists( 'wi_optin_pending_ui_is_dismissed' ) && wi_optin_pending_ui_is_dismissed();

		// Same primary gate the dashboard rail / overlay use (first success, pending,
		// capture, one-time recovery). Default true when the momentum file is not loaded.
		if ( function_exists( 'wi_optin_should_show_primary_ask' ) ) {
			$state['should_ask'] = (bool) wi_optin_should_show_primary_ask();
		} else {
			$state['should_ask'] = true;
		}

		// Quiet after an explicit skip: same "second chance" rule as the overlay
		// (wi_optin_overlay_active) — no nag until the milestone arms the one recovery.
		// Pending keeps its own confirmation path regardless.
		if ( ! $state['pending'] && function_exists( 'wi_optin_momentum_enabled' ) && wi_optin_momentum_enabled()
			&& function_exists( 'wi_optin_momentum_is_skipped' ) && wi_optin_momentum_is_skipped()
			&& ( ! function_exists( 'wi_optin_momentum_recovery_armed' ) || ! wi_optin_momentum_recovery_armed() ) ) {
			$state['should_ask'] = false;
		}

		return $state;
	}
}

if ( ! function_exists( 'wi_agent_rail_optin_connect_url' ) ) {
	/**
	 * Destination for "connect" actions: the webinar list view, where the existing
	 * building block (inline card or second-chance overlay) renders the right ask.
	 *
	 * @return string
	 */
	function wi_agent_rail_optin_connect_url() {
		return admin_url( 'admin.php?page=webinarignition-dashboard#opt-in-box' );
	}
}

if ( ! function_exists( 'wi_agent_rail_optin_lead' ) ) {
	/**
	 * Der Satz fuer "Bestaetigung offen", an einer Stelle (Plan 43, Tobias 2026-11-17).
	 *
	 * Zwei Karten in dieser Leiste trugen denselben Satz. Ist die Mail nach dem gemerkten
	 * Stand nicht zu erwarten, steht dort der Satz aus `wi_optin_email_capture_status_text`,
	 * keine Behauptung ueber eine unterwegs befindliche Mail.
	 *
	 * 20.11.2026 (Tobias): auch im Normalfall kommt der Satz aus dieser einen Quelle. Vorher
	 * stand hier "the email we sent to <Adresse>", und das war bei `site_pending` falsch:
	 * Freemius wurde nur gebeten, zu schreiben. Die Adresse steht im Feld direkt darunter,
	 * deshalb wird sie im Satz nicht wiederholt.
	 *
	 * @param string $admin_email Adresse des Hosts. Bleibt in der Signatur, wird im Satz aber
	 *                            nicht mehr gedruckt; der Aufrufer muss nichts aendern.
	 * @return string Escapter Text, der Aufrufer setzt ihn in seinen Absatz.
	 */
	function wi_agent_rail_optin_lead( $admin_email ) {
		// 21.11.2026: der Zweig "keine Mail zu erwarten" ist gestrichen. Er hing an
		// `address_flagged`, und das Etikett heisst nicht, dass nichts rausging (die Mail kam
		// am 21.11. an). Damit gibt es nur noch einen Satz, aus derselben Quelle wie der Chat.
		$lead = function_exists( 'wi_optin_email_capture_status_text' )
			? (string) wi_optin_email_capture_status_text( 'site_pending' )
			: '';
		return esc_html( $lead );
	}
}

if ( ! function_exists( 'wi_agent_rail_optin_card' ) ) {
	/**
	 * Compact Opt-in card for the standalone rail, or '' when nothing should show.
	 *
	 * Fully connected hosts get no card (the small help links below stay). Pending hosts
	 * get the confirmation/resend hint, mirroring the dashboard banner. Everyone else not
	 * fully connected gets one compact connect card that links to the dashboard ask — no
	 * new capture form, no state flags, and the one-time recovery is never consumed here.
	 *
	 * @return string
	 */
	function wi_agent_rail_optin_card() {
		$state = function_exists( 'wi_agent_rail_host_optin_state' ) ? wi_agent_rail_host_optin_state() : array();
		if ( ! empty( $state['fully'] ) ) {
			return '';
		}
		if ( empty( $state['should_ask'] ) && empty( $state['pending'] ) ) {
			return '';
		}

		$current_user = wp_get_current_user();
		// Die Adresse, an die Freemius wirklich geschickt hat (Tobias 2026-11-12): nach dem
		// Eintragen ueber die Karte ist das nicht die Profiladresse.
		$admin_email  = function_exists( 'wi_optin_confirmation_email' )
			? wi_optin_confirmation_email()
			: ( ( $current_user instanceof WP_User ) ? $current_user->user_email : '' );

		if ( ! empty( $state['pending'] ) && empty( $state['pending_dismissed'] ) ) {
			// Tobias 2026-11-13 (§11q): eine Zeile, ein Zustand. "Connect" ist Freemius' Wort,
			// nicht unser Zustand, und die Seite ist entweder verbunden oder nicht. Deshalb
			// steht hier nur, was der Assistent braucht: den Klick in der Mail. Kein
			// "Your site is connected" daneben, kein Satz ueber Webinare, Registrierungen und
			// Mails: die laufen ohne uns, und ein Satz darueber sagt dem Host nichts Neues.
			$out  = '<div class="wi-agent-rail-card wi-agent-rail-card--optin">';
			$out .= '<p class="wi-agent-rail-card__eyebrow">' . esc_html__( 'Connection', 'webinar-ignition' ) . '</p>';
			$rail_lead = wi_agent_rail_optin_lead( (string) $admin_email );
			if ( '' !== (string) $rail_lead ) {
				$out .= '<p class="wi-agent-rail-card__text">';
				$out .= $rail_lead;
				$out .= '</p>';
			}
			// Tobias 2026-11-15 (§11x 4): an jeder Stelle Satz, Feld und "erneut senden", nicht nur
			// in der Karte. Die Leiste ist die Flaeche, die im Assistenten immer sichtbar ist;
			// ohne Feld kann der Host dort nichts tun, wenn die Mail nicht ankommt.
			$out .= '<form class="wi-agent-rail-card__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			$out .= '<input type="hidden" name="action" value="wi_freemius_resend_confirmation" />';
			$out .= wp_nonce_field( 'wi_freemius_resend_confirmation', '_wpnonce', true, false );
			$out .= '<label class="screen-reader-text" for="wi-agent-rail-resend-email">' . esc_html__( 'Email', 'webinar-ignition' ) . '</label>';
			$out .= '<input type="email" name="wi_fs_resend_email" id="wi-agent-rail-resend-email" value="' . esc_attr( (string) $admin_email ) . '" required autocomplete="email" />';
			// 20.11.2026: der Knopf nennt den Schritt, wenn die Adresse eine andere ist.
			$rail_labels = function_exists( 'wi_optin_resend_button_labels' )
				? wi_optin_resend_button_labels()
				: array( 'same' => __( 'Resend confirmation email', 'webinar-ignition' ), 'new' => __( 'Send confirmation to the new address', 'webinar-ignition' ) );
			$out .= '<button type="submit" class="button button-secondary"'
				. ' data-wi-label-same="' . esc_attr( (string) $rail_labels['same'] ) . '"'
				. ' data-wi-label-new="' . esc_attr( (string) $rail_labels['new'] ) . '"'
				. ' data-wi-address="' . esc_attr( (string) $admin_email ) . '">'
				. esc_html( (string) $rail_labels['same'] )
				. '</button>';
			$out .= '</form>';
			// 20.11.2026: der Hinweis gehoert an den Knopf, nicht in die Statuszeile.
			$rail_hint = function_exists( 'wi_freemius_resend_confirmation_hint' ) ? (string) wi_freemius_resend_confirmation_hint() : '';
			if ( '' !== $rail_hint ) {
				$out .= '<p class="wi-agent-rail-card__text wi-agent-rail-card__hint" role="status">' . esc_html( $rail_hint ) . '</p>';
			}
			// §11bb 2 (Opus): die Leiste sendet an admin-post.php und bekommt ?wi_fs_resend=...
			// zurueck. Ohne diese Zeile sah der Host keine Antwort. Derselbe Text wie im Panel.
			// 20.11.2026: der Satz zu "Adresse abgelehnt" und "noch nicht verbunden" gehoert in
			// den Chat, nicht in die Leiste. Hier bleibt nur, was der Klick selbst ausgeloest hat.
			$wi_rail_status = function_exists( 'wi_freemius_resend_confirmation_message' )
				? (string) wi_freemius_resend_confirmation_message( (string) $admin_email )
				: '';
			$wi_rail_last   = isset( $_GET['wi_fs_resend'] ) ? sanitize_key( wp_unslash( $_GET['wi_fs_resend'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur die Anzeige des Ergebnisses.
			if ( in_array( $wi_rail_last, array( 'site_pending', 'address_flagged' ), true ) ) {
				$wi_rail_status = '';
			}
			if ( '' !== $wi_rail_status ) {
				$out .= '<p class="wi-agent-rail-card__text" role="status">' . esc_html( $wi_rail_status ) . '</p>';
			}
			$out .= '<p class="wi-agent-rail-card__later"><a href="'
				. esc_url( function_exists( 'wi_optin_pending_ui_dismiss_url' ) ? wi_optin_pending_ui_dismiss_url() : wi_agent_rail_optin_connect_url() ) . '">'
				. esc_html__( "I'll confirm later", 'webinar-ignition' ) . '</a></p>';
			$out .= '</div>';
			return $out;
		}

		if ( ! empty( $state['pending'] ) && ! empty( $state['pending_dismissed'] ) ) {
			// Pending but dismissed — same compact reopen card the dashboard rail shows.
			$reopen = function_exists( 'wi_optin_pending_ui_reopen_url' )
				? wi_optin_pending_ui_reopen_url()
				: wi_agent_rail_optin_connect_url();
			// Tobias 2026-11-15 (§11z 1): nach "I'll confirm later" stand hier wieder
			// "Connect site", obwohl die Mail offen ist. §11q verbietet das. Jetzt derselbe
			// Satz wie oben, nur mit dem Knopf, der die Karte zurueckholt.
			$out  = '<div class="wi-agent-rail-card wi-agent-rail-card--optin">';
			$out .= '<p class="wi-agent-rail-card__eyebrow">' . esc_html__( 'Connection', 'webinar-ignition' ) . '</p>';
			$out .= '<p class="wi-agent-rail-card__text">';
			$out .= wi_agent_rail_optin_lead( (string) $admin_email );
			$out .= '</p>';
			// §11bb 3 (Opus): der Connect-Satz stand hier neben der offenen Mail. §11q und
			// OPTIN-8 verbieten ihn. Etikett, Mail-Satz und Knopf tragen die Aussage.
			$out .= '<p class="wi-agent-rail-card__actions"><a class="button button-primary wi-agent-rail-card__cta" href="' . esc_url( $reopen ) . '">' . esc_html__( 'Show confirmation again', 'webinar-ignition' ) . '</a></p>';
			$out .= '</div>';
			return $out;
		}

		// Anonymous / not fully connected (incl. registered without tracking): one compact
		// connect card. The dashboard list view picks the right building block there
		// (second-chance overlay, inline card or the re-opt-in card) — no duplicate logic.
		$out  = '<div class="wi-agent-rail-card wi-agent-rail-card--optin">';
		$out .= '<p class="wi-agent-rail-card__eyebrow">' . esc_html__( 'While you get started', 'webinar-ignition' ) . '</p>';
		$out .= '<h4 class="wi-agent-rail-card__title">' . esc_html__( 'Connect site', 'webinar-ignition' ) . '</h4>';
		$out .= '<p class="wi-agent-rail-card__text">' . esc_html__( 'Connect so tips and live help match your setup. Product activity only, no participant data.', 'webinar-ignition' ) . '</p>';
		$out .= '<p class="wi-agent-rail-card__actions"><a class="button button-primary wi-agent-rail-card__cta" href="' . esc_url( wi_agent_rail_optin_connect_url() ) . '">' . esc_html__( 'Connect', 'webinar-ignition' ) . '</a></p>';
		$out .= '</div>';
		return $out;
	}
}

if ( ! function_exists( 'wi_agent_rail_links' ) ) {
	/**
	 * Links pinned to the bottom of the standalone facts column.
	 *
	 * Empty since 2026-09-12 (Tobias): the only entry was "Support", and the studio itself
	 * IS the support — a link from inside the studio back to a support trigger led in a
	 * circle ("mehr support als im studio gibt es nicht zu verlinken"). The Support menu
	 * item and the `#wi-support` trigger stay untouched; only this column renders nothing.
	 * Kept as a function (no silent code removal, §45) so the render + JS path is unchanged.
	 *
	 * @return string
	 */
	function wi_agent_rail_links() {
		return '';
	}
}

