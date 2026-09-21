<?php
/**
 * WI Bot Defense — blocks known AI/SEO crawler bots on WI campaign pages.
 *
 * Runs at the very top of the plugin bootstrap (before any DB query or
 * expensive hook registration). Serves a fast 410 Gone + Cache-Control header
 * so reverse proxies / CDNs cache the response and reduce origin load.
 *
 * URL detection uses two cheap checks in order:
 *   1. Request URI plain-string scan for known WI query-string markers.
 *   2. Deferred post-meta check at template_redirect (after WP is ready).
 * The deferred check fires only when check 1 did not already block.
 *
 * @package WebinarIgnition
 * @since   4.12.122
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// [A244 fix] class_exists guard removed in 4.12.129: PHP/OPcache JIT on this host
// returned TRUE for class_exists() even on first inclusion of this file (likely OPcache
// pre-resolving class symbols), causing WI_Bot_Defense::init() to never run.
// require_once protects against double-declaration; the explicit guard is redundant.

class WI_Bot_Defense {

	/**
	 * Known bot User-Agent substrings (case-insensitive match).
	 * Covers major AI crawlers and aggressive SEO bots that waste server time.
	 *
	 * @var string[]
	 */
	private static $bot_signatures = array(
		'LLMS-Generator',
		'GPTBot',
		'CCBot',
		'ClaudeBot',
		'PerplexityBot',
		'anthropic-ai',
		'Bytespider',
		'Amazonbot',
		'AhrefsBot',
		'SemrushBot',
		'MJ12bot',
		'DotBot',
		'PetalBot',
		'YandexBot',
		'DataForSeoBot',
		'BLEXBot',
		'SeznamBot',
	);

	/**
	 * URI query-string markers that are only present on WI frontend pages.
	 * Checked before WordPress loads (no DB needed).
	 *
	 * @var string[]
	 */
	private static $uri_markers = array(
		'confirmed',
		'watch_type=live',
		'watch_type=replay',
		'wi_preview=1',
	);

	/**
	 * @var bool Whether the current request was already blocked.
	 */
	private static $blocked = false;

	/**
	 * Boot: run cheap UA + URI check immediately, register deferred meta check.
	 */
	public static function init() {
		// Opt-out constant for site-level override.
		if ( defined( 'WI_BOT_DEFENSE_DISABLED' ) && WI_BOT_DEFENSE_DISABLED ) {
			return;
		}

		if ( ! self::is_bot_ua() ) {
			return;
		}

		// Bot UA confirmed — cheap URI pre-check.
		if ( self::uri_looks_like_wi_page() ) {
			self::block();
			return;
		}

		// Defer post-meta check to template_redirect (WP and DB available).
		add_action( 'template_redirect', array( __CLASS__, 'deferred_check' ), 0 );
	}

	/**
	 * Deferred check at template_redirect: uses WP post-meta to confirm WI page.
	 * Only runs when UA matched but URI pre-check was not conclusive.
	 */
	public static function deferred_check() {
		if ( ! is_singular() ) {
			return;
		}
		$post_id = get_queried_object_id();
		if ( $post_id <= 0 ) {
			return;
		}
		$is_wi = '1' === (string) get_post_meta( $post_id, '_wi_created_by_wi', true )
			|| '' !== get_post_meta( $post_id, 'webinarignition_registration_page_number', true )
			|| '' !== get_post_meta( $post_id, 'webinarignition_has_sc_page', true );
		if ( $is_wi ) {
			self::block();
		}
	}

	/**
	 * Serve 410 Gone and exit.
	 */
	private static function block() {
		if ( self::$blocked ) {
			return;
		}
		self::$blocked = true;
		if ( function_exists( 'batcache_cancel' ) ) {
			batcache_cancel();
		}
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( (string) $_SERVER['HTTP_USER_AGENT'], 0, 150 ) : '';
			$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
			error_log( '[WI_BOT_DEFENSE] 410 blocked | ' . $uri . ' | ua=' . $ua );
		}
		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, nofollow, noai, noimageai', true );
			header( 'Cache-Control: public, max-age=86400', true );
			status_header( 410 );
		}
		echo "Gone";
		exit;
	}

	/**
	 * True when the current UA string matches a known bot signature.
	 */
	private static function is_bot_ua() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
		if ( '' === $ua ) {
			return false;
		}
		foreach ( self::$bot_signatures as $sig ) {
			if ( false !== stripos( $ua, $sig ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * True when the raw URI contains a WI-only query param — no DB needed.
	 */
	private static function uri_looks_like_wi_page() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
		if ( '' === $uri ) {
			return false;
		}
		foreach ( self::$uri_markers as $marker ) {
			if ( false !== strpos( $uri, $marker ) ) {
				return true;
			}
		}
		return false;
	}
}

WI_Bot_Defense::init();
