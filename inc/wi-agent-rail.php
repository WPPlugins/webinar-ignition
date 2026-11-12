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

		$state['fully']             = $registered && $tracking;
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
			// Pending confirmation — reuse the pending-banner copy and the existing resend
			// handler (admin_post_wi_freemius_resend_confirmation). Landing on the dashboard
			// after the POST shows the same status message the banner shows there.
			$out  = '<div class="wi-agent-rail-card wi-agent-rail-card--optin">';
			$out .= '<p class="wi-agent-rail-card__eyebrow">' . esc_html__( 'Connection', 'webinar-ignition' ) . '</p>';
			$out .= '<h4 class="wi-agent-rail-card__title">' . esc_html__( 'Almost there: unlock your success path', 'webinar-ignition' ) . '</h4>';
			$out .= '<p class="wi-agent-rail-card__text">';
			$out .= wp_kses_post(
				sprintf(
					/* translators: %s: Admin email address */
					__( 'We sent a short confirmation to <strong>%s</strong>. One click in that email connects setup tips, live help, and updates. Product activity only, never participant data.', 'webinar-ignition' ),
					esc_html( (string) $admin_email )
				)
			);
			$out .= '</p>';
			$out .= '<form class="wi-agent-rail-card__actions" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			$out .= '<input type="hidden" name="action" value="wi_freemius_resend_confirmation" />';
			$out .= wp_nonce_field( 'wi_freemius_resend_confirmation', '_wpnonce', true, false );
			$out .= '<button type="submit" class="button wi-agent-rail-card__btn">' . esc_html__( 'Resend confirmation email', 'webinar-ignition' ) . '</button>';
			$out .= '</form>';
			$out .= '<p class="wi-agent-rail-card__later"><a href="' . esc_url( function_exists( 'wi_optin_pending_ui_dismiss_url' ) ? wi_optin_pending_ui_dismiss_url() : wi_agent_rail_optin_connect_url() ) . '">' . esc_html__( "I'll confirm later", 'webinar-ignition' ) . '</a></p>';
			$out .= '</div>';
			return $out;
		}

		if ( ! empty( $state['pending'] ) && ! empty( $state['pending_dismissed'] ) ) {
			// Pending but dismissed — same compact reopen card the dashboard rail shows.
			$reopen = function_exists( 'wi_optin_pending_ui_reopen_url' )
				? wi_optin_pending_ui_reopen_url()
				: wi_agent_rail_optin_connect_url();
			$out  = '<div class="wi-agent-rail-card wi-agent-rail-card--optin">';
			$out .= '<p class="wi-agent-rail-card__eyebrow">' . esc_html__( 'While you get started', 'webinar-ignition' ) . '</p>';
			$out .= '<h4 class="wi-agent-rail-card__title">' . esc_html__( 'Connect site', 'webinar-ignition' ) . '</h4>';
			$out .= '<p class="wi-agent-rail-card__text">' . esc_html__( 'Connect so tips and live help match your setup. Product activity only, no participant data.', 'webinar-ignition' ) . '</p>';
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

