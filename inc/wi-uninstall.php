<?php
/**
 * WebinarIgnition uninstall cleanup (Freemius `after_uninstall`).
 *
 * Replaces the former root uninstall.php. Freemius fires `after_uninstall` when the plugin
 * is deleted and neither the free nor the premium copy is still active — that replaces the
 * old manual dual-active guard. Only analytics data is removed; leads, campaigns, mails and
 * Freemius data are never touched.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_uninstall_cleanup_analytics' ) ) {
	/**
	 * Delete one site's analytics tables, options and transients.
	 *
	 * @return void
	 */
	function wi_uninstall_cleanup_analytics() {
		global $wpdb;

		foreach ( array( $wpdb->prefix . 'wi_funnel_daily', $wpdb->prefix . 'wi_visitor_touch', $wpdb->prefix . 'wi_short_links' ) as $wi_table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DROP TABLE IF EXISTS `{$wi_table}`" );
		}

		$wi_likes    = array( 'wi_funnel_', 'wi_visitor_touch', 'wi_fb_', 'wi_fe_', 'wi_cal_', 'wi_live_prev_' );
		$wi_prefixes = array( '', '_transient_', '_transient_timeout_', '_site_transient_', '_site_transient_timeout_' );

		foreach ( $wi_likes as $wi_like ) {
			foreach ( $wi_prefixes as $wi_prefix ) {
				$wi_pattern = $wpdb->esc_like( $wi_prefix . $wi_like ) . '%';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wi_pattern ) );
			}
		}
	}
}

if ( ! function_exists( 'wi_uninstall_cleanup_network_transients' ) ) {
	/**
	 * Delete analytics site-transients (and their timeout rows) from sitemeta.
	 *
	 * @return void
	 */
	function wi_uninstall_cleanup_network_transients() {
		global $wpdb;
		if ( ! isset( $wpdb->sitemeta ) ) {
			return;
		}

		$wi_likes    = array( 'wi_funnel_', 'wi_visitor_touch', 'wi_fb_', 'wi_fe_', 'wi_cal_', 'wi_live_prev_' );
		$wi_prefixes = array( '_site_transient_', '_site_transient_timeout_' );

		foreach ( $wi_likes as $wi_like ) {
			foreach ( $wi_prefixes as $wi_prefix ) {
				$wi_pattern = $wpdb->esc_like( $wi_prefix . $wi_like ) . '%';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $wi_pattern ) );
			}
		}
	}
}

if ( ! function_exists( 'wi_uninstall_cleanup' ) ) {
	/**
	 * Freemius `after_uninstall` callback.
	 *
	 * Network-activated: clean every site. Site-bound: only the current site. The plugin is
	 * already inactive here, so a network uninstall can in practice reach only the current
	 * site — under-cleaning is safer than deleting analytics rows of sites still running WI.
	 *
	 * @return void
	 */
	function wi_uninstall_cleanup() {
		if ( ! function_exists( 'is_plugin_active' ) || ! function_exists( 'is_plugin_active_for_network' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		// Dual-active safety: free and premium share the analytics tables, so only the copy
		// that is removed last may clean up. Freemius' own guard cannot see this: it derives the
		// free basename from the premium slug as "webinarignition/…", while the real wp.org slug
		// is "webinar-ignition/…" — so an active free copy would otherwise be missed.
		$wi_self_basename = defined( 'WEBINARIGNITION_PLUGIN_BASENAME' ) ? WEBINARIGNITION_PLUGIN_BASENAME : '';
		foreach ( array( 'webinar-ignition/webinarignition.php', 'webinarignition-premium/webinarignition.php' ) as $wi_variant ) {
			if ( $wi_variant === $wi_self_basename ) {
				continue;
			}
			if ( is_plugin_active( $wi_variant )
				|| ( function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( $wi_variant ) ) ) {
				return;
			}
		}

		$wi_network_active = false;
		if ( is_multisite() && defined( 'WEBINARIGNITION_PLUGIN_BASENAME' ) ) {
			$wi_network_active = function_exists( 'is_plugin_active_for_network' )
				&& is_plugin_active_for_network( WEBINARIGNITION_PLUGIN_BASENAME );
		}

		if ( $wi_network_active && function_exists( 'get_sites' ) && function_exists( 'switch_to_blog' ) ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $wi_site_id ) {
				switch_to_blog( (int) $wi_site_id );
				wi_uninstall_cleanup_analytics();
				restore_current_blog();
			}
			wi_uninstall_cleanup_network_transients();
		} else {
			wi_uninstall_cleanup_analytics();
		}
	}
}
