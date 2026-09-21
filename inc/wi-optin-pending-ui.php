<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_optin_pending_ui_is_dismissed' ) ) {
	/**
	 * Whether the pending-confirmation dashboard UI is hidden until reopen.
	 *
	 * @return bool
	 */
	function wi_optin_pending_ui_is_dismissed() {
		return true === (bool) get_option( 'wi_optin_pending_ui_dismissed', false );
	}
}

if ( ! function_exists( 'wi_optin_pending_ui_dismiss' ) ) {
	/**
	 * Hide pending confirmation UI; Freemius pending state stays intact.
	 *
	 * @return void
	 */
	function wi_optin_pending_ui_dismiss() {
		update_option( 'wi_optin_pending_ui_dismissed', true, false );
		update_option( 'wi_optin_confirmed', true );
		if ( function_exists( 'wi_optin_momentum_mark_skipped' ) ) {
			wi_optin_momentum_mark_skipped();
		}
	}
}

if ( ! function_exists( 'wi_optin_pending_ui_reopen' ) ) {
	/**
	 * Show pending confirmation UI again via Opt-in 4 success menu.
	 *
	 * @return void
	 */
	function wi_optin_pending_ui_reopen() {
		delete_option( 'wi_optin_pending_ui_dismissed' );
	}
}

if ( ! function_exists( 'wi_optin_pending_ui_should_show_banner' ) ) {
	/**
	 * @return bool
	 */
	function wi_optin_pending_ui_should_show_banner() {
		if ( ! function_exists( 'webinarignition_fs' ) ) {
			return false;
		}
		$fs = webinarignition_fs();
		if ( ! is_object( $fs ) || ! method_exists( $fs, 'is_pending_activation' ) ) {
			return false;
		}
		return (bool) $fs->is_pending_activation() && ! wi_optin_pending_ui_is_dismissed();
	}
}

if ( ! function_exists( 'wi_optin_pending_ui_menu_visible' ) ) {
	/**
	 * Show Opt-in 4 success menu when not fully opted in, including after dismiss.
	 *
	 * @return bool
	 */
	function wi_optin_pending_ui_menu_visible() {
		if ( ! function_exists( 'webinarignition_fs' ) ) {
			return false;
		}
		$fs = webinarignition_fs();
		if ( ! is_object( $fs ) ) {
			return false;
		}
		$is_registered = method_exists( $fs, 'is_registered' ) && method_exists( $fs, 'is_tracking_allowed' )
			&& $fs->is_registered() && $fs->is_tracking_allowed();
		if ( $is_registered ) {
			return false;
		}
		// Always visible until fully connected (registered + tracking). The menu is the host's
		// guaranteed entry point to (re)send the confirmation or change the email — hiding it
		// while pending (not yet dismissed) left hosts with no reachable opt-in at all.
		return true;
	}
}

if ( ! function_exists( 'wi_optin_pending_ui_dismiss_url' ) ) {
	/**
	 * @return string
	 */
	function wi_optin_pending_ui_dismiss_url() {
		return wp_nonce_url(
			add_query_arg(
				array(
					'page'                    => 'webinarignition-dashboard',
					'wi_optin_pending_dismiss' => '1',
				),
				admin_url( 'admin.php' )
			),
			'wi_optin_pending_ui',
			'wi_optin_pending_nonce'
		);
	}
}

if ( ! function_exists( 'wi_optin_pending_ui_reopen_url' ) ) {
	/**
	 * @param bool $absolute Absolute admin URL when true.
	 * @return string
	 */
	function wi_optin_pending_ui_reopen_url( $absolute = true ) {
		$args = array(
			'page'                   => 'webinarignition-dashboard',
			'wi_optin_reopen'        => '1',
			'wi_optin_pending_nonce' => wp_create_nonce( 'wi_optin_pending_ui' ),
		);
		if ( $absolute ) {
			return add_query_arg( $args, admin_url( 'admin.php' ) );
		}
		return add_query_arg( $args, 'admin.php' );
	}
}

if ( ! function_exists( 'wi_optin_pending_ui_handle_admin_get' ) ) {
	/**
	 * Handle dismiss / reopen query args on the WI dashboard.
	 *
	 * @return void
	 */
	function wi_optin_pending_ui_handle_admin_get() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( empty( $_GET['page'] ) || 'webinarignition-dashboard' !== sanitize_text_field( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}

		$nonce = isset( $_GET['wi_optin_pending_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['wi_optin_pending_nonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'wi_optin_pending_ui' ) ) {
			return;
		}

		$redirect = admin_url( 'admin.php?page=webinarignition-dashboard' );

		if ( ! empty( $_GET['wi_optin_pending_dismiss'] ) ) {
			wi_optin_pending_ui_dismiss();
			wp_safe_redirect( $redirect );
			exit;
		}

		if ( ! empty( $_GET['wi_optin_reopen'] ) ) {
			wi_optin_pending_ui_reopen();
			wp_safe_redirect( $redirect . '#opt-in-box' );
			exit;
		}
	}
	add_action( 'admin_init', 'wi_optin_pending_ui_handle_admin_get', 5 );
}
