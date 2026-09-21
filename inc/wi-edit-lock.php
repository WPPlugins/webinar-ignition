<?php
/**
 * Edit-Lock (Ziel D, Tobias 2026-08-31): dirty-based conflict protection between the
 * wp-admin editor and the MCP/kernel.
 *
 * The conflict is NOT time — it is an UNSAVED change. The wp-admin editor reports "I have
 * unsaved changes" (dirty) while it edits; a kernel/MCP write then asks instead of clobbering
 * that unsaved work. An admin who merely LOOKS (not dirty) never blocks anything — the kernel
 * writes freely and the editor reloads.
 *
 * The dirty flag names the person who is editing, so the host can see whether it is themselves
 * or a colleague in the next room.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_edit_lock_dirty_ttl' ) ) {
	/**
	 * How long a dirty flag survives. Self-healing: if the browser closes without saving, the
	 * flag expires on its own instead of blocking the kernel forever.
	 *
	 * @return int Seconds.
	 */
	function wi_edit_lock_dirty_ttl() {
		return (int) apply_filters( 'wi_edit_lock_dirty_ttl', 30 * MINUTE_IN_SECONDS );
	}
}

if ( ! function_exists( 'wi_edit_lock_mark_dirty' ) ) {
	/**
	 * Record that the current wp-admin user has unsaved changes on this campaign.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return void
	 */
	function wi_edit_lock_mark_dirty( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return;
		}
		$u = wp_get_current_user();
		set_transient(
			'wi_edit_dirty_' . $campaign_id,
			array(
				'user_id'   => get_current_user_id(),
				'user_name' => ( $u && ! empty( $u->display_name ) ) ? (string) $u->display_name : __( 'Someone', 'webinar-ignition' ),
				'ts'        => time(),
			),
			wi_edit_lock_dirty_ttl()
		);
	}
}

if ( ! function_exists( 'wi_edit_lock_clear' ) ) {
	/**
	 * Clear the dirty flag (the editor saved or navigated away).
	 *
	 * @param int $campaign_id Campaign id.
	 * @return void
	 */
	function wi_edit_lock_clear( $campaign_id ) {
		delete_transient( 'wi_edit_dirty_' . absint( $campaign_id ) );
	}
}

if ( ! function_exists( 'wi_edit_lock_get' ) ) {
	/**
	 * Read the dirty flag, or an empty array when nobody is editing.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array{user_id:int,user_name:string,ts:int}
	 */
	function wi_edit_lock_get( $campaign_id ) {
		$d = get_transient( 'wi_edit_dirty_' . absint( $campaign_id ) );
		return is_array( $d ) ? $d : array();
	}
}

if ( ! function_exists( 'wi_edit_lock_is_dirty' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @return bool
	 */
	function wi_edit_lock_is_dirty( $campaign_id ) {
		return ! empty( wi_edit_lock_get( $campaign_id ) );
	}
}

// AJAX: the wp-admin editor posts its dirty state.
add_action(
	'wp_ajax_wi_edit_lock_mark_dirty',
	function () {
		check_ajax_referer( 'webinarignition_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
		}
		wi_edit_lock_mark_dirty( isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0 );
		wp_send_json_success( array( 'dirty' => true ) );
	}
);

add_action(
	'wp_ajax_wi_edit_lock_clear',
	function () {
		check_ajax_referer( 'webinarignition_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
		}
		wi_edit_lock_clear( isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0 );
		wp_send_json_success( array( 'dirty' => false ) );
	}
);
