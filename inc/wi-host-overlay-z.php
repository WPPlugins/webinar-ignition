<?php
/**
 * One z-index scale for WI host-only overlays on participant pages.
 *
 * Two bands, because two different things must stay on top:
 *
 *  - The admin-hint box and the corner design/settings icons are anchored at the TOP
 *    (or scroll into it), so they must stay BELOW the WP admin bar (99999) — otherwise
 *    a page element paints over the admin bar.
 *  - The mini agent (pencil / FAB / panel / quote) is anchored at the BOTTOM and never
 *    touches the admin bar, but it must stay ABOVE the webinar room's own chrome
 *    (sidebar toggle 100001, language-switch gradient 100052), or the room would draw
 *    over the panel.
 *
 * Every host overlay references these variables instead of picking its own near-max
 * number.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_host_overlay_z_scale_print' ) ) {
	function wi_host_overlay_z_scale_print() {
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		echo '<style id="wi-host-overlay-z-scale">:root{'
			// Below the WP admin bar (99999) — top-anchored page hints.
			. '--wi-z-notice:99900;'
			. '--wi-z-icons:99910;'
			// Above the room chrome (<=100052), below the full-screen loader (999999).
			. '--wi-z-pencil:999900;'
			. '--wi-z-fab:999910;'
			. '--wi-z-panel:999920;'
			. '--wi-z-quote:999930;'
			. '--wi-z-host-bar:9000;'
			// Collapsed task-bar stand-in by the FAB: just below the FAB (999910) so the FAB stays
			// the clickable element above it.
			. '--wi-z-host-bar-toggle:999905;'
			. '}</style>';
	}
}
add_action( 'wp_footer', 'wi_host_overlay_z_scale_print', 5 );
add_action( 'admin_footer', 'wi_host_overlay_z_scale_print', 5 );
