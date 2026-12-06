<?php
/**
 * WebinarIgnition — Cache Compatibility Layer
 *
 * Excludes personalized participant surfaces from full-page caches and JS
 * optimizers (LiteSpeed Cache, WP Rocket, Breeze, W3 Total Cache, WP Fastest
 * Cache, Autoptimize, SG Optimizer, Jetpack Boost, and anything that honors
 * WordPress nocache_headers()).
 *
 * Clean anonymous registration URLs (no journey query, no wi_psn / wi_wcx_*)
 * may be page-cached. Thank-you, live/replay room, lid URLs, Grid prefill
 * queries, and requests with participant cookies stay uncached.
 *
 * Hardcoded (Shortcode / Legacy) and Gutenberg/FSE pages share the same helper
 * — detection uses WI query vars, cookies, and URL signals.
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
	 * Returns true when this request must not be full-page cached.
	 *
	 * Clean anonymous registration (webinar page, no journey/prefill query, no
	 * participant cookies) returns false so Breeze/Varnish may cache it.
	 *
	 * @return bool
	 */
	function wi_is_participant_cache_bypass_request() {
		// Stufe B (2026-10-02): ?wi_ptab makes the page render the tab-bound participant identity
		// (name/e-mail) into the HTML. Never let that HTML enter a shared page cache.
		// FUND 4 (2026-10-02): only a WELL-FORMED handle renders that identity — a plain
		// `?wi_ptab=garbage` is ignored by every reader and must not disable the cache. Same
		// /^[A-Za-z0-9]{10,32}$/ check the read path uses (wi_participant_tab_token_is_well_formed).
		if ( isset( $_GET['wi_ptab'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$wi_ptab_raw = trim( sanitize_text_field( wp_unslash( (string) $_GET['wi_ptab'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$wi_ptab_ok  = function_exists( 'wi_participant_tab_token_is_well_formed' )
				? wi_participant_tab_token_is_well_formed( $wi_ptab_raw )
				: (bool) preg_match( '/^[A-Za-z0-9]{10,32}$/', $wi_ptab_raw );
			if ( $wi_ptab_ok ) {
				return true;
			}
		}
		// TY / live / replay / lid — never share a cache entry with clean REG.
		$bypass_params = array( 'confirmed', 'live', 'webinar', 'lid', 'thankyou', 'replay' );
		foreach ( $bypass_params as $param ) {
			if ( isset( $_GET[ $param ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return true;
			}
		}

		// Clean room URLs carry ?wi_state=live|replay|thankyou and no ?live/?webinar pair
		// (wi-participant-urls.php). Without this the room, the replay and the thank-you page were
		// cacheable whenever `lid` was missing or stripped from the link — measured 04.11.2026 with
		// two clean lead links. Only the three real states count; a made-up value renders nothing
		// special and must not disable the cache.
		if ( ! empty( $_GET['wi_state'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$wi_state_value = sanitize_key( wp_unslash( (string) $_GET['wi_state'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( in_array( $wi_state_value, array( 'live', 'replay', 'thankyou' ), true ) ) {
				return true;
			}
		}

		// Grid / admin prefill queries render PII into HTML (optin-form-generate).
		if ( isset( $_GET['register-now'] ) || isset( $_GET['artest'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		// Addressee-bearing landing URL (registration routing / saved email link). The confirm
		// block renders the recipient's ADDRESS into the HTML and needs nothing but `e`
		// (wi_reg_routing_request_address(): the name is optional) — so `e` alone is the test,
		// exactly like the house's own "address is in the URL" check
		// (wi-frontend-functions.php). `n` alone renders nothing and stays cacheable.
		// The constant/function path must cover this too: response headers alone
		// (wi-reg-routing.php) do not reach caches that decide via DONOTCACHEPAGE /
		// wpfc_exclude_current_page().
		if ( isset( $_GET['e'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		// Stripe post-payment return renders the participant's pre-payment data into the form
		// (data-wi-prefill). Never let that HTML enter a shared page cache — the one-time
		// prefill_token alone would leak the matching participant's name/phone/consent.
		if ( isset( $_GET['payment'] ) || isset( $_GET['sremail'] ) || isset( $_GET['prefill_token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		// Returning participant: session cookies also prefill name/email server-side.
		// Without bypass, that HTML could enter the shared guest page cache (PII leak).
		if ( isset( $_COOKIE['wi_psn'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			return true;
		}
		if ( ! empty( $_COOKIE ) && is_array( $_COOKIE ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			foreach ( array_keys( $_COOKIE ) as $cookie_name ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				if ( 0 === strpos( (string) $cookie_name, 'wi_wcx_' ) ) {
					return true;
				}
			}
		}

		// WI query var already set by an earlier hook (e.g. template_redirect priority 0).
		// $GLOBALS['wp_query'] only exists after plugins_loaded. get_query_var() has no guard of
		// its own (unlike is_singular() below), so calling it earlier is a fatal on every page,
		// frontend and wp-admin alike. The option filters at the bottom of this file are read by
		// whoever asks for them — an optimizer booting on plugins_loaded can land exactly there.
		// Missing query = no WI query var yet, so fall through instead of bailing out.
		if ( isset( $GLOBALS['wp_query'] ) ) {
			$wi_page = get_query_var( 'webinarignition_page' );
			if ( ! empty( $wi_page ) ) {
				return true;
			}
		}

		// DOI email bridge: ?doi_token or ?wi_doi used by some ESPs.
		if ( isset( $_GET['doi_token'] ) || isset( $_GET['wi_doi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		// Host preview / console must not populate the public page cache.
		// #A2134: the console has its own address now (/wi-console/<id>/) — checking ?console alone
		// let the pretty URL be cached, so hosts saw stale leads and a stale console.
		if ( isset( $_GET['preview'] ) || ( function_exists( 'wi_console_is_request' ) ? wi_console_is_request() : isset( $_GET['console'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		// Dedicated custom TY pages (e.g. /thank-you) without ?lid in the URL.
		if ( is_singular( 'page' ) && function_exists( 'wi_lookup_campaign_id_for_custom_thankyou_page' ) ) {
			$ty_post_id = (int) get_queried_object_id();
			if ( $ty_post_id > 0 && (int) wi_lookup_campaign_id_for_custom_thankyou_page( $ty_post_id ) > 0 ) {
				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'wi_needs_participant_js_protection' ) ) {
	/**
	 * True on every participant-facing WI surface, cacheable or not.
	 *
	 * Page caching and JS optimizing are two different things and must not share a
	 * condition. Until 2026-07-31 the JS exclusion filters below reused
	 * wi_is_participant_cache_bypass_request(), so a CLEAN anonymous registration
	 * page — the one surface we deliberately allow to be page-cached — received no
	 * JS exclusions at all. An optimizer was then free to delay, defer or combine
	 * registration-page.js on exactly the page whose only job is a working submit
	 * button. Measured the same day: a script that never runs leaves the button
	 * visible, the console silent and the click without any network request.
	 *
	 * @return bool
	 */
	function wi_needs_participant_js_protection() {
		if ( wi_is_participant_cache_bypass_request() ) {
			return true;
		}
		if ( defined( 'WI_ASSET_NEEDED' ) && WI_ASSET_NEEDED ) {
			return true;
		}
		// Same guard as above: this reads the query var directly, not through the helper.
		if ( isset( $GLOBALS['wp_query'] ) && '' !== (string) get_query_var( 'webinarignition_page' ) ) {
			return true;
		}
		if ( function_exists( 'wi_is_wi_page' ) && wi_is_wi_page() ) {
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

		// Native LiteSpeed / OpenLiteSpeed page cache (may run without LSCWP).
		// Without this, LS can still emit X-LiteSpeed-Cache-Control: public and serve
		// a previously cached room HTML for a different lid on the first wrong hit.
		header( 'X-LiteSpeed-Cache-Control: no-cache', true );
		header( 'Cache-Control: no-cache, no-store, must-revalidate, max-age=0, private', true );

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

			// WP Fastest Cache only checks DONOTCACHEPAGE for 403/503/Divi-AJAX
			// responses (see its inc/cache.php callback()), so a normal 200
			// participant page can still reach its disk cache write path. Its
			// documented public API for "never cache this request" is this
			// function call, used the same way by WooCommerce and other plugins.
			if ( function_exists( 'wpfc_exclude_current_page' ) ) {
				wpfc_exclude_current_page();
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
		if ( ! wi_needs_participant_js_protection() ) {
			return $excludes;
		}

		$wi_excludes = array(
			// Core registration + live room bootstrap.
			'webinarignition_registration_js',
			'webinarignition_webinar_modern_js',
			'webinarignition_frontend_js',
			'webinarignition-frontend-js',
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
		if ( ! wi_needs_participant_js_protection() ) {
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
		if ( ! wi_needs_participant_js_protection() ) {
			return $exclude;
		}

		$wi = 'plugins/webinar-ignition/, plugins/webinarignition-premium/, video.js, moment';

		return empty( $exclude ) ? $wi : $exclude . ', ' . $wi;
	}
}
add_filter( 'autoptimize_filter_js_exclude', 'wi_autoptimize_js_excludes' );

// ─────────────────────────────────────────────────────────────────────────────
// 7. Jetpack Boost — exclude WI JS from "Defer non-essential JavaScript"
//    (render-blocking-js). Boost moves every non-excluded <script> tag out of
//    its original position to just before the closing tag of its own output
//    chunk. Measured 2026-07-31 on WordPress.com Atomic staging with every
//    Boost module active: the registration submit button (#optinBTN, bound via
//    a delegated jQuery handler in registration-page.js) did not respond to
//    the participant's first real click — zero network request fired — while
//    a script-triggered click on the same loaded page worked immediately.
//    Second and third real clicks were inconsistent. Boost ships an official
//    exclusion filter for exactly this (see class-render-blocking-js.php,
//    `jetpack_boost_render_blocking_js_exclude_handles`), the same mechanism
//    already used for `wp-emoji-settings` in Boost core. Excluding WI's
//    participant script handles here keeps their original render order and
//    removes this failure mode without touching any other Boost feature
//    (critical CSS, image CDN, minify, etc. all stay on).
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_jetpack_boost_js_exclude_handles' ) ) {
	/**
	 * Excludes WI participant script handles from Jetpack Boost's
	 * render-blocking-js (Defer non-essential JavaScript) reordering.
	 *
	 * @param array $handles Existing excluded script handles.
	 * @return array
	 */
	function wi_jetpack_boost_js_exclude_handles( $handles ) {
		if ( ! wi_needs_participant_js_protection() ) {
			return $handles;
		}

		return array_values( array_unique( array_merge( $handles, wi_participant_js_handles() ) ) );
	}
}
add_filter( 'jetpack_boost_render_blocking_js_exclude_handles', 'wi_jetpack_boost_js_exclude_handles' );

if ( ! function_exists( 'wi_participant_js_handles' ) ) {
	/**
	 * WI participant script handles that must keep their registered order.
	 *
	 * Shared by the Boost defer and Boost concatenate exclusions below.
	 *
	 * = union of two sources =
	 * 1. A fixed floor of today's known participant handles — reliable on the
	 *    EARLY Boost minify-option path, which reads get_option() before
	 *    wp_enqueue_scripts and therefore sees an empty registry.
	 * 2. Every WI-namespaced handle (webinarignition* / wi_* / wi-*) currently in
	 *    the registry — so a newly registered WI handle is picked up on the DEFER
	 *    path (which runs during script printing, registry populated) without ever
	 *    touching this list again. The previous hand list said 'video-js' while the
	 *    real handle is 'webinarignition_video_js' — that one mismatch silently
	 *    killed the CTA video player on a customer registration page (Measured
	 *    2026-08-14 on Campfire).
	 *
	 * = minus defer-safe exceptions =
	 * Handles that leave the protected set on purpose (P236 slimming). Removing
	 * a handle here drops data-no-defer from its <script> tag
	 * (class-frontend-scripts.php add_data_jetpack_boost_tag) and lets
	 * Boost/LiteSpeed defer it. Deferring moves a script to after DOM parse but
	 * BEFORE DOMContentLoaded, so only scripts that no parse-time code
	 * references may qualify. Verified by static analysis on 2026-08-14 +
	 * participant smoke:
	 *   - webinarignition_intlTelInput_js: v29 build (2026-09-07) only *defines*
	 *     window.intlTelInput when it executes; frontend.js calls it from a
	 *     DOMContentLoaded handler, and deferred scripts run before DOMContentLoaded,
	 *     so deferring stays order-safe. (0.9.13 used a window.load jQuery init.)
	 *   - webinarignition_polling_js / webinarignition_updater_js: jQuery plugins
	 *     (.PeriodicalUpdater / .Updater) never invoked anywhere in the plugin —
	 *     the live room uses the Node relay + fetch polling instead.
	 *   - wi-funnel-events: analytics beacon that boots on DOMContentLoaded.
	 * LiteSpeed/Rocket/Autoptimize keep their own substring excludes
	 * (plugins/webinarignition-premium/) so those hosts still load every WI
	 * script immediately — a conservative choice, since LiteSpeed's JS *delay*
	 * module would otherwise race intlTelInput against frontend.js's load hook.
	 *
	 * @return array
	 */
	function wi_participant_js_handles() {
		// Fixed floor (early minify path + core handles). New WI handles do NOT need
		// to be added here — the registry scan below picks them up on the defer path.
		$floor = array(
			'jquery',
			'jquery-core',
			'jquery-migrate',
			'moment',
			'webinarignition_luxon_js',
			'wi_evergreen_dates_js',
			'webinarignition_registration_js',
			'webinarignition_webinar_modern_js',
			'webinarignition_frontend_js',
			'webinarignition_after_footer_js',
			'webinarignition_before_footer_js',
			'webinarignition_cookie_js',
			'webinarignition_js_utils',
			'webinarignition_webinar_data_after_js',
			'webinarignition_intlTelInput_js',
			'webinarignition_polling_js',
			'wi_registrant_tz_js',
			'wi_event_countdown_js',
			'webinarignition_webinar_shared_js',
			'webinarignition_updater_js',
			'webinarignition_webinar_cta_js',
			'webinarignition_webinar_cta_live_frontend_js',
			'webinarignition_backup_js',
			'webinarignition-frontend',
			'webinarignition-frontend-js',
			'webinarignition-auto-register',
			'webinarignition_video_js',
		);

		$from_registry = array();
		if ( function_exists( 'wp_scripts' ) ) {
			$wp_scripts = wp_scripts();
			if ( $wp_scripts instanceof WP_Scripts && ! empty( $wp_scripts->registered ) ) {
				foreach ( array_keys( $wp_scripts->registered ) as $handle ) {
					$handle = (string) $handle;
					if ( 0 === strpos( $handle, 'webinarignition' ) || 0 === strpos( $handle, 'wi_' ) || 0 === strpos( $handle, 'wi-' ) ) {
						$from_registry[] = $handle;
					}
				}
			}
		}

		$defer_safe = array(
			'webinarignition_intlTelInput_js',
			'webinarignition_polling_js',
			'webinarignition_updater_js',
			'wi-funnel-events',
		);

		return array_values( array_diff( array_unique( array_merge( $floor, $from_registry ) ), $defer_safe ) );
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// 7b. Jetpack Boost — the same protection for WI's inline data blocks
//     Boost's exclusion above runs on `script_loader_tag`, so it only reaches
//     the <script src> tag (plus its before/after inline parts). The separate
//     block that wp_localize_script() prints — `<script id="…-js-extra">var
//     webinarData = {…}</script>` — never passes that filter, so Boost moves it
//     to just before </body>, behind the file that reads it.
//     Measured 2026-08-13 on a customer thank-you page (Boost 4.x, all modules
//     on): after-footer.js and its `-js-before` block carried
//     data-jetpack-boost="ignore" and stayed in place, `…-js-extra` did not and
//     was moved 3 KB down. after-footer.js reads webinarData at the top of its
//     third IIFE, so the participant got `ReferenceError: webinarData is not
//     defined` and every later block in that file — thank-you countdown, live
//     join reveal, status polling — never ran. Same page with Boost off: order
//     correct, countdown running.
//     Boost skips any script carrying its ignore attribute, so WI marks its own
//     inline blocks with it. The attribute is inert for every other visitor.
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_jetpack_boost_ignore_inline_attributes' ) ) {
	/**
	 * Marks WI inline script blocks so Jetpack Boost leaves them where WP put them.
	 *
	 * @param array $attributes Attributes for the inline <script> tag.
	 * @return array
	 */
	function wi_jetpack_boost_ignore_inline_attributes( $attributes ) {
		if ( ! defined( 'JETPACK_BOOST_VERSION' ) || ! wi_needs_participant_js_protection() ) {
			return $attributes;
		}

		$id = isset( $attributes['id'] ) ? (string) $attributes['id'] : '';
		if ( '' === $id ) {
			return $attributes;
		}

		// WI handles only: webinarignition_*, webinarignition-*, wi_*, wi-*.
		if ( 0 !== strpos( $id, 'webinarignition' ) && 0 !== strpos( $id, 'wi_' ) && 0 !== strpos( $id, 'wi-' ) ) {
			return $attributes;
		}

		$ignore_attribute = apply_filters( 'jetpack_boost_render_blocking_js_ignore_attribute', 'data-jetpack-boost' );
		if ( ! is_string( $ignore_attribute ) || '' === $ignore_attribute ) {
			return $attributes;
		}

		$attributes[ $ignore_attribute ] = 'ignore';

		return $attributes;
	}
}
add_filter( 'wp_inline_script_attributes', 'wi_jetpack_boost_ignore_inline_attributes' );

// ─────────────────────────────────────────────────────────────────────────────
// 7b-2. The same protection on WordPress below 6.4, where 7b cannot reach
//     The plugin header promises `Requires at least: 6.1`. On 6.1, 6.2 and 6.3
//     WP_Scripts does not route WI's inline data through the filter 7b hangs on,
//     so on those versions webinarData stayed unmarked and Boost moved it behind
//     the file that reads it — thank-you countdown, live join and status polling
//     all dead. Read in the official wordpress-develop branches 2026-08-13:
//
//       WP    `-js-extra` (wp_localize_script)   `-js-before` (wp_add_inline_script)
//       6.1   printf(), no filter                printf(), no filter
//       6.2   printf(), no filter                printf(), no filter
//       6.3   printf(), no filter                wp_get_inline_script_tag() → 7b works
//       6.4   wp_print_inline_script_tag() → 7b works
//
//     So on 6.1–6.3 WI prints the block itself through wp_get_inline_script_tag()
//     (core since 5.7, and it has applied `wp_inline_script_attributes` since
//     5.7) — that is the one path which carries the attribute on every version
//     the plugin supports. Data and `before` are emitted together in a single
//     block so their order stays exactly as WordPress would have printed it:
//     localized data first, then the before snippets, then the file.
//     From 6.4 up this does nothing at all — core reaches 7b on its own.
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_boost_legacy_inline_is_wi_handle' ) ) {
	/**
	 * Same handle rule as wi_jetpack_boost_ignore_inline_attributes() in 7b —
	 * kept in one place so the two never drift apart.
	 *
	 * @param string $handle Script handle.
	 * @return bool
	 */
	function wi_boost_legacy_inline_is_wi_handle( $handle ) {
		$handle = (string) $handle;

		return 0 === strpos( $handle, 'webinarignition' ) || 0 === strpos( $handle, 'wi_' ) || 0 === strpos( $handle, 'wi-' );
	}
}

if ( ! function_exists( 'wi_boost_legacy_inline_applies' ) ) {
	/**
	 * Only where the gap actually exists: Boost active, a WI participant surface,
	 * and a WordPress older than 6.4.
	 *
	 * @return bool
	 */
	function wi_boost_legacy_inline_applies() {
		if ( ! defined( 'JETPACK_BOOST_VERSION' ) ) {
			return false;
		}

		if ( version_compare( get_bloginfo( 'version' ), '6.4', '>=' ) ) {
			return false;
		}

		return wi_needs_participant_js_protection();
	}
}

if ( ! function_exists( 'wi_boost_legacy_inline_take_over' ) ) {
	/**
	 * Takes WI's inline blocks out of WP_Scripts so WI can print them itself.
	 *
	 * Only handles with a real `src` are taken over — those are the ones whose
	 * `script_loader_tag` is guaranteed to run, so nothing can be swallowed.
	 *
	 * @param array $to_do Handles WP is about to print.
	 * @return array Unchanged.
	 */
	function wi_boost_legacy_inline_take_over( $to_do ) {
		if ( ! is_array( $to_do ) || empty( $to_do ) || ! wi_boost_legacy_inline_applies() ) {
			return $to_do;
		}

		$scripts = wp_scripts();

		foreach ( $to_do as $handle ) {
			if ( ! wi_boost_legacy_inline_is_wi_handle( $handle ) ) {
				continue;
			}

			if ( empty( $scripts->registered[ $handle ] ) || empty( $scripts->registered[ $handle ]->src ) ) {
				continue;
			}

			$data   = $scripts->get_data( $handle, 'data' );
			$before = $scripts->get_data( $handle, 'before' );

			$parts = array();
			if ( is_string( $data ) && '' !== trim( $data ) ) {
				$parts[] = $data;
			}
			if ( is_array( $before ) ) {
				foreach ( $before as $snippet ) {
					if ( is_string( $snippet ) && '' !== trim( $snippet ) ) {
						$parts[] = $snippet;
					}
				}
			}

			if ( empty( $parts ) ) {
				continue;
			}

			$GLOBALS['wi_boost_legacy_inline'][ $handle ] = implode( "\n", $parts );

			$scripts->add_data( $handle, 'data', '' );
			$scripts->add_data( $handle, 'before', array() );
		}

		return $to_do;
	}
}
add_filter( 'print_scripts_array', 'wi_boost_legacy_inline_take_over' );

if ( ! function_exists( 'wi_boost_legacy_inline_print' ) ) {
	/**
	 * Prints the taken-over block right in front of the file that reads it,
	 * through the one core helper that carries the ignore attribute on 6.1+.
	 *
	 * @param string $tag    The `<script src>` tag.
	 * @param string $handle Script handle.
	 * @return string
	 */
	function wi_boost_legacy_inline_print( $tag, $handle ) {
		if ( empty( $GLOBALS['wi_boost_legacy_inline'][ $handle ] ) ) {
			return $tag;
		}

		$js = $GLOBALS['wi_boost_legacy_inline'][ $handle ];
		unset( $GLOBALS['wi_boost_legacy_inline'][ $handle ] );

		return wp_get_inline_script_tag( $js, array( 'id' => $handle . '-js-before' ) ) . $tag;
	}
}
add_filter( 'script_loader_tag', 'wi_boost_legacy_inline_print', 10, 2 );

if ( ! function_exists( 'wi_boost_legacy_inline_concat_gate' ) ) {
	/**
	 * Keeps WI handles out of Boost's bundles for as long as 7b-2 holds their inline data.
	 *
	 * 7b-2 hands the block back only through `script_loader_tag` — and Boost applies that filter
	 * solely when a bundle contains exactly one handle (class-concatenate-js.php). Boost has its
	 * own brake against bundling a script that carries inline content, but that brake reads
	 * `before`, which 7b-2 has already emptied by then: `print_scripts_array` runs inside
	 * all_deps(), ahead of Boost's do_items() loop. So WI removes the very signal Boost would
	 * have stopped on. A WI handle in a multi-handle bundle then never sees `script_loader_tag`
	 * and its data is never printed at all.
	 *
	 * Which handles this actually reaches — counted 2026-08-14, not assumed. 7c already feeds the
	 * 30 handles of wi_participant_js_handles() into Boost's own exclude list, and Boost compares
	 * that list against the handle before it ever bundles, so those are safe either way. But 7b-2
	 * takes over by PREFIX (webinarignition / wi_ / wi-), which matches 52 handles. The gap is the
	 * 22 that no list covers. Three of them carry an inline block AND a real src, so the take-over
	 * grabs them and nothing hands them back:
	 *   - wi-hms-live                          100ms room config, explicitly 'before'
	 *   - webinarignition_stripe_js            Stripe.setPublishableKey() — paid webinars
	 *   - webinarignition_auto_video_inline_js evergreen auto-video config
	 * Not webinarignition_registration_js: that one IS on 7c's list. Anyone widening this later
	 * should fix the prefix/list mismatch, not add names to a hand-maintained list — that drift is
	 * what created the gap (see the #A2141 note in wi_participant_js_handles()).
	 *
	 * This does NOT undo #A2142. It bites only where wi_boost_legacy_inline_applies() is true —
	 * Boost active AND WordPress below 6.4 AND a participant surface. Everywhere else WI scripts
	 * keep being concatenated exactly as they have since #A2142.
	 *
	 * @param bool   $do_concat Whether the optimizer may concatenate this handle.
	 * @param string $handle    Script handle.
	 * @return bool
	 */
	function wi_boost_legacy_inline_concat_gate( $do_concat, $handle = '' ) {
		if ( wi_boost_legacy_inline_applies() && wi_boost_legacy_inline_is_wi_handle( $handle ) ) {
			return false;
		}

		return $do_concat;
	}
}
add_filter( 'js_do_concat', 'wi_boost_legacy_inline_concat_gate', 10, 2 );

if ( ! function_exists( 'wi_boost_legacy_inline_print_leftovers' ) ) {
	/**
	 * Safety net: print whatever 7b-2 took over and never got to hand back.
	 *
	 * The gate above keeps Boost from swallowing the tag, but a different optimizer may bypass
	 * `script_loader_tag` altogether. Without this the data would be gone without a trace.
	 * Printing it here gives up the original order — the block no longer sits in front of the
	 * file that reads it. That is deliberate: data late beats data lost, and this is the
	 * exception, not the normal path. Runs after _wp_footer_scripts() printed the footer queue.
	 */
	function wi_boost_legacy_inline_print_leftovers() {
		if ( empty( $GLOBALS['wi_boost_legacy_inline'] ) || ! is_array( $GLOBALS['wi_boost_legacy_inline'] ) ) {
			return;
		}

		$leftovers = $GLOBALS['wi_boost_legacy_inline'];
		unset( $GLOBALS['wi_boost_legacy_inline'] );

		foreach ( $leftovers as $handle => $js ) {
			if ( ! is_string( $js ) || '' === trim( $js ) ) {
				continue;
			}

			echo wp_get_inline_script_tag( $js, array( 'id' => $handle . '-js-before' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
}
add_action( 'wp_print_footer_scripts', 'wi_boost_legacy_inline_print_leftovers', PHP_INT_MAX );

// ─────────────────────────────────────────────────────────────────────────────
// 7c. Jetpack Boost — keep WI scripts out of the concatenated JS bundles
//     Boost's "Concatenate JS" writes its bundles as <script type="module">,
//     which the browser defers: the bundle runs after every classic <script> on
//     the page. Measured on the same thank-you page (2026-08-13): cookie.js had
//     been merged into a module bundle while after-footer.js stayed a classic
//     tag, so after-footer.js ran first and died on `$.cookie is not a
//     function`. Boost reads its exclusion list through get_option(), so the
//     handles can be supplied in code — the host does not have to type them
//     into the Boost settings, and a host who has already typed their own keeps
//     them (this merges, never replaces).
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_jetpack_boost_minify_js_excludes' ) ) {
	/**
	 * Adds WI participant handles to Jetpack Boost's JS concatenate exclusions.
	 *
	 * @param mixed $excludes Stored (or default) exclude list.
	 * @return array
	 */
	function wi_jetpack_boost_minify_js_excludes( $excludes ) {
		if ( ! wi_needs_participant_js_protection() ) {
			return $excludes;
		}

		if ( ! is_array( $excludes ) ) {
			$excludes = array();
		}

		return array_values( array_unique( array_merge( $excludes, wi_participant_js_handles() ) ) );
	}
}
add_filter( 'option_jetpack_boost_ds_minify_js_excludes', 'wi_jetpack_boost_minify_js_excludes' );
add_filter( 'default_option_jetpack_boost_ds_minify_js_excludes', 'wi_jetpack_boost_minify_js_excludes' );

// ─────────────────────────────────────────────────────────────────────────────
// 8. Breeze (Cloudways) and SG Optimizer and W3 Total Cache
//    All three respect nocache_headers() + DONOTCACHEPAGE — both set in section 2.
//    No additional hooks needed.
// ─────────────────────────────────────────────────────────────────────────────

// ─────────────────────────────────────────────────────────────────────────────
// 9. Extra cache purge hooks — extends wi-asset-version.php via its action
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_grid_shortcode_page_ids' ) ) {
	/**
	 * Pages that show a webinar grid, so a saved campaign can purge them.
	 *
	 * Two sources: the overview page the plugin creates itself (`wi_grid_page_id`) and every
	 * page whose content or builder data carries the `[wi_grid]` shortcode. The second list is
	 * kept as a small index, written when a page is saved.
	 *
	 * Without this, a grid page kept its cached cards for the whole TTL after a date change:
	 * wi_fresh_bump() purged registration and thank-you URLs only (measured 2026-12-05, the
	 * grid page was not in wi_campaign_public_urls()).
	 *
	 * @return int[] Post ids, unique, without 0.
	 */
	function wi_grid_shortcode_page_ids() {
		$ids = array();

		$grid_page = (int) get_option( 'wi_grid_page_id', 0 );
		if ( $grid_page > 0 ) {
			$ids[] = $grid_page;
		}

		$indexed = get_option( 'wi_grid_shortcode_pages', array() );
		if ( is_array( $indexed ) ) {
			foreach ( $indexed as $post_id ) {
				$ids[] = absint( $post_id );
			}
		}

		return array_values( array_unique( array_filter( $ids ) ) );
	}
}

if ( ! function_exists( 'wi_grid_shortcode_meta_keys' ) ) {
	/**
	 * Builder fields that may hold the grid shortcode instead of the post content.
	 *
	 * Elementor, Oxygen, Bricks and Beaver keep the page in post meta; a grid placed there is
	 * invisible to a search of post_content alone.
	 *
	 * @return string[]
	 */
	function wi_grid_shortcode_meta_keys() {
		/**
		 * Meta keys scanned for the grid shortcode.
		 *
		 * @param string[] $keys Default builder keys.
		 */
		return (array) apply_filters(
			'wi_grid_shortcode_meta_keys',
			array(
				'_elementor_data',
				'ct_builder_shortcodes',
				'ct_builder_json',
				'_bricks_page_content_2',
				'_fl_builder_data',
				'_fl_builder_data_settings',
			)
		);
	}
}

if ( ! function_exists( 'wi_grid_index_page' ) ) {
	/**
	 * Does this page show a grid? Content first, then the builder fields.
	 *
	 * @param int     $post_id Post id.
	 * @param WP_Post $post    Post object.
	 * @return bool
	 */
	function wi_grid_index_page( $post_id, $post = null ) {
		if ( ! is_object( $post ) ) {
			$post = get_post( $post_id );
		}
		if ( ! is_object( $post ) || 'page' !== $post->post_type ) {
			return false;
		}
		if ( false !== strpos( (string) $post->post_content, 'wi_grid' ) ) {
			return true;
		}
		foreach ( wi_grid_shortcode_meta_keys() as $key ) {
			$value = get_post_meta( $post_id, $key, true );
			if ( is_string( $value ) && false !== strpos( $value, 'wi_grid' ) ) {
				return true;
			}
			if ( is_array( $value ) ) {
				$encoded = (string) wp_json_encode( $value );
				if ( false !== strpos( $encoded, 'wi_grid' ) ) {
					return true;
				}
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_grid_index_on_save' ) ) {
	/**
	 * Keep the grid-page index current when a page is saved.
	 *
	 * @param int     $post_id Post id.
	 * @param WP_Post $post    Post object.
	 * @return void
	 */
	function wi_grid_index_on_save( $post_id, $post = null ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! is_object( $post ) ) {
			$post = get_post( $post_id );
		}
		if ( ! is_object( $post ) || 'page' !== $post->post_type ) {
			return;
		}
		if ( 'publish' !== $post->post_status && 'private' !== $post->post_status ) {
			return;
		}

		$index = get_option( 'wi_grid_shortcode_pages', array() );
		$index = is_array( $index ) ? array_values( array_filter( array_map( 'absint', $index ) ) ) : array();
		$has   = in_array( (int) $post_id, $index, true );

		if ( wi_grid_index_page( $post_id, $post ) ) {
			if ( ! $has ) {
				$index[] = (int) $post_id;
				update_option( 'wi_grid_shortcode_pages', array_values( array_unique( $index ) ), false );
			}
			return;
		}

		if ( $has ) {
			$index = array_values( array_diff( $index, array( (int) $post_id ) ) );
			update_option( 'wi_grid_shortcode_pages', $index, false );
		}
	}
}
add_action( 'save_post', 'wi_grid_index_on_save', 20, 2 );

if ( ! function_exists( 'wi_grid_index_on_delete' ) ) {
	/**
	 * A deleted page leaves the index.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	function wi_grid_index_on_delete( $post_id ) {
		$index = get_option( 'wi_grid_shortcode_pages', array() );
		if ( ! is_array( $index ) || empty( $index ) ) {
			return;
		}
		$index = array_values( array_filter( array_map( 'absint', $index ) ) );
		if ( in_array( (int) $post_id, $index, true ) ) {
			update_option( 'wi_grid_shortcode_pages', array_values( array_diff( $index, array( (int) $post_id ) ) ), false );
		}
	}
}
add_action( 'delete_post', 'wi_grid_index_on_delete', 20, 1 );

if ( ! function_exists( 'wi_campaign_public_urls' ) ) {
	/**
	 * The public URLs a campaign's participants open, for a per-URL cache purge.
	 *
	 * Only pages this campaign really owns: the registration page (permalink plus the
	 * linked layout pages) and the thank-you page. External thank-you redirects are
	 * somebody else's site and are never touched.
	 *
	 * @param object|int $campaign Campaign object, or its id.
	 * @return string[] Absolute URLs, unique, in the order they were found.
	 */
	function wi_campaign_public_urls( $campaign ) {
		if ( ! is_object( $campaign ) ) {
			if ( ! class_exists( 'WebinarignitionManager' ) ) {
				return array();
			}
			$campaign = WebinarignitionManager::webinarignition_get_webinar_data( absint( $campaign ) );
		}
		if ( ! is_object( $campaign ) ) {
			return array();
		}

		$urls = array();

		if ( ! empty( $campaign->webinar_permalink ) ) {
			$urls[] = (string) $campaign->webinar_permalink;
		}

		$page_ids = array();
		if ( ! empty( $campaign->default_registration_page ) ) {
			$page_ids[] = absint( $campaign->default_registration_page );
		}
		if ( ! empty( $campaign->custom_registration_page ) ) {
			foreach ( (array) $campaign->custom_registration_page as $page_id ) {
				$page_ids[] = absint( $page_id );
			}
		}
		if ( ! empty( $campaign->custom_registration_pages ) ) {
			$slots = $campaign->custom_registration_pages;
			if ( is_object( $slots ) ) {
				$slots = get_object_vars( $slots );
			}
			foreach ( (array) $slots as $slot ) {
				if ( is_object( $slot ) && ! empty( $slot->page_id ) ) {
					$page_ids[] = absint( $slot->page_id );
				} elseif ( is_array( $slot ) && ! empty( $slot['page_id'] ) ) {
					$page_ids[] = absint( $slot['page_id'] );
				}
			}
		}
		if ( ! empty( $campaign->custom_thankyou_page ) ) {
			$page_ids[] = absint( $campaign->custom_thankyou_page );
		}

		foreach ( array_unique( array_filter( $page_ids ) ) as $page_id ) {
			$permalink = get_permalink( $page_id );
			if ( is_string( $permalink ) && '' !== $permalink ) {
				$urls[] = $permalink;
			}
		}

		// Grid pages: a card shows this campaign's date, time, state and button, so the grid page
		// belongs to this campaign's purge set. Without it the card stayed as cached (measured
		// 2026-12-05: the grid page was nowhere in this list).
		if ( function_exists( 'wi_grid_shortcode_page_ids' ) ) {
			foreach ( wi_grid_shortcode_page_ids() as $grid_id ) {
				$permalink = get_permalink( $grid_id );
				if ( is_string( $permalink ) && '' !== $permalink ) {
					$urls[] = $permalink;
				}
			}
		}

		return array_values( array_unique( array_filter( $urls ) ) );
	}
}

if ( ! function_exists( 'wi_purge_campaign_page_cache' ) ) {
	/**
	 * Drop the page cache of one campaign's participant pages.
	 *
	 * Measured on staging 2026-11-07 (campaign 99571): the term was written to the database
	 * and an anonymous visitor still received the old HTML, because nothing in the write path
	 * ever purged the page cache. The version-change purge (wi_cache_compat_extra_purge())
	 * was the only purge in the plugin, so a saved campaign could stay invisible for the
	 * whole cache TTL.
	 *
	 * ONE CALLER: wi_fresh_bump() in inc/wi-page-freshness.php. That function already runs on
	 * every campaign write (`webinar_saved` and `updated_option`), moves the generation of our
	 * own page copy and then calls this purge. A second hook here purged every save twice
	 * (measured in review 2026-11-08), so there is none.
	 *
	 * The page-cache matrix itself also lives there (wi_fresh_purge_urls(): Breeze disk +
	 * Varnish, LiteSpeed, WP Rocket, purge_post_cache) and is DELEGATED here, so a fix there
	 * is a fix everywhere instead of two lists that drift. Only what that list does not cover
	 * is added below.
	 *
	 * @param int|object $campaign Campaign id or data object.
	 * @return bool True when at least one purge ran.
	 */
	function wi_purge_campaign_page_cache( $campaign ) {
		$urls = wi_campaign_public_urls( $campaign );
		if ( empty( $urls ) ) {
			return false;
		}

		$purged = function_exists( 'wi_fresh_purge_urls' ) ? (bool) wi_fresh_purge_urls( $urls ) : false;

		// SG Optimizer (SiteGround): one URL at a time, and not part of the shared list yet.
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			foreach ( $urls as $url ) {
				sg_cachepress_purge_cache( $url );
			}
			$purged = true;
		}

		// Last resort for caches that only know one purge switch (WP Fastest Cache,
		// WP-Optimize, NitroPack, Hummingbird, Cache Enabler, …): everything goes.
		if ( ! $purged && function_exists( 'wi_cache_compat_extra_purge' ) ) {
			wi_cache_compat_extra_purge();
			$purged = true;
		}

		/**
		 * Fires after the page cache of a campaign was purged.
		 *
		 * @param int|object $campaign Campaign id or object.
		 * @param string[]   $urls     Purged URLs.
		 */
		do_action( 'wi_campaign_page_cache_purged', $campaign, $urls );

		return $purged;
	}
}

if ( ! function_exists( 'wi_cache_compat_extra_purge' ) ) {
	/**
	 * Called by wi_run_version_change_cache_purge() via wi_version_change_cache_purge.
	 * Covers plugins not listed in wi-asset-version.php:
	 * Breeze, NitroPack, Hummingbird, WP Fastest Cache, Cache Enabler.
	 */
	function wi_cache_compat_extra_purge() {
		// Breeze (Cloudways). The third argument must be true: with Breeze's default
		// ( $purge_all_html_folder = false ) the call deletes only the object cache and leaves
		// wp-content/cache/breeze/ on disk, so an anonymous visitor keeps the stale HTML for the
		// whole TTL (measured 2026-10-05 on staging, TTL 1440 min: page written in the DB, anonymous
		// URL still served the old markup after this purge; only breeze_cache_flush( true, true, true )
		// — the same call Breeze's own "purge all" and `wp breeze purge --all` use — cleared it).
		if ( class_exists( 'Breeze_PurgeCache' ) && is_callable( array( 'Breeze_PurgeCache', 'breeze_cache_flush' ) ) ) {
			Breeze_PurgeCache::breeze_cache_flush( true, true, true );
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

		// WP-Optimize (Tobias 2026-10-15): fehlte hier — gemessen auf Michael
		// (lebedeinenlebenstraum.com, einziger Cache-Plugin = wp-optimize, Header
		// "wpo-cache-status: cached"). Ohne diesen Zweig blieb nach einem Schreibvorgang die
		// gecachte alte Seite stehen -> "Gespeichert, aber fuer den Host unsichtbar".
		// get_page_cache()->purge() ist die offizielle API; wpo_cache_flush() als Rueckfall.
		if ( class_exists( 'WP_Optimize' ) ) {
			if ( function_exists( 'wpo_cache_flush' ) ) {
				wpo_cache_flush();
			}
			if ( is_callable( array( WP_Optimize(), 'get_page_cache' ) ) ) {
				$wi_wpo_pc = WP_Optimize()->get_page_cache();
				if ( $wi_wpo_pc && is_callable( array( $wi_wpo_pc, 'purge' ) ) ) {
					$wi_wpo_pc->purge();
				}
			}
		}

		// Cache Enabler. Its full purge walks every cached URL through url_to_postid(),
		// which dereferences $wp_rewrite. That global only exists from 'init' on, so a purge
		// triggered earlier (plugins_loaded) fatals the whole site — measured 2026-09-10 on
		// befreiedeinpotential.com. Guard the precondition, not the symptom.
		if (
			has_action( 'cache_enabler_clear_complete_cache' )
			&& did_action( 'init' )
			&& isset( $GLOBALS['wp_rewrite'] )
			&& is_object( $GLOBALS['wp_rewrite'] )
		) {
			do_action( 'cache_enabler_clear_complete_cache' );
		}
	}
}
add_action( 'wi_version_change_cache_purge', 'wi_cache_compat_extra_purge' );

/**
 * #A2141 — Speed plugins must not touch WI's interactive scripts.
 *
 * Measured on a customer site on 2026-08-13: Jetpack Boost's JS concatenation swallowed
 * inc/lp/js/webinar-shared.js (the ONLY file carrying the Q&A/chat submit handler) and the
 * WordPress TinyMCE stack. The result was silent: the markup rendered, the button existed, the
 * console showed no error — clicking simply did nothing, and the CTA editor stayed blank.
 *
 * A per-site exclusion list does not scale; every WI customer running an optimizer hits this.
 * So WI excludes its own scripts through each optimizer's documented hook.
 *
 * @since 4.18.x
 */
if ( ! function_exists( 'wi_asset_optimizer_protected_handles' ) ) {
	/**
	 * Script handles that must stay standalone: never concatenated, minified, deferred or delayed.
	 *
	 * @return string[]
	 */
	function wi_asset_optimizer_protected_handles() {
		// Kept as short as it can honestly be. Everything on this list has a measured reason to be
		// here; nothing is here "to be safe".
		//
		// TinyMCE resolves its own plugins, themes and skins by relative path while it starts up.
		// Concatenated into a bundle under a different directory, those lookups miss and the editor
		// never appears — measured in the live console on 2026-08-13: no wp-tinymce delivered at
		// all, the CTA field showed its text for a blink and went blank.
		//
		// The jQuery UI chain is deliberately NOT here. It was only ever missing because WI's own
		// asset guard deregistered it (#A2141); with that repaired it concatenates like any other
		// core script.
		$handles = array(
			'wp-tinymce',
			'wp-tinymce-root',
			'editor',
			'quicktags',
			'wplink',
		);

		return (array) apply_filters( 'wi_asset_optimizer_protected_handles', $handles );
	}
}

if ( ! function_exists( 'wi_asset_optimizer_is_protected_handle' ) ) {
	/**
	 * Every WI-owned handle is protected, plus the core handles above.
	 *
	 * @param string $handle Script handle.
	 * @return bool
	 */
	function wi_asset_optimizer_is_protected_handle( $handle ) {
		$handle = (string) $handle;
		if ( '' === $handle ) {
			return false;
		}

		// WI's own scripts are deliberately NOT protected here.
		//
		// Measured on a customer site on 2026-08-13 with Jetpack Boost fully on and the protection
		// switched off: inc/lp/js/webinar-shared.js was concatenated, delivered and its click
		// handler worked. The files end with a semicolon, use no document.write and no
		// document.currentScript — there is nothing about them that concatenation could break.
		//
		// The chat only ever died because WI deleted a core dependency of its own (see
		// inc/wi-asset-guard.php, #A2141). Excluding WI's scripts on top of that fix would trade
		// speed for nothing. Deferring and delaying are a different story — those reorder execution
		// and are still excluded further up in this file.
		//
		// Only the editor stack stays protected: TinyMCE resolves its plugins and themes by
		// relative path at runtime, so a concatenated bundle cannot find them. Measured the same
		// day: the console delivered no wp-tinymce at all until it was excluded.
		if ( ! in_array( $handle, wi_asset_optimizer_protected_handles(), true ) ) {
			return false;
		}

		$wi_surface = function_exists( 'wi_needs_participant_js_protection' ) && wi_needs_participant_js_protection();
		if ( ! $wi_surface && function_exists( 'wi_console_is_request' ) ) {
			$wi_surface = wi_console_is_request();
		}

		return (bool) $wi_surface;
	}
}

if ( ! function_exists( 'wi_optimizer_participant_request' ) ) {
	/**
	 * Participant request test that also works before the query exists.
	 *
	 * Optimizers read their settings very early (plugins_loaded), and a few of them cache the
	 * option for the whole request. A decision that needs is_singular() would then answer "not a
	 * participant page" forever. So this falls back to the query parameters that only appear on
	 * participant URLs, which are readable from the first byte.
	 *
	 * @return bool
	 */
	function wi_optimizer_participant_request() {
		if ( function_exists( 'wi_needs_participant_js_protection' ) && wi_needs_participant_js_protection() ) {
			return true;
		}

		$early = array( 'lid', 'live', 'webinar', 'replay', 'confirmed', 'thankyou', 'preview', 'wi_state', 'wi_id', 'wi_ptab' );
		foreach ( $early as $key ) {
			if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'wi_wpo_append_exclude_lines' ) ) {
	/**
	 * Append URL fragments to a WP-Optimize exclusion text field, without duplicates.
	 *
	 * @param mixed    $existing  Current field value (text, one entry per line).
	 * @param string[] $fragments Fragments to add.
	 * @return string
	 */
	function wi_wpo_append_exclude_lines( $existing, $fragments ) {
		$lines = array_filter( array_map( 'trim', explode( "\n", (string) $existing ) ), 'strlen' );
		foreach ( (array) $fragments as $fragment ) {
			$fragment = trim( (string) $fragment );
			if ( '' !== $fragment ) {
				$lines[] = $fragment;
			}
		}

		return implode( "\n", array_values( array_unique( $lines ) ) );
	}
}

if ( ! function_exists( 'wi_wpo_minify_config_for_participants' ) ) {
	/**
	 * Keep personal room data out of WP-Optimize's combined files.
	 *
	 * Measured 04.11.2026 on the customer site that started this: the participant page contained
	 * no `WI_HMS` at all, the data sat in
	 * wp-content/cache/wpo-minify/…/wpo-minify-footer-18e10433.min.js with
	 * `"userName":"Stefan"` and an old room code, and three different lead links loaded that one
	 * file. The switch behind it is WP-Optimize's "merge inline extra css/js" (default: ON): it
	 * appends `wp_add_inline_script(…, 'before')` and `…, 'after'` content of every processed
	 * handle into the same shared file (minify/class-wp-optimize-minify-front-end.php, the
	 * `$merge_inline_extra_css_js` branch around line 1151).
	 *
	 * Turning that off keeps every inline block where WordPress printed it, for this request only.
	 * That covers all seven WI inline configurations at once (console, overlay, video, CTA,
	 * auto-video, countdown, plus `webinarignition_stripe_js` and
	 * `webinarignition_auto_video_inline_js`), including the next one somebody adds.
	 *
	 * WP-Optimize reads its settings through get_option('wpo_minify_config'), so this is the
	 * documented lever; there is no hook inside the minifier for a single request.
	 *
	 * @param mixed    $config         Stored settings (array) or the default (false).
	 * @param string[] $path_fragments WI URL fragments.
	 * @return mixed
	 */
	function wi_wpo_minify_config_for_participants( $config, $path_fragments = array() ) {
		if ( ! is_array( $config ) || ! wi_optimizer_participant_request() ) {
			return $config;
		}

		// 1. Inline data stays inline. This is the leak: the shared file carried one viewer's
		//    name and room code to every other visitor, and for a video token that means rights.
		$config['merge_inline_extra_css_js'] = false;

		// 2. Delay JS leaves the room, the countdown and the registration button dead for seconds.
		$config['enable_delay_js'] = false;

		// 3. No blanket defer on a participant page: deferring moves execution out of the
		//    registered order, which is the one thing WI's scripts depend on (the same reason the
		//    other optimizers in this file are excluded from deferring). 'individual' is
		//    WP-Optimize's own value for "only scripts that ask for it"; defer_js() returns the tag
		//    untouched for it (minify/class-wp-optimize-minify-front-end.php, defer_js()).
		//
		// WI files deliberately stay IN the bundle here. Measured 2026-08-13: concatenating WI's
		// scripts is harmless. Excluding them from the bundle while jQuery stays inside it made the
		// room page log "jQuery is not defined" (measured 04.11.2026 on staging), so the safe line
		// is: bundle everything, keep the data out of the bundle.
		$config['enable_defer_js'] = 'individual';

		return $config;
	}
}

if ( ! function_exists( 'wi_asset_optimizer_register_compat' ) ) {
	/**
	 * Hook the exclusion mechanism of each known optimizer.
	 *
	 * Every filter below is the plugin's own documented extension point, so a filter that never
	 * fires simply costs nothing.
	 */
	function wi_asset_optimizer_register_compat() {
		// Jetpack Boost / page-optimize / WordPress.com — per-handle concatenation gate.
		// Boost itself uses this exact filter for its Beaver Builder compatibility.
		add_filter(
			'js_do_concat',
			function ( $do_concat, $handle = '' ) {
				return wi_asset_optimizer_is_protected_handle( $handle ) ? false : $do_concat;
			},
			10,
			2
		);

		// Same gate for stylesheets. WI's CSS references its own font/ and images/ folders with
		// relative url() paths; concatenating it into /boost-cache/static/<hash>.min.css moves the
		// base path and can silently drop icons and fonts. Until now the only protection was a
		// hand-typed exclusion list per site, which no customer will ever discover on their own.
		add_filter(
			'css_do_concat',
			function ( $do_concat, $handle = '' ) {
				return wi_asset_optimizer_is_protected_handle( $handle ) ? false : $do_concat;
			},
			10,
			2
		);

		// Jetpack Boost "defer render-blocking JS" and Autoptimize are already hooked further up
		// in this file (wi_jetpack_boost_js_exclude_handles / wi_autoptimize_js_excludes). Those
		// run behind wi_needs_participant_js_protection(), which is correct for the participant
		// surfaces but does not cover the host console — so the editor handles are added here too.
		add_filter(
			'jetpack_boost_render_blocking_js_exclude_handles',
			function ( $handles ) {
				return array_values( array_unique( array_merge( (array) $handles, wi_asset_optimizer_protected_handles() ) ) );
			}
		);

		// Path fragments for optimizers that match on the file URL instead of the handle.
		$wi_path_fragments = array(
			'webinarignition-premium/inc/lp/js/',
			'webinarignition-premium/assets/',
			'webinar-ignition/inc/lp/js/',
			'webinar-ignition/assets/',
			'wp-includes/js/tinymce/',
		);

		// Deferring and delaying are excluded everywhere below, because both move execution out of
		// the registered order — the one thing WI's scripts genuinely depend on. Minifying and
		// combining are otherwise left alone: measured as harmless for WI's files, and excluding
		// them would cost speed for no gain.
		// One exception, Breeze: its exclusion list is read by ismergeable() too
		// (breeze-minification-scripts.php:1210), so the entries above also keep WI's files out of
		// Breeze' concatenated bundle and out of its move-to-last pass. That is conservative rather
		// than free — but it is the same list Breeze itself uses for both jobs, not a second lever.

		// WP Rocket — delay and defer only.
		foreach ( array( 'rocket_delay_js_exclusions', 'rocket_exclude_defer_js' ) as $wi_rocket_filter ) {
			add_filter(
				$wi_rocket_filter,
				function ( $excluded ) use ( $wi_path_fragments ) {
					return array_values( array_unique( array_merge( (array) $excluded, $wi_path_fragments ) ) );
				}
			);
		}

		// LiteSpeed Cache — defer/delay exclusion by URL fragment.
		foreach ( array( 'litespeed_optm_js_defer_exc', 'litespeed_optm_js_delay_exc' ) as $wi_ls_filter ) {
			add_filter(
				$wi_ls_filter,
				function ( $excluded ) use ( $wi_path_fragments ) {
					return array_values( array_unique( array_merge( (array) $excluded, $wi_path_fragments ) ) );
				}
			);
		}

		// Perfmatters — delay JS exclusion.
		add_filter(
			'perfmatters_delay_js_exclusions',
			function ( $excluded ) use ( $wi_path_fragments ) {
				return array_values( array_unique( array_merge( (array) $excluded, $wi_path_fragments ) ) );
			}
		);

		// Breeze (Cloudways) — "never merge or move this script" list. Read from the installed
		// Breeze on 2026-08-13 (inc/minification/breeze-minification-scripts.php): array in,
		// array out (line 257), and every entry is matched with strpos() against the whole
		// <script> tag (line 1210), so URL fragments are the right shape.
		//
		// The name used here until now, breeze_delay_js_exclude, does not exist anywhere in
		// Breeze — the filter never fired, on the very host WI itself runs on.
		add_filter(
			'breeze_js_dontmove',
			function ( $excluded ) use ( $wi_path_fragments ) {
				return array_values( array_unique( array_merge( (array) $excluded, $wi_path_fragments ) ) );
			}
		);

		// Breeze's own exclusion setting is a COMMA-SEPARATED STRING, not an array: right after
		// this filter Breeze runs explode( ',', $excludeJS ) and merges the result into dontmove
		// (lines 263-266). Handing it an array is a fatal on PHP 8, so this one merges as text.
		add_filter(
			'breeze_filter_js_exclude',
			function ( $excluded ) use ( $wi_path_fragments ) {
				$existing = array_filter( array_map( 'trim', explode( ',', (string) $excluded ) ), 'strlen' );

				return implode( ',', array_values( array_unique( array_merge( $existing, $wi_path_fragments ) ) ) );
			}
		);

		// WP-Optimize (UpdraftPlus) — the plugin that actually broke the room on 04.11.2026, and
		// until now the only optimizer in this file's family with no hook here at all. Its settings
		// live in one option, and both filters below are read through get_option(), so they reach
		// every place the minifier asks for them (bundling, inline merge, defer).
		foreach ( array( 'option_wpo_minify_config', 'default_option_wpo_minify_config' ) as $wi_wpo_filter ) {
			add_filter(
				$wi_wpo_filter,
				function ( $config ) use ( $wi_path_fragments ) {
					return wi_wpo_minify_config_for_participants( $config, $wi_path_fragments );
				}
			);
		}
	}
	add_action( 'init', 'wi_asset_optimizer_register_compat', 1 );
}
