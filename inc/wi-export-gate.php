<?php
/**
 * One gate for the registrant export. Deny by default.
 *
 * Why this file exists (Tobias 2026-11-02):
 * The licence gate lives in inc/wi-100ms-license-gate.php, and that file is loaded through
 * wi_safe_require_once() — a loader that skips a broken or missing file instead of failing.
 * Four call sites asked "does the function exist? then ask it". If the file did not load, the
 * answer was therefore "yes, download", which is a licence leak, not a security hole: the data
 * belongs to the site owner. In doubt the answer is no, and a broken file must be visible.
 *
 * Callers use wi_export_is_allowed() instead of calling the licence function themselves.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_export_gate_is_broken' ) ) {
	/**
	 * Did the licence gate itself fail to load?
	 *
	 * A missing function means the premium gate file is absent or did not parse. That state is
	 * reported to the admin and logged, so it is fixed instead of being hidden behind a download.
	 *
	 * @return bool
	 */
	function wi_export_gate_is_broken() {
		return ! function_exists( 'wi_license_can_export_leads' );
	}
}

if ( ! function_exists( 'wi_export_gate_report_broken' ) ) {
	/**
	 * Remember and log a broken gate once per request.
	 *
	 * @return void
	 */
	function wi_export_gate_report_broken() {
		static $reported = false;
		if ( $reported ) {
			return;
		}
		$reported = true;

		if ( function_exists( 'update_option' ) ) {
			update_option( 'wi_export_gate_broken_at', time(), false );
		}
		if ( function_exists( 'do_action' ) ) {
			do_action( 'wi_export_gate_broken' );
		}
		if ( function_exists( 'error_log' ) ) {
			error_log( '[WebinarIgnition] Export gate missing: wi_license_can_export_leads() is not loaded. Export denied by default.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}

if ( ! function_exists( 'wi_export_is_allowed' ) ) {
	/**
	 * May this install download the registrant list?
	 *
	 * Deny by default: no gate function means no export. The only "yes" comes from the licence
	 * function itself, so the plan table stays the single source of truth.
	 *
	 * @return bool
	 */
	function wi_export_is_allowed() {
		if ( wi_export_gate_is_broken() ) {
			wi_export_gate_report_broken();
			return false;
		}
		return (bool) wi_license_can_export_leads();
	}
}

if ( ! function_exists( 'wi_export_gate_admin_notice' ) ) {
	/**
	 * Tell the admin, on the spot, that the download is off because a file did not load.
	 *
	 * @return void
	 */
	function wi_export_gate_admin_notice() {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! wi_export_gate_is_broken() ) {
			return;
		}
		echo '<div class="notice notice-error"><p><strong>WebinarIgnition:</strong> ';
		echo esc_html__(
			'The licence check did not load, so the registrant download stays off for now. Nothing is lost, and your registrants stay in this webinar. Install this version again under Plugins, and the download works.',
			'webinar-ignition'
		);
		echo '</p></div>';
	}
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'admin_notices', 'wi_export_gate_admin_notice' );
}
