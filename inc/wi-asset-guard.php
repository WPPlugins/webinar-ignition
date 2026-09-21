<?php
/**
 * WI Asset Guard — strip third-party scripts/styles on webinar room pages.
 *
 * Live Room + Replay: ALWAYS active (third-party widgets must never be visible
 * to participants).  Registration / TY: respects the per-webinar
 * wp_head_footer setting (backward-compatible).
 *
 * Gutenberg-rendered WI pages (registration / landing, not built by a page builder): foreign
 * styles/scripts are stripped generically — no builder/theme slug list. The content model decides:
 * when Gutenberg builds the page, no page builder owns it, so every non-core / non-theme / non-WI
 * asset is dead weight. A page whose layout a builder really holds outside post_content
 * (wi_page_render_plan() builder_yield) keeps the page (§45). Hosts can opt back in per webinar
 * with wp_head_footer=enabled, or per plugin with asset_guard_allowed_plugins.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WI_Asset_Guard' ) ) {

	class WI_Asset_Guard {

		/**
		 * Webinar room page types where the guard is ALWAYS active
		 * (no opt-out, third-party widgets must never show).
		 */
		private static $always_guard_pages = array(
			'webinar',
			'replay_page',
			'replay_custom',
			'preview-replay',
		);

		/**
		 * WP core script handles that are always kept.
		 */
		private static $core_script_keeps = array(
			'jquery',
			'jquery-core',
			'jquery-migrate',
			'wp-polyfill',
			'wp-hooks',
			'wp-i18n',
			'moment',
			'underscore',
			'backbone',
			'hoverIntent',
			'heartbeat',
			'mediaelement-core',
			'mediaelement-migrate',
			'wp-mediaelement',
			'regenerator-runtime',
			'wp-polyfill-inert',
			// #A2141: wi_registrant_tz_js declares these WordPress-core handles as its own
			// dependencies, and webinarignition_webinar_shared_js depends on wi_registrant_tz_js.
			// Stripping them here left both scripts enqueued but never printed — WordPress drops a
			// script whose dependency is unregistered, without any error. Measured in the live room
			// on 2026-08-13: jquery-ui-autocomplete registered=no, wi_registrant_tz_js printed=no,
			// webinarignition_webinar_shared_js printed=no — so the Q&A/chat submit button had no
			// handler at all and clicking it did nothing, for host and participant alike.
			// class-wi-router-hc.php keeps exactly this list for exactly this reason.
			'jquery-ui-core',
			'jquery-ui-menu',
			'jquery-ui-position',
			'jquery-ui-autocomplete',
			'wp-a11y',
			'wp-dom-ready',
		);

		/**
		 * WI handle prefixes that are always kept.
		 */
		private static $wi_prefixes = array(
			'webinarignition',
			'wi_',
			'wi-',
			'socket-io',
		);

		/**
		 * Third-party plugin prefixes needed for CTA iframe rendering.
		 */
		private static $cta_iframe_keeps = array(
			'aiframe',
			'advanced-iframe',
			'advanced_iframe',
			'ai-',
		);

		/**
		 * Third-party handles WI itself enqueues as a dependency (not a builder/foreign asset).
		 */
		private static $wi_dependency_keeps = array(
			'linkedin-platform',
			'limit-custom-video',
			'limit-iframe-video',
		);

		public static function init() {
			if ( is_admin() ) {
				return;
			}
			add_action( 'template_redirect', array( __CLASS__, 'strip_output_hooks' ), 999 );
			add_action( 'wp_head', array( __CLASS__, 'strip_output_hooks' ), 0 );
			add_action( 'wp_head', array( __CLASS__, 'strip_output_hooks' ), 99999 );
			add_action( 'wp_footer', array( __CLASS__, 'strip_output_hooks' ), 0 );
			add_action( 'wp_footer', array( __CLASS__, 'strip_output_hooks' ), 99999 );
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'strip_styles' ), 9999 );
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'strip_scripts' ), 9999 );
			add_action( 'wp_print_footer_scripts', array( __CLASS__, 'strip_footer_scripts' ), 1 );
		}

		/**
		 * True when the guard should fire for the current request.
		 */
		private static function should_guard() {
			$page = (string) get_query_var( 'webinarignition_page', '' );
			if ( in_array( $page, self::$always_guard_pages, true ) ) {
				return true;
			}
			if ( function_exists( 'wi_request_live_webinar_query_flags_active' )
				&& wi_request_live_webinar_query_flags_active()
				&& ! isset( $_GET['confirmed'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				&& ! isset( $_GET['thankyou'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				&& self::room_will_render() ) {
				return true;
			}

			return false;
		}

		/**
		 * Guard scope for this request: 'room' (existing always-guarded room pages), 'shell'
		 * (WI renders the page itself), 'native' (the theme renders a Gutenberg WI page), or '' (none).
		 *
		 * @return string
		 */
		private static function current_guard_scope() {
			if ( self::should_guard() ) {
				return 'room';
			}
			return self::wi_gutenberg_scope();
		}

		/**
		 * Generic, builder-independent scope for Gutenberg-rendered WI pages (§48).
		 *
		 * The content model decides: when Gutenberg builds the page, no page builder owns it, so every
		 * foreign asset is dead weight. Pages whose layout a builder really holds outside post_content
		 * (plan.builder_yield) keep the page (§45). No builder/theme slug list is kept anywhere — the
		 * decision comes from the resolver + content probe, the strip from the asset source.
		 *
		 * @return string 'shell' | 'native' | ''
		 */
		private static function wi_gutenberg_scope() {
			static $scope = null;
			if ( null !== $scope ) {
				return $scope;
			}
			$scope = '';
			if ( is_admin() ) {
				return $scope;
			}
			// WI funnels are pages. Staying on pages keeps the (memoized) resolver and its
			// campaign lookup off every post/archive request.
			if ( ! is_singular( 'page' ) ) {
				return $scope;
			}
			$post_id = (int) get_queried_object_id();
			if ( $post_id <= 0 ) {
				return $scope;
			}

			// 'shell' is not guessed from the plan: the WI registration template sets
			// $GLOBALS['wi_reg_shell_active'] before wp_head() when it is the one rendering. This is
			// exact, so a theme-rendered page can never be mistaken for the shell (which would strip
			// the theme's own assets and leave the page unstyled). Measured on staging 2026-09-13:
			// pages 117/109 looked like 'shell' via the resolver but the theme rendered.
			if ( ! empty( $GLOBALS['wi_reg_shell_active'] ) ) {
				$campaign_id = function_exists( 'wi_page_render_plan_resolve_campaign_id' )
					? (int) wi_page_render_plan_resolve_campaign_id( $post_id )
					: 0;
				// The shell reads its campaign from webinarignitionx_meta_box_select; fall back to it
				// so the per-webinar escape hatch is honored even when the id is not in the funnel list.
				if ( $campaign_id <= 0 ) {
					$campaign_id = (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true );
				}
				if ( $campaign_id > 0 && self::webinar_allows_foreign_assets( $campaign_id ) ) {
					return $scope;
				}
				$scope = 'shell';
				return $scope;
			}

			if ( ! function_exists( 'wi_page_render_plan' ) ) {
				return $scope;
			}
			$plan = wi_page_render_plan( $post_id );
			if ( ! is_array( $plan ) ) {
				return $scope;
			}
			// A real builder layout owns the page → yield, never strip (§45). Rooms are handled above.
			// builder_excluding_sc additionally covers host-built pages that only embed WI shortcodes
			// (WooCommerce, CF7, …): WI keeps shortcode pages' own plugins. WI-created pages are
			// excluded from that flag (measured: created_by_wi=1 → false), so they still get stripped.
			if ( ! empty( $plan['builder_yield'] ) || ! empty( $plan['builder_excluding_sc'] ) || ! empty( $plan['is_room_request'] ) ) {
				return $scope;
			}
			if ( isset( $plan['reason'] ) && 'no_campaign' === $plan['reason'] ) {
				return $scope;
			}
			if ( isset( $plan['pipeline'] ) && 'legacy_hc' === $plan['pipeline'] ) {
				return $scope;
			}

			// A block-based builder (Kubio, Kadence Blocks, Spectra, Otter, …) holds its layout in
			// post_content — its foreign block namespaces say so. Such a page keeps its builder; the
			// content model itself is the generic probe, not a builder list (§48). WI's own namespace
			// does not count as foreign.
			if ( function_exists( 'webinarignition_page_content_builder_namespaces' ) ) {
				$foreign_ns = array_diff( webinarignition_page_content_builder_namespaces( $post_id ), array( 'webinarignition' ) );
				if ( ! empty( $foreign_ns ) ) {
					return $scope;
				}
			}

			// A site-builder (theme + companion + global styles — Astra+Spectra, GeneratePress+GP
			// Premium, OceanWP+Ocean Extra, Kubio, …) manages the site's global look outside
			// post_content. Its site-wide global styles must NOT be stripped on WI pages — they carry
			// the site's theme (Tobias-Entscheidung C). This mirrors the block-namespace yield above
			// for builders whose global styles live in the theme/companion, not in block content.
			if ( function_exists( 'webinarignition_page_builder_class' ) && 'site_builder' === webinarignition_page_builder_class( $post_id ) ) {
				return $scope;
			}

			// Per-webinar escape hatch: the host explicitly allowed third-party head/footer injection.
			$campaign_id = function_exists( 'wi_page_render_plan_resolve_campaign_id' )
				? (int) wi_page_render_plan_resolve_campaign_id( $post_id )
				: 0;
			if ( $campaign_id > 0 && self::webinar_allows_foreign_assets( $campaign_id ) ) {
				return $scope;
			}

			// The theme renders this Gutenberg WI page: keep its own assets, strip foreign ones.
			if ( function_exists( 'webinarignition_page_content_is_gutenberg' )
				&& webinarignition_page_content_is_gutenberg( $post_id ) ) {
				$scope = 'native';
			}
			return $scope;
		}

		/**
		 * True when a registered asset source points into the active theme.
		 *
		 * @param string $src Registered src (absolute, protocol-relative or root-relative).
		 * @return bool
		 */
		private static function src_is_active_theme( $src ) {
			$src = (string) $src;
			if ( '' === $src ) {
				return false;
			}
			foreach ( array( get_stylesheet(), get_template() ) as $slug ) {
				$slug = trim( (string) $slug );
				if ( '' !== $slug && false !== strpos( $src, '/themes/' . $slug . '/' ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * True when a handle is prefixed with the active theme slug (theme-owned, even when its src
		 * comes from a CDN, e.g. a webfont).
		 *
		 * @param string $handle Asset handle.
		 * @return bool
		 */
		private static function handle_is_active_theme( $handle ) {
			$handle = (string) $handle;
			if ( '' === $handle ) {
				return false;
			}
			foreach ( array( get_stylesheet(), get_template() ) as $slug ) {
				$slug = trim( (string) $slug );
				if ( '' !== $slug && 0 === strpos( $handle, $slug ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * True when the webinar opted into third-party head/footer injection.
		 *
		 * @param int $campaign_id Campaign id.
		 * @return bool
		 */
		private static function webinar_allows_foreign_assets( $campaign_id ) {
			$webinar = self::resolve_webinar_data( (int) $campaign_id );
			return is_object( $webinar ) && isset( $webinar->wp_head_footer ) && 'enabled' === (string) $webinar->wp_head_footer;
		}

		/**
		 * Memoized campaign payload for the guard.
		 *
		 * @param int $campaign_id Campaign id.
		 * @return object|null
		 */
		private static function resolve_webinar_data( $campaign_id ) {
			static $cache = array();
			$campaign_id = (int) $campaign_id;
			if ( $campaign_id <= 0 ) {
				return null;
			}
			if ( array_key_exists( $campaign_id, $cache ) ) {
				return $cache[ $campaign_id ];
			}
			$webinar = null;
			if ( class_exists( 'WebinarignitionManager' ) ) {
				$webinar = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			}
			if ( ! is_object( $webinar ) ) {
				$webinar = get_option( 'webinarignition_campaign_' . $campaign_id );
			}
			$cache[ $campaign_id ] = is_object( $webinar ) ? $webinar : null;
			return $cache[ $campaign_id ];
		}

		/**
		 * Live query flags alone are no proof that the room renders: a foreign or expired lid falls back
		 * to the registration surface on the same URL. Stripping theme + core styles there left a naked
		 * page, so ask the same gate the router asks — once per request.
		 */
		private static function room_will_render() {
			static $decided = null;
			if ( null !== $decided ) {
				return $decided;
			}
			$decided = false;
			if ( ! function_exists( 'wi_should_render_standalone_modern_room' ) || ! class_exists( 'WebinarignitionManager' ) ) {
				// Cannot decide — keep the historical behaviour rather than leaking third-party assets into a room.
				$decided = true;
				return $decided;
			}
			$post_id = function_exists( 'wi_resolve_live_join_flow_post_id' )
				? (int) wi_resolve_live_join_flow_post_id()
				: (int) get_queried_object_id();
			if ( $post_id < 1 ) {
				return $decided;
			}
			$webinar_id = function_exists( 'wi_request_explicit_campaign_id_from_query' )
				? (int) wi_request_explicit_campaign_id_from_query()
				: 0;
			if ( $webinar_id < 1 ) {
				$webinar_id = absint( get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) );
			}
			if ( $webinar_id < 1 ) {
				$webinar_id = absint( get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true ) );
			}
			if ( $webinar_id < 1 && function_exists( 'wi_lookup_campaign_id_for_registration_page' ) ) {
				$webinar_id = (int) wi_lookup_campaign_id_for_registration_page( $post_id );
			}
			if ( $webinar_id < 1 ) {
				return $decided;
			}
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
			if ( ! is_object( $webinar_data ) ) {
				$webinar_data = get_option( 'webinarignition_campaign_' . $webinar_id );
			}
			if ( ! is_object( $webinar_data ) ) {
				return $decided;
			}
			$decided = (bool) wi_should_render_standalone_modern_room( $webinar_data, $webinar_id, $post_id );

			return $decided;
		}

		/**
		 * Strip third-party wp_head / wp_body_open / wp_footer callbacks on guarded room pages.
		 */
		public static function strip_output_hooks() {
			if ( ! self::should_guard() ) {
				return;
			}
			foreach ( array( 'wp_head', 'wp_body_open', 'wp_footer' ) as $hook ) {
				self::strip_hook_callbacks( $hook );
			}
		}

		/**
		 * @param string $hook Hook name.
		 * @return void
		 */
		private static function strip_hook_callbacks( $hook ) {
			global $wp_filter;
			if ( empty( $wp_filter[ $hook ] ) || ! is_object( $wp_filter[ $hook ] ) ) {
				return;
			}
			$inst = $wp_filter[ $hook ];
			if ( empty( $inst->callbacks ) || ! is_array( $inst->callbacks ) ) {
				return;
			}
			foreach ( $inst->callbacks as $priority => $callbacks ) {
				if ( ! is_array( $callbacks ) ) {
					continue;
				}
				foreach ( array_keys( $callbacks ) as $cb_id ) {
					if ( ! isset( $callbacks[ $cb_id ]['function'] ) ) {
						continue;
					}
					if ( self::is_allowed_callback( $callbacks[ $cb_id ]['function'] ) ) {
						continue;
					}
					remove_action( $hook, $callbacks[ $cb_id ]['function'], (int) $priority );
				}
			}
		}

		/**
		 * @param mixed $callback Hook callback.
		 * @return bool
		 */
		private static function is_allowed_callback( $callback ) {
			$needles = array();
			if ( is_string( $callback ) ) {
				$needles[] = $callback;
			} elseif ( is_array( $callback ) ) {
				if ( isset( $callback[0] ) ) {
					if ( is_object( $callback[0] ) ) {
						$needles[] = get_class( $callback[0] );
					} elseif ( is_string( $callback[0] ) ) {
						$needles[] = $callback[0];
					}
				}
				if ( isset( $callback[1] ) && is_string( $callback[1] ) ) {
					$needles[] = $callback[1];
				}
			}
			foreach ( $needles as $name ) {
				if ( self::is_allowed_callback_name( $name ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * @param string $name Class or function name.
		 * @return bool
		 */
		private static function is_allowed_callback_name( $name ) {
			$name = strtolower( (string) $name );
			if ( '' === $name ) {
				return false;
			}
			if ( 0 === strpos( $name, 'wp_' ) || 0 === strpos( $name, '_wp_' ) ) {
				return true;
			}
			foreach ( self::$wi_prefixes as $prefix ) {
				$p = strtolower( (string) $prefix );
				if ( '' !== $p && 0 === strpos( $name, $p ) ) {
					return true;
				}
			}
			foreach ( self::$cta_iframe_keeps as $prefix ) {
				$p = strtolower( (string) $prefix );
				if ( '' !== $p && 0 === strpos( $name, $p ) ) {
					return true;
				}
			}
			$user_prefixes = self::get_user_allowed_prefixes();
			foreach ( $user_prefixes as $prefix ) {
				$p = strtolower( (string) $prefix );
				if ( '' !== $p && false !== strpos( $name, $p ) ) {
					return true;
				}
			}
			if ( false !== strpos( $name, 'webinarignition' ) ) {
				return true;
			}
			if ( current_user_can( 'manage_options' ) && false !== strpos( $name, 'admin_bar' ) ) {
				return true;
			}
			return (bool) apply_filters( 'webinarignition_asset_guard_allowed_callback', false, $name );
		}

		/**
		 * Check whether a handle should be kept.
		 */
		private static function is_allowed_handle( $handle, $scope = 'room', $src = null ) {
			foreach ( self::$wi_prefixes as $prefix ) {
				if ( 0 === strpos( $handle, $prefix ) ) {
					return true;
				}
			}

			if ( in_array( $handle, self::$core_script_keeps, true ) ) {
				return true;
			}

			foreach ( self::$cta_iframe_keeps as $prefix ) {
				if ( 0 === strpos( $handle, $prefix ) ) {
					return true;
				}
			}

			if ( current_user_can( 'manage_options' ) && ( 0 === strpos( $handle, 'admin-bar' ) || 'dashicons' === $handle || 'hoverintent-js' === $handle ) ) {
				return true;
			}

			$user_prefixes = self::get_user_allowed_prefixes();
			foreach ( $user_prefixes as $prefix ) {
				if ( '' !== $prefix && 0 === strpos( $handle, $prefix ) ) {
					return true;
				}
			}

			$allowed = apply_filters( 'webinarignition_asset_guard_allowed_handle', false, $handle );
			if ( $allowed ) {
				return true;
			}

			// Gutenberg-rendered WI pages (not the room): keep core and — when the theme renders the
			// page — the theme's own assets. Everything else (any page builder, any foreign plugin)
			// is stripped. No builder/theme slug list: the source decides.
			if ( 'room' !== $scope ) {
				if ( in_array( $handle, self::$wi_dependency_keeps, true ) ) {
					return true;
				}
				$src = is_string( $src ) ? $src : '';
				if ( '' === $src ) {
					return true; // inline-only handle (e.g. global-styles) — no source to judge.
				}
				if ( false !== strpos( $src, '/wp-includes/' ) || false !== strpos( $src, '/wp-admin/' ) ) {
					return true;
				}
				if ( 'native' === $scope && ( self::src_is_active_theme( $src ) || self::handle_is_active_theme( $handle ) ) ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Expand plugin folder slugs to script handle prefixes (picker saves dirname slug).
		 *
		 * @param string[] $prefixes Raw CSV tokens from asset_guard_allowed_plugins.
		 * @return string[]
		 */
		private static function expand_prefix_aliases( $prefixes ) {
			$out = array();
			foreach ( (array) $prefixes as $prefix ) {
				$prefix = strtolower( trim( (string) $prefix ) );
				if ( '' === $prefix ) {
					continue;
				}
				$out[] = $prefix;
				if ( 'chaty-pro' === $prefix || 'chaty' === $prefix ) {
					$out[] = 'chaty';
				}
				if ( 'tawkto-live-chat' === $prefix || 'tawkto' === $prefix ) {
					$out[] = 'tawk';
					$out[] = 'tawkto';
				}
				if ( false !== strpos( $prefix, '-' ) ) {
					$seg = strtok( $prefix, '-' );
					if ( is_string( $seg ) && '' !== $seg && $seg !== $prefix ) {
						$out[] = $seg;
					}
				}
			}
			return array_values( array_unique( array_filter( $out, 'strlen' ) ) );
		}

		/**
		 * Read user-configured allowed plugin prefixes from webinar meta.
		 */
		private static function get_user_allowed_prefixes() {
			static $cached     = null;
			static $cache_done = false;
			if ( $cache_done ) {
				return $cached;
			}

			$raw     = '';
			$webinar = get_query_var( 'webinar_data' );
			if ( is_object( $webinar ) && ! empty( $webinar->asset_guard_allowed_plugins ) ) {
				$raw = (string) $webinar->asset_guard_allowed_plugins;
			}

			$can_lock = ( '' !== $raw );
			if ( ! $can_lock ) {
				$webinar_id = (int) get_query_var( 'wi_webinar_id', 0 );
				if ( $webinar_id < 1 ) {
					$webinar_id = (int) get_query_var( 'webinar_id', 0 );
				}
				if ( $webinar_id > 0 ) {
					if ( ! is_object( $webinar ) && class_exists( 'WebinarignitionManager' ) ) {
						$webinar = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
						if ( ! is_object( $webinar ) ) {
							$webinar = get_option( 'webinarignition_campaign_' . $webinar_id );
						}
					}
					if ( is_object( $webinar ) && ! empty( $webinar->asset_guard_allowed_plugins ) ) {
						$raw = (string) $webinar->asset_guard_allowed_plugins;
					}
					$can_lock = true;
				} elseif ( is_object( $webinar ) ) {
					$can_lock = true;
				}
			}

			if ( ! $can_lock ) {
				return array();
			}

			$cached = array();
			if ( '' !== $raw ) {
				$parts  = array_map( 'trim', explode( ',', $raw ) );
				$parts  = array_filter( $parts, 'strlen' );
				$cached = self::expand_prefix_aliases( $parts );
			}
			$cache_done = true;

			return $cached;
		}

		public static function strip_styles() {
			$scope = self::current_guard_scope();
			if ( '' === $scope ) {
				return;
			}

			global $wp_styles;
			if ( ! ( $wp_styles instanceof WP_Styles ) ) {
				return;
			}

			foreach ( array_keys( $wp_styles->registered ) as $handle ) {
				$reg = isset( $wp_styles->registered[ $handle ] ) ? $wp_styles->registered[ $handle ] : null;
				$src = ( $reg && isset( $reg->src ) && is_string( $reg->src ) ) ? $reg->src : '';
				if ( ! self::is_allowed_handle( $handle, $scope, $src ) ) {
					if ( 'room' !== $scope ) {
						self::detach_from_dependencies( $handle, 'style' );
					}
					wp_dequeue_style( $handle );
					wp_deregister_style( $handle );
				}
			}
		}

		public static function strip_scripts() {
			$scope = self::current_guard_scope();
			if ( '' === $scope ) {
				return;
			}

			global $wp_scripts;
			if ( ! ( $wp_scripts instanceof WP_Scripts ) ) {
				return;
			}

			foreach ( array_keys( $wp_scripts->registered ) as $handle ) {
				$reg = isset( $wp_scripts->registered[ $handle ] ) ? $wp_scripts->registered[ $handle ] : null;
				$src = ( $reg && isset( $reg->src ) && is_string( $reg->src ) ) ? $reg->src : '';
				if ( ! self::is_allowed_handle( $handle, $scope, $src ) ) {
					if ( 'room' !== $scope ) {
						self::detach_from_dependencies( $handle, 'script' );
					}
					wp_dequeue_script( $handle );
					wp_deregister_script( $handle );
				}
			}
		}

		/**
		 * Catch scripts that plugins enqueue late (in wp_footer).
		 */
		public static function strip_footer_scripts() {
			$scope = self::current_guard_scope();
			if ( '' === $scope ) {
				return;
			}

			global $wp_scripts;
			if ( ! ( $wp_scripts instanceof WP_Scripts ) ) {
				return;
			}

			foreach ( array_keys( $wp_scripts->registered ) as $handle ) {
				$reg = isset( $wp_scripts->registered[ $handle ] ) ? $wp_scripts->registered[ $handle ] : null;
				$src = ( $reg && isset( $reg->src ) && is_string( $reg->src ) ) ? $reg->src : '';
				if ( ! self::is_allowed_handle( $handle, $scope, $src ) ) {
					if ( 'room' !== $scope ) {
						self::detach_from_dependencies( $handle, 'script' );
					}
					wp_dequeue_script( $handle );
					wp_deregister_script( $handle );
				}
			}
		}

		/**
		 * Remove a handle from every registered asset's dependency list before it is deregistered.
		 *
		 * Without this, a kept asset (e.g. the active theme) that declares a stripped foreign handle
		 * as a dependency would silently stop printing — WordPress drops an asset whose dependency is
		 * unregistered. Only used for the Gutenberg scopes; the room scope keeps its historical path.
		 *
		 * @param string $handle Handle being stripped.
		 * @param string $kind   'style' or 'script'.
		 * @return void
		 */
		private static function detach_from_dependencies( $handle, $kind ) {
			global $wp_styles, $wp_scripts;
			$deps = ( 'style' === $kind ) ? $wp_styles : $wp_scripts;
			if ( ! ( $deps instanceof WP_Dependencies ) || empty( $deps->registered ) ) {
				return;
			}
			foreach ( $deps->registered as $registered ) {
				if ( empty( $registered->deps ) || ! is_array( $registered->deps ) ) {
					continue;
				}
				$pos = array_search( $handle, $registered->deps, true );
				if ( false !== $pos ) {
					unset( $registered->deps[ $pos ] );
					$registered->deps = array_values( $registered->deps );
				}
			}
		}
	}
}
