<?php
/**
 * Surface detection for WI-owned frontend pages.
 *
 * The tawk.to support widget that used to live here is gone (Tobias, 2026-11-20):
 * a third-party chat over our own screens hid the connect card and cannot see the
 * conversation the host just had. Human support will later run through the mini
 * agent, not through an embed. `wi_is_wi_page()` stays because the emoji guard and
 * the cache compatibility layer read it.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_is_wi_page' ) ) {
	/**
	 * True when the current frontend request is a WI-owned surface (registration, TY, room, etc.).
	 *
	 * @return bool
	 */
	function wi_is_wi_page() {
		// wi_needs_participant_js_protection() reaches this from option filters that can fire
		// before $GLOBALS['wp_query'] exists (plugins_loaded); get_query_var() would fatal there.
		if ( isset( $GLOBALS['wp_query'] ) && '' !== (string) get_query_var( 'webinarignition_page' ) ) {
			return true;
		}
		if ( defined( 'WI_ASSET_NEEDED' ) && WI_ASSET_NEEDED ) {
			return true;
		}
		if ( isset( $_GET['confirmed'] ) ) {
			return true;
		}
		return false;
	}
}
