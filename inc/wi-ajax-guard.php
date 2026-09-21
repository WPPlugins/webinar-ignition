<?php
/**
 * E-033: shared capability gate for WI admin-only AJAX handlers.
 *
 * Six handlers verified the one-time key but never asked whether the caller is
 * allowed to act. That key is no lock: webinarignition_ajax_nonce is printed on
 * every public registration page (window.wiRegJS.ajax_nonce). And WI creates
 * subscriber accounts for attendees itself (webinarignition_auto_register_cb in
 * inc/Functions/extra_functions.php), so "any logged-in account" means anyone
 * who ever registered for a webinar — not an insider.
 *
 * One name, one place: the WI menu already requires manage_options
 * (inc/menu.php), so this only brings the doors up to the level the screens in
 * front of them always had. If the threshold ever changes, it changes here.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'webinarignition_ajax_user_can_manage' ) ) {
	/**
	 * Whether the current user may run a WI admin-only AJAX action.
	 *
	 * @return bool
	 */
	function webinarignition_ajax_user_can_manage() {
		return current_user_can( 'manage_options' );
	}
}

if ( ! function_exists( 'webinarignition_ajax_require_manage' ) ) {
	/**
	 * Stop a WI admin-only AJAX request the current user may not run.
	 *
	 * Answers like the rest of the house: wp_send_json_error with 403, never a
	 * silent die().
	 *
	 * @return void
	 */
	function webinarignition_ajax_require_manage() {
		if ( ! webinarignition_ajax_user_can_manage() ) {
			wp_send_json_error(
				array( 'message' => __( 'You are not allowed to do this.', 'webinar-ignition' ) ),
				403
			);
		}
	}
}
