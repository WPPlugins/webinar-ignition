<?php
/**
 * Stable asset query versions for WebinarIgnition (cache bust on plugin release, not every request).
 *
 * @package Webinar_Ignition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_asset_build_stamp' ) ) {
	/**
	 * Build stamp of one delivered file: the first 8 hex digits of its md5.
	 *
	 * Why not the file's mtime (Tobias 2026-11-08): mtime is not part of the file. A deploy that
	 * copies a file with rsync -a, a restored backup or a checkout keeps the old timestamp, and a
	 * file whose CONTENT changed then kept its old ?ver. Measured twice in one day: the server ran
	 * an old inc/lp/js/registration-page.js under ?ver=4.27.1 while the repo had a new one, so a
	 * browser that had the file never asked again.
	 *
	 * The hash is read from the file itself, memoized for the request (26 call sites, one stat
	 * each) and refreshed only when the plugin version changes, because the value cannot change
	 * without the file changing.
	 *
	 * @param string $relative_path Path relative to WEBINARIGNITION_PATH, e.g. 'assets/foo.js'.
	 * @return string 8 hex digits, or '' when the file is not readable.
	 */
	function wi_asset_build_stamp( $relative_path = '' ) {
		static $memo = array();
		if ( ! is_string( $relative_path ) || '' === $relative_path || ! defined( 'WEBINARIGNITION_PATH' ) ) {
			return '';
		}
		$relative_path = ltrim( $relative_path, '/' );
		if ( isset( $memo[ $relative_path ] ) ) {
			return $memo[ $relative_path ];
		}
		$full = WEBINARIGNITION_PATH . $relative_path;
		if ( ! is_readable( $full ) ) {
			$memo[ $relative_path ] = '';
			return '';
		}
		$hash = @md5_file( $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a broken file must not break the page.
		$memo[ $relative_path ] = is_string( $hash ) && '' !== $hash ? substr( $hash, 0, 8 ) : '';
		return $memo[ $relative_path ];
	}
}

if ( ! function_exists( 'wi_asset_version' ) ) {
	/**
	 * Version string for wp_enqueue_* / wp_register_* $ver parameter.
	 *
	 * The version is `<plugin version>.<build stamp>`: the release version keeps a human anchor,
	 * the content hash makes the URL change exactly when the file changes. No file time, in any
	 * mode, because a file time is not part of the file.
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

		$stamp = wi_asset_build_stamp( $relative_path );
		if ( '' !== $stamp ) {
			return $base . '.' . $stamp;
		}

		return $base;
	}
}

if ( ! function_exists( 'wi_asset_stamp_url' ) ) {
	/**
	 * Put the build stamp of OUR file on an enqueued script or style URL.
	 *
	 * One filter instead of twenty call sites: `class-frontend-scripts.php` alone passes
	 * WEBINARIGNITION_VERSION to about twenty wp_register_* calls, and the release version only
	 * changes on a release. So a file that changed without a release kept its old ?ver and a
	 * browser that had it never asked again (measured twice on 2026-11-08). Only URLs that point
	 * into this plugin are touched, every foreign URL is returned unchanged.
	 *
	 * @param string $src    Asset URL.
	 * @param string $handle Optional handle (unused, kept for the filter signature).
	 * @return string
	 */
	function wi_asset_stamp_url( $src, $handle = '' ) {
		if ( ! is_string( $src ) || '' === $src ) {
			return $src;
		}
		if ( ! defined( 'WEBINARIGNITION_URL' ) || ! defined( 'WEBINARIGNITION_PATH' ) ) {
			return $src;
		}
		$base_url = (string) WEBINARIGNITION_URL;
		if ( '' === $base_url || 0 !== strpos( $src, $base_url ) ) {
			return $src;
		}
		$relative = ltrim( substr( $src, strlen( $base_url ) ), '/' );
		if ( '' === $relative ) {
			return $src;
		}
		$path = $relative;
		$cut  = strcspn( $path, '?#' );
		$path = substr( $path, 0, $cut );
		$stamp = wi_asset_build_stamp( $path );
		if ( '' === $stamp ) {
			return $src;
		}
		$version = ( defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1' ) . '.' . $stamp;
		$clean   = remove_query_arg( 'ver', $src );
		return add_query_arg( 'ver', rawurlencode( $version ), $clean );
	}
}
add_filter( 'script_loader_src', 'wi_asset_stamp_url', 20, 2 );
add_filter( 'style_loader_src', 'wi_asset_stamp_url', 20, 2 );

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

		// A purge must never take the whole request down. A third-party cache plugin
		// throwing here (measured 2026-09-10 on befreiedeinpotential.com: Cache Enabler's
		// full purge walks cached URLs through url_to_postid(), which dereferences the
		// not-yet-created $wp_rewrite) would otherwise fatal every request AND leave the
		// version flag below unset — so the purge would retry forever. Swallow the throw,
		// then always record the version so the loop cannot form.
		try {
			wi_run_version_change_cache_purge();
		} catch ( \Throwable $e ) {
			// Best-effort only — never let a cache purge break the site.
		}
		update_option( $opt_key, WEBINARIGNITION_VERSION, false );
	}
}

if ( ! function_exists( 'wi_on_upgrader_process_complete_maybe_purge' ) ) {
	/**
	 * When WI is updated via the WordPress upgrader, purge caches immediately.
	 *
	 * @param WP_Upgrader $upgrader Upgrader instance.
	 * @param array       $options  Hook payload (hook_extra).
	 */
	function wi_on_upgrader_process_complete_maybe_purge( $upgrader, $options ) {
		if ( empty( $options['type'] ) || 'plugin' !== $options['type'] ) {
			return;
		}
		if ( empty( $options['action'] ) || 'update' !== $options['action'] ) {
			return;
		}

		$wi_plugins = array(
			'webinarignition-premium/webinarignition.php',
			'webinar-ignition/webinarignition.php',
		);

		// Bulk updates carry the plugin list in 'plugins'; single updates carry one 'plugin'.
		$wi_touched = false;
		if ( ! empty( $options['plugins'] ) && is_array( $options['plugins'] ) ) {
			foreach ( $options['plugins'] as $plugin ) {
				if ( in_array( $plugin, $wi_plugins, true ) ) {
					$wi_touched = true;
					break;
				}
			}
		} elseif ( ! empty( $options['plugin'] ) && in_array( $options['plugin'], $wi_plugins, true ) ) {
			$wi_touched = true;
		}

		if ( ! $wi_touched ) {
			return;
		}

		try {
			wi_run_version_change_cache_purge();
		} catch ( \Throwable $e ) {
			// Best-effort only — never let a cache purge break the upgrader request.
		}
		if ( defined( 'WEBINARIGNITION_VERSION' ) ) {
			update_option( 'webinarignition_cache_purged_version', WEBINARIGNITION_VERSION, false );
		}

		// #D2: WI was among the plugins the WP upgrader just updated (click or bulk). The
		// short-lived transient flags the following plugins.php "updated" landing page so it
		// hands the host over to our dashboard instead. Background auto-updates run with the
		// Automatic_Upgrader_Skin and never show that landing page — they skip the redirect
		// (the "What's new" banner still appears on the next dashboard visit).
		$is_automatic = class_exists( 'Automatic_Upgrader_Skin' )
			&& isset( $upgrader->skin )
			&& $upgrader->skin instanceof Automatic_Upgrader_Skin;
		if ( ! $is_automatic ) {
			set_transient( 'wi_just_updated_redirect', 1, 10 * MINUTE_IN_SECONDS );
		}
	}
}

// Runs on 'init', not 'plugins_loaded': the page-cache plugins this purges (Cache Enabler)
// walk every cached URL through url_to_postid(), which needs $wp_rewrite — created just
// before 'init'. On 'plugins_loaded' that global is null, so the purge fataled the whole
// site (befreiedeinpotential.com, 2026-09-10). 'init' is still early enough to bust the
// caches before any output.
add_action( 'init', 'wi_maybe_purge_caches_on_version_change', 999 );
add_action( 'upgrader_process_complete', 'wi_on_upgrader_process_complete_maybe_purge', 20, 2 );

if ( ! function_exists( 'wi_dashboard_onboarding_seed_whats_new' ) ) {
	/**
	 * Ensure a "What's new" option exists for a version. Maintained at release time
	 * (wi_whats_new_<version>); seeded with a neutral placeholder so the banner after an
	 * update always has something honest to show until a real release note is stored.
	 *
	 * @param string $version Version to seed for.
	 */
	function wi_dashboard_onboarding_seed_whats_new( $version ) {
		$key = 'wi_whats_new_' . sanitize_key( $version );
		$existing = get_option( $key, false );
		// Never overwrite a real release note. Only seed when nothing or an empty
		// value is stored, so the banner always has honest content to show.
		if ( is_array( $existing ) && ! empty( $existing ) ) {
			return;
		}
		$items = array(
			__( 'New starting point: tell your webinar in one sentence — the AI Agent takes it from there.', 'webinar-ignition' ),
			__( 'The dashboard video playlist is gone; the demo is now a quiet footer link.', 'webinar-ignition' ),
			__( 'After an update, WordPress now returns you to the WebinarIgnition dashboard with "What is new".', 'webinar-ignition' ),
		);
		update_option( $key, $items, false );
	}
}

if ( ! function_exists( 'wi_dashboard_onboarding_mark_version_change' ) ) {
	/**
	 * Remember when WebinarIgnition changed version. Runs on plugins_loaded, once the
	 * current WEBINARIGNITION_VERSION is known. Covers every update path (click, bulk,
	 * background auto-update and manual upload). A fresh install has no previous version
	 * recorded and stays silent — no "What's new" banner on first run.
	 *
	 * The dashboard list view reads wi_just_updated_to to show the banner once per version.
	 */
	function wi_dashboard_onboarding_mark_version_change() {
		if ( ! defined( 'WEBINARIGNITION_VERSION' ) || wp_installing() ) {
			return;
		}
		$cur  = (string) WEBINARIGNITION_VERSION;
		$prev = (string) get_option( 'wi_prev_version', '' );

		if ( '' === $prev ) {
			// First run of this code. A site that already ran an older WI release recorded
			// its version in the legacy cache-purge option — treat that as an update so the
			// first banner is not silently skipped. A truly fresh install has no record.
			// Runs before wi_maybe_purge_caches_on_version_change (priority 999), which
			// overwrites that legacy option with the current version on the same request.
			$legacy = (string) get_option( 'webinarignition_cache_purged_version', '' );
			if ( '' !== $legacy && $legacy !== $cur ) {
				update_option( 'wi_just_updated_to', $cur, false );
				wi_dashboard_onboarding_seed_whats_new( $cur );
			}
			update_option( 'wi_prev_version', $cur, false );
			return;
		}

		if ( $prev !== $cur ) {
			update_option( 'wi_just_updated_to', $cur, false );
			wi_dashboard_onboarding_seed_whats_new( $cur );
			update_option( 'wi_prev_version', $cur, false );
		}
	}
}
add_action( 'plugins_loaded', 'wi_dashboard_onboarding_mark_version_change', 500 );

if ( ! function_exists( 'wi_maybe_redirect_after_click_update' ) ) {
	/**
	 * After a WP click/bulk update that included WebinarIgnition, WordPress lands on
	 * plugins.php?updated=true. Replace that intermediate page with our dashboard and the
	 * "What's new" banner (D2, Tobias 07.09.). Gated hard: only when WI was among the
	 * updated plugins (transient set by the upgrader hook), only on the plugins.php
	 * "updated" landing page, and never a second time — the transient is consumed here.
	 */
	function wi_maybe_redirect_after_click_update() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- trusted WP redirect target.
		if ( ! isset( $_GET['updated'] ) ) {
			return;
		}
		$pagenow = isset( $GLOBALS['pagenow'] ) ? $GLOBALS['pagenow'] : '';
		if ( 'plugins.php' !== $pagenow ) {
			return;
		}
		if ( ! get_transient( 'wi_just_updated_redirect' ) ) {
			return;
		}
		delete_transient( 'wi_just_updated_redirect' );
		wp_safe_redirect( admin_url( 'admin.php?page=webinarignition-dashboard' ) );
		exit;
	}
}
add_action( 'admin_init', 'wi_maybe_redirect_after_click_update', 5 );

if ( ! function_exists( 'wi_whats_new_dismiss_handler' ) ) {
	/**
	 * Site-wide dismissal of the "What's new" banner for one version. Standard admin-post
	 * link with nonce; no new menu entry or DB table (an option flag per version).
	 */
	function wi_whats_new_dismiss_handler() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'webinar-ignition' ) );
		}
		check_admin_referer( 'wi_whats_new_dismiss' );
		$ver = isset( $_GET['ver'] ) ? sanitize_text_field( wp_unslash( $_GET['ver'] ) ) : '';
		if ( '' !== $ver ) {
			update_option( 'wi_whats_new_seen_' . sanitize_key( $ver ), 1, false );
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'admin.php?page=webinarignition-dashboard' ) );
		exit;
	}
}
add_action( 'admin_post_wi_whats_new_dismiss', 'wi_whats_new_dismiss_handler' );


if ( ! function_exists( 'wi_fingerprint_asset_version' ) ) {
	/**
	 * Cache-busting version token for one file, from its content.
	 *
	 * Same stamp as wi_asset_version(), without the release prefix. Kept for the call sites that
	 * already use it; a file time is deliberately not used (see wi_asset_build_stamp()).
	 *
	 * @param string $relative_path Path relative to WEBINARIGNITION_PATH, e.g. 'assets/foo.js'.
	 * @return string
	 */
	function wi_fingerprint_asset_version( $relative_path = '' ) {
		$base  = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1';
		$stamp = wi_asset_build_stamp( $relative_path );
		return '' !== $stamp ? $base . '-' . $stamp : $base;
	}
}
