<?php
/**
 * WebinarIgnition — Cache Compatibility Layer
 *
 * Ensures participant-facing WI pages (registration, thank-you, live, replay)
 * are excluded from full-page caches and JS optimizers across the most common
 * cache plugins: LiteSpeed Cache, WP Rocket, Breeze, W3 Total Cache, Autoptimize,
 * SG Optimizer, and any plugin that honors WordPress nocache_headers().
 *
 * Hardcoded (Shortcode / Legacy) and Gutenberg/FSE pages are handled by the
 * same central helper — page detection relies on WI query vars and URL signals,
 * not on markup differences between the two rendering paths.
 *
 * @package Webinar_Ignition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ─────────────────────────────────────────────────────────────────────────────
// 1. Central detection: is this request a participant-facing WI page?
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_is_participant_cache_bypass_request' ) ) {
	/**
	 * Returns true when the current request is a participant-facing WI page that
	 * must never be served from a full-page cache.
	 *
	 * Covers both Hardcoded/Shortcode (Legacy) and Gutenberg/FSE rendering paths.
	 * Called at priority 1 of template_redirect — after WP core resolves query vars
	 * but before theme templates run.
	 *
	 * @return bool
	 */
	function wi_is_participant_cache_bypass_request() {
		// Registration pages: any page with a WI webinar attached.
		if ( function_exists( 'webinarignition_post_has_webinar_id' ) ) {
			$webinar_id = webinarignition_post_has_webinar_id();
			if ( ! empty( $webinar_id ) ) {
				return true;
			}
		}

		// Confirmed / TY / live / replay via query string — covers external links
		// where the post itself may not carry the meta (e.g. custom TY pages).
		$bypass_params = array( 'confirmed', 'live', 'webinar', 'lid', 'thankyou', 'replay' );
		foreach ( $bypass_params as $param ) {
			if ( isset( $_GET[ $param ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return true;
			}
		}

		// WI query var already set by an earlier hook (e.g. template_redirect priority 0).
		$wi_page = get_query_var( 'webinarignition_page' );
		if ( ! empty( $wi_page ) ) {
			return true;
		}

		// DOI email bridge: ?doi_token or ?wi_doi used by some ESPs.
		if ( isset( $_GET['doi_token'] ) || isset( $_GET['wi_doi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		return false;
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// 2. Consolidated nocache_headers + LiteSpeed no-cache signal
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_send_participant_nocache_headers' ) ) {
	/**
	 * Emit WP nocache headers and fire the LiteSpeed no-cache action so that
	 * LSCWP and QUIC.cloud also skip caching this response.
	 *
	 * Safe to call multiple times — WP's nocache_headers() is idempotent once
	 * headers are sent, and the action is guarded by has_action().
	 */
	function wi_send_participant_nocache_headers() {
		if ( headers_sent() ) {
			return;
		}

		// Standard WP no-cache (covers Varnish, Nginx, Breeze, W3TC, Proxy layers).
		nocache_headers();

		// LiteSpeed Cache Plugin (LSCWP >= 3.x) — hook-based, no hard dependency.
		if ( has_action( 'litespeed_control_set_nocache' ) ) {
			do_action( 'litespeed_control_set_nocache', 'WebinarIgnition participant page' );
		}
	}
}

if ( ! function_exists( 'wi_participant_cache_bypass_on_template_redirect' ) ) {
	/**
	 * Hook: template_redirect (priority 1).
	 * Central single point that calls both detection and header emission.
	 * Runs before existing WI nocache_headers() calls (which stay as defence-in-depth).
	 */
	function wi_participant_cache_bypass_on_template_redirect() {
		if ( wi_is_participant_cache_bypass_request() ) {
			wi_send_participant_nocache_headers();

			// WP Rocket: DONOTCACHEPAGE is the canonical constant for page-cache bypass.
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}

			// WP Fastest Cache.
			if ( ! defined( 'DONOTMINIFY' ) ) {
				define( 'DONOTMINIFY', true );
			}
		}
	}
	add_action( 'template_redirect', 'wi_participant_cache_bypass_on_template_redirect', 1 );
}

// ─────────────────────────────────────────────────────────────────────────────
// 3. LiteSpeed JS / Defer / Delay excludes (JS optimizer compatibility)
//    Hardcoded + GB/FSE: both load the same WI script handles — one list covers both.
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_litespeed_js_excludes' ) ) {
	/**
	 * Appends WI script handles/substrings to LiteSpeed's JS optimization
	 * exclude lists so that defer/delay/combine never breaks the registration
	 * and live-room flows.
	 *
	 * @param array $excludes Existing excludes passed by LiteSpeed.
	 * @return array
	 */
	function wi_litespeed_js_excludes( $excludes ) {
		if ( ! wi_is_participant_cache_bypass_request() ) {
			return $excludes;
		}

		$wi_excludes = array(
			// Core registration + live room bootstrap.
			'webinarignition_registration_js',
			'webinarignition_webinar_modern_js',
			'webinarignition_frontend_js',
			'webinarignition-frontend-js',
			'webinarignition_countdown_js',
			'webinarignition_after_footer_js',
			// Video.js — must load before WI player init.
			'video-js',
			// Moment.js — required for date/timezone calculation in evergreen.
			'moment',
			// Plugin URL fragment as substring match (covers both free + premium slug).
			'plugins/webinar-ignition/',
			'plugins/webinarignition-premium/',
			// Inline bootstrap objects (registration + live data) printed with the handles above.
			'wiRegistrationCampaigns',
			'webinarData',
			// admin-ajax must never be deferred on participant pages.
			'admin-ajax.php',
		);

		return array_unique( array_merge( $excludes, $wi_excludes ) );
	}
}

add_filter( 'litespeed_optimize_js_excludes', 'wi_litespeed_js_excludes' );
add_filter( 'litespeed_optm_js_defer_exc',    'wi_litespeed_js_excludes' );
// "Delay JS Loading Until User Interaction" (LSCWP) queues every WI script and
// loads them one by one only after the first interaction — that leaves the
// registration button, countdown and live CTAs dead for real participants for
// several seconds. Participant journey outranks JS-delay perf, so exclude WI JS.
add_filter( 'litespeed_optm_js_delay_exc',    'wi_litespeed_js_excludes' );
add_filter( 'litespeed_optm_gm_js_exc',       'wi_litespeed_js_excludes' );

// ─────────────────────────────────────────────────────────────────────────────
// 4. LiteSpeed: exclude WI participant URLs from full-page cache via URI list
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_litespeed_exclude_uri' ) ) {
	/**
	 * Adds the active participant URL to LiteSpeed's URI optimization exclude list.
	 * Belt-and-suspenders alongside the nocache action (section 2).
	 *
	 * @param array $list Existing excluded URIs.
	 * @return array
	 */
	function wi_litespeed_exclude_uri( $list ) {
		if ( ! wi_is_participant_cache_bypass_request() ) {
			return $list;
		}

		$current = isset( $_SERVER['REQUEST_URI'] )
			? sanitize_url( wp_unslash( $_SERVER['REQUEST_URI'] ) )
			: '';

		if ( $current ) {
			$list[] = $current;
		}

		return array_unique( $list );
	}
}
add_filter( 'litespeed_optm_uri_exc', 'wi_litespeed_exclude_uri' );

// ─────────────────────────────────────────────────────────────────────────────
// 5. WP Rocket — exclude WI JS from defer/delay on participant pages
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_rocket_js_excludes' ) ) {
	/**
	 * Appends WI script identifiers to WP Rocket's defer/delay exclude lists.
	 *
	 * @param array $excluded_js Existing list from WP Rocket.
	 * @return array
	 */
	function wi_rocket_js_excludes( $excluded_js ) {
		if ( ! wi_is_participant_cache_bypass_request() ) {
			return $excluded_js;
		}

		$wi_excludes = array(
			'webinarignition_registration_js',
			'webinarignition_webinar_modern_js',
			'webinarignition-frontend-js',
			'webinarignition_after_footer_js',
			'video-js',
			'moment',
			'plugins/webinar-ignition/',
			'plugins/webinarignition-premium/',
		);

		return array_unique( array_merge( $excluded_js, $wi_excludes ) );
	}
}
add_filter( 'rocket_exclude_defer_js',   'wi_rocket_js_excludes' );
add_filter( 'rocket_delay_js_exclusions', 'wi_rocket_js_excludes' );

// ─────────────────────────────────────────────────────────────────────────────
// 6. Autoptimize — exclude WI JS from combination/minification
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_autoptimize_js_excludes' ) ) {
	/**
	 * Excludes WI scripts from Autoptimize combination on participant pages.
	 *
	 * @param string $exclude Existing comma-separated exclude list.
	 * @return string
	 */
	function wi_autoptimize_js_excludes( $exclude ) {
		if ( ! wi_is_participant_cache_bypass_request() ) {
			return $exclude;
		}

		$wi = 'plugins/webinar-ignition/, plugins/webinarignition-premium/, video.js, moment';

		return empty( $exclude ) ? $wi : $exclude . ', ' . $wi;
	}
}
add_filter( 'autoptimize_filter_js_exclude', 'wi_autoptimize_js_excludes' );

// ─────────────────────────────────────────────────────────────────────────────
// 7. Breeze (Cloudways) and SG Optimizer and W3 Total Cache
//    All three respect nocache_headers() + DONOTCACHEPAGE — both set in section 2.
//    No additional hooks needed.
// ─────────────────────────────────────────────────────────────────────────────

// ─────────────────────────────────────────────────────────────────────────────
// 8. Extra cache purge hooks — extends wi-asset-version.php via its action
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_cache_compat_extra_purge' ) ) {
	/**
	 * Called by wi_run_version_change_cache_purge() via wi_version_change_cache_purge.
	 * Covers plugins not listed in wi-asset-version.php:
	 * Breeze, NitroPack, Hummingbird, WP Fastest Cache, Cache Enabler.
	 */
	function wi_cache_compat_extra_purge() {
		// Breeze (Cloudways).
		if ( class_exists( 'Breeze_PurgeCache' ) && is_callable( array( 'Breeze_PurgeCache', 'breeze_cache_flush' ) ) ) {
			Breeze_PurgeCache::breeze_cache_flush();
		}

		// NitroPack.
		if ( function_exists( 'nitropack_sdk_purge_cache' ) ) {
			nitropack_sdk_purge_cache();
		}

		// Hummingbird.
		if ( has_action( 'wphb_clear_page_cache' ) ) {
			do_action( 'wphb_clear_page_cache' );
		}

		// WP Fastest Cache.
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache( true );
		}

		// Cache Enabler.
		if ( has_action( 'cache_enabler_clear_complete_cache' ) ) {
			do_action( 'cache_enabler_clear_complete_cache' );
		}
	}
}
add_action( 'wi_version_change_cache_purge', 'wi_cache_compat_extra_purge' );
