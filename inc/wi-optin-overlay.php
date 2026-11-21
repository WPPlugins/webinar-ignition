<?php
/**
 * Opt-in overlay (second chance, Option C): modal on the webinar list view.
 *
 * Presentation only. The success/recovery moments come from the existing gating in
 * wi-optin-momentum.php / wi-optin-pending-ui.php / wi-optin-email-capture.php — this file
 * decides when the same ask is shown as an overlay instead of the inline rail card, and
 * suppresses the inline card on that request (no double ask). No new state flags.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_optin_overlay_active' ) ) {
	/**
	 * Whether the opt-in overlay modal should appear on the current WI dashboard list view.
	 *
	 * Mirror of the states where the inline primary opt-in card or the pending banner would
	 * render today (same gating functions). Two presentation-only guards on top:
	 *
	 * - pending + dismissed shows only the compact rail card today -> no modal.
	 * - after an explicit skip the modal is not shown again until the milestone arms the
	 *   one-time recovery (second chance). The inline card keeps today's behaviour there.
	 *
	 * @return bool
	 */
	function wi_optin_overlay_active() {
		// Tobias 2026-11-09: kein Modal auf der Webinar-Liste. Das Angebot kommt dort, wo der
		// Assistent gebraucht wird, nicht als Fenster ueber der Liste. Der Rest der Funktion
		// bleibt absichtlich stehen: die Datei und ihre Partials bleiben liegen, der Schalter
		// ist nur zu.
		return false;

		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		if ( empty( $_GET['page'] ) || 'webinarignition-dashboard' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return false;
		}
		// Webinar list view only. Editor (id) and create screens keep their inline card.
		if ( ( isset( $_GET['id'] ) && absint( $_GET['id'] ) > 0 ) || isset( $_GET['create'] ) ) {
			return false;
		}
		// Preview / Freemius-connect contexts never get a WI overlay on top.
		if ( ! empty( $_GET['wi_optin_preview'] ) || ! empty( $_GET['wi_optin_preview_box'] )
			|| ! empty( $_GET['wi_optin_ab_variant'] ) || ! empty( $_GET['fs_action'] ) || ! empty( $_GET['wi_lang_choice'] ) ) {
			return false;
		}

		if ( ! function_exists( 'webinarignition_fs' ) ) {
			return false;
		}
		$fs = webinarignition_fs();
		if ( ! is_object( $fs ) ) {
			return false;
		}

		$is_pending    = method_exists( $fs, 'is_pending_activation' ) && (bool) $fs->is_pending_activation();
		$is_registered = method_exists( $fs, 'is_registered' ) && method_exists( $fs, 'is_tracking_allowed' )
			&& (bool) $fs->is_registered() && (bool) $fs->is_tracking_allowed();
		// Hinweis (Gegenpruefung 13.11.): diese Datei ist zu, wi_optin_overlay_active() gibt
		// weiter oben unbedingt false zurueck. Eine Anpassung hier wuerde nirgends wirken,
		// deshalb bleibt die Zeile, wie sie war.

		// Fully connected hosts (registered + tracking) never see an ask again.
		if ( $is_registered ) {
			return false;
		}

		// Momentum disabled = the legacy always-ask card is wanted; that stays inline and
		// never becomes an intrusive modal.
		if ( function_exists( 'wi_optin_momentum_enabled' ) && ! wi_optin_momentum_enabled() ) {
			return false;
		}

		// Same primary gate as the inline card / pending banner.
		if ( function_exists( 'wi_optin_should_show_primary_ask' ) && ! wi_optin_should_show_primary_ask() ) {
			return false;
		}

		// Pending + dismissed shows only the compact rail card today; no modal.
		if ( $is_pending && function_exists( 'wi_optin_pending_ui_is_dismissed' ) && wi_optin_pending_ui_is_dismissed() ) {
			return false;
		}

		// A pending host must ALWAYS be able to finish the opt-in (resend the confirmation,
		// change the email). That need does not expire after a skip, so pending is exempt from
		// the skip gate below — same rule the standalone agent rail already applies.
		if ( $is_pending ) {
			return true;
		}

		// No modal nag after an explicit skip: the second chance is the one recovery that the
		// momentum gating arms once a milestone (10+ leads or 2+ campaigns) is reached.
		if ( function_exists( 'wi_optin_momentum_enabled' ) && wi_optin_momentum_enabled()
			&& function_exists( 'wi_optin_momentum_is_skipped' ) && wi_optin_momentum_is_skipped()
			&& ( ! function_exists( 'wi_optin_momentum_recovery_armed' ) || ! wi_optin_momentum_recovery_armed() ) ) {
			return false;
		}

		return true;
	}
}

if ( ! function_exists( 'wi_optin_overlay_render' ) ) {
	/**
	 * Render the opt-in overlay modal on the admin footer of the webinar list view.
	 *
	 * Consumes a one-time recovery ask exactly where the inline rail card would have
	 * consumed it on this request (wi_optin_momentum_consume_recovery()).
	 *
	 * @return void
	 */
	function wi_optin_overlay_render() {
		if ( ! wi_optin_overlay_active() ) {
			return;
		}
		$wi_optin_overlay_partial = defined( 'WEBINARIGNITION_PATH' ) ? WEBINARIGNITION_PATH . 'UI/opt-in/optin-dashboard-overlay.php' : '';
		// Partial missing -> nothing renders; the one-time recovery must not be spent here,
		// it stays armed for the inline rail card on its own request.
		if ( ! $wi_optin_overlay_partial || ! is_readable( $wi_optin_overlay_partial ) ) {
			return;
		}
		include $wi_optin_overlay_partial;
		// Consume the one-time recovery only after the modal really rendered.
		if ( function_exists( 'wi_optin_momentum_consume_recovery' ) ) {
			wi_optin_momentum_consume_recovery();
		}
	}
	add_action( 'admin_footer', 'wi_optin_overlay_render', 20 );
}

if ( ! function_exists( 'wi_optin_overlay_close_url' ) ) {
	/**
	 * Close / "Not right now" link for the overlay modal.
	 *
	 * Pending hosts keep the pending-dismiss URL (dismisses the pending banner + marks skipped).
	 * All other hosts (anonymous / registered without tracking) get the momentum-only skip, so a
	 * later pending state is never silently suppressed by a prematurely set pending-dismiss flag.
	 *
	 * @return string
	 */
	function wi_optin_overlay_close_url() {
		if ( function_exists( 'webinarignition_fs' ) ) {
			$fs = webinarignition_fs();
			if ( is_object( $fs ) && method_exists( $fs, 'is_pending_activation' ) && (bool) $fs->is_pending_activation() ) {
				return function_exists( 'wi_optin_pending_ui_dismiss_url' )
					? wi_optin_pending_ui_dismiss_url()
					: admin_url( 'admin.php?page=webinarignition-dashboard' );
			}
		}
		return wp_nonce_url( admin_url( 'admin-post.php?action=wi_optin_overlay_skip' ), 'wi_optin_overlay_skip' );
	}
}

if ( ! function_exists( 'wi_optin_handle_overlay_skip' ) ) {
	/**
	 * Overlay close for non-pending hosts: momentum skip only. Never touches the pending-dismiss
	 * flag (that would suppress a later "Almost there" banner) and never sets pending flags.
	 *
	 * @return void
	 */
	function wi_optin_handle_overlay_skip() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'webinar-ignition' ) );
		}
		check_admin_referer( 'wi_optin_overlay_skip' );
		if ( function_exists( 'wi_optin_momentum_mark_skipped' ) ) {
			wi_optin_momentum_mark_skipped();
		}
		$redirect = wp_get_referer();
		if ( ! $redirect ) {
			$redirect = admin_url( 'admin.php?page=webinarignition-dashboard' );
		}
		wp_safe_redirect( $redirect );
		exit;
	}
	add_action( 'admin_post_wi_optin_overlay_skip', 'wi_optin_handle_overlay_skip' );
}
