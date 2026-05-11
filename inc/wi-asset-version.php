<?php
/**
 * Stable asset query versions for WebinarIgnition (cache bust on plugin release, not every request).
 *
 * @package Webinar_Ignition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_asset_version' ) ) {
	/**
	 * Version string for wp_enqueue_* / wp_register_* $ver parameter.
	 *
	 * Default: WEBINARIGNITION_VERSION (busts browser/CDN cache once per release).
	 * Optional: when WEBINARIGNITION_DEV_MODE is true and $relative_path is set, append filemtime.
	 *
	 * @param string $relative_path Path relative to WEBINARIGNITION_PATH, e.g. 'assets/foo.js'.
	 * @return string
	 */
	function wi_asset_version( $relative_path = '' ) {
		$base = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1';

		$suffix = apply_filters( 'wi_asset_version_suffix', '', $relative_path );
		if ( is_string( $suffix ) && '' !== $suffix ) {
			return $base . $suffix;
		}

		if (
			defined( 'WEBINARIGNITION_DEV_MODE' )
			&& WEBINARIGNITION_DEV_MODE
			&& is_string( $relative_path )
			&& '' !== $relative_path
			&& defined( 'WEBINARIGNITION_PATH' )
		) {
			$full = WEBINARIGNITION_PATH . ltrim( $relative_path, '/' );
			if ( is_readable( $full ) ) {
				$m = (int) filemtime( $full );
				if ( $m > 0 ) {
					return $base . '-' . (string) $m;
				}
			}
		}

		return $base;
	}
}

if ( ! function_exists( 'wi_run_version_change_cache_purge' ) ) {
	/**
	 * Best-effort flush of WP object cache and common page-cache plugins (no hard dependencies).
	 */
	function wi_run_version_change_cache_purge() {
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}

		// WP Rocket.
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}

		// W3 Total Cache.
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}

		// LiteSpeed (hook-based).
		if ( has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' );
		}

		// Autoptimize.
		if ( class_exists( 'autoptimizeCache' ) && is_callable( array( 'autoptimizeCache', 'clearall' ) ) ) {
			autoptimizeCache::clearall();
		}

		// WP Super Cache.
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}

		// SG Optimizer (SiteGround).
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}

		/**
		 * After WebinarIgnition detects a version change and runs built-in purges.
		 *
		 * @param string $version Current WEBINARIGNITION_VERSION.
		 */
		do_action( 'wi_version_change_cache_purge', defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '' );
	}
}

if ( ! function_exists( 'wi_maybe_purge_caches_on_version_change' ) ) {
	/**
	 * Run cache purge once per WEBINARIGNITION_VERSION bump (SCP deploys, manual uploads, etc.).
	 */
	function wi_maybe_purge_caches_on_version_change() {
		if ( ! defined( 'WEBINARIGNITION_VERSION' ) || wp_installing() ) {
			return;
		}

		$opt_key = 'webinarignition_cache_purged_version';
		$saved   = get_option( $opt_key, '' );
		if ( (string) $saved === (string) WEBINARIGNITION_VERSION ) {
			return;
		}

		wi_run_version_change_cache_purge();
		update_option( $opt_key, WEBINARIGNITION_VERSION, false );
	}
}

if ( ! function_exists( 'wi_on_upgrader_process_complete_maybe_purge' ) ) {
	/**
	 * When WI is updated via the WordPress upgrader, purge caches immediately.
	 *
	 * @param WP_Upgrader $upgrader Upgrader instance (unused).
	 * @param array       $options  Hook payload.
	 */
	function wi_on_upgrader_process_complete_maybe_purge( $upgrader, $options ) {
		unset( $upgrader );

		if ( empty( $options['type'] ) || 'plugin' !== $options['type'] ) {
			return;
		}
		if ( empty( $options['action'] ) || 'update' !== $options['action'] ) {
			return;
		}
		if ( empty( $options['plugins'] ) || ! is_array( $options['plugins'] ) ) {
			return;
		}

		$wi_plugins = array(
			'webinarignition-premium/webinarignition.php',
			'webinar-ignition/webinarignition.php',
		);

		foreach ( $options['plugins'] as $plugin ) {
			if ( in_array( $plugin, $wi_plugins, true ) ) {
				wi_run_version_change_cache_purge();
				if ( defined( 'WEBINARIGNITION_VERSION' ) ) {
					update_option( 'webinarignition_cache_purged_version', WEBINARIGNITION_VERSION, false );
				}
				break;
			}
		}
	}
}

add_action( 'plugins_loaded', 'wi_maybe_purge_caches_on_version_change', 999 );
add_action( 'upgrader_process_complete', 'wi_on_upgrader_process_complete_maybe_purge', 20, 2 );


if ( ! function_exists( 'wi_fingerprint_asset_version' ) ) {
	/**
	 * Cache-busting version token derived from filemtime (safe for prod).
	 *
	 * Use for high-churn assets where nginx may serve stale copies even when
	 * WEBINARIGNITION_VERSION is OPcached or CDN-pinned on unrelated pages.
	 *
	 * @param string $relative_path Path relative to WEBINARIGNITION_PATH, e.g. 'assets/foo.js'.
	 * @return string
	 */
	function wi_fingerprint_asset_version( $relative_path = '' ) {
		$base = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1';

		if ( ! is_string( $relative_path ) || '' === $relative_path || ! defined( 'WEBINARIGNITION_PATH' ) ) {
			return $base;
		}

		$full = WEBINARIGNITION_PATH . ltrim( $relative_path, '/' );
		if ( ! is_readable( $full ) ) {
			return $base;
		}

		$m = (int) filemtime( $full );
		if ( $m <= 0 ) {
			return $base;
		}

		return $base . '-' . (string) $m;
	}
}
