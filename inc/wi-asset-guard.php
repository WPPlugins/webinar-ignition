<?php
/**
 * WI Asset Guard — strip third-party scripts/styles on webinar room pages.
 *
 * Live Room + Replay: ALWAYS active (third-party widgets must never be visible
 * to participants).  Registration / TY: respects the per-webinar
 * wp_head_footer setting (backward-compatible).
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
		);

		/**
		 * WI handle prefixes that are always kept.
		 */
		private static $wi_prefixes = array(
			'webinarignition',
			'wi_',
			'wi-',
			'webinar-hcr',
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

		public static function init() {
			if ( is_admin() ) {
				return;
			}
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'strip_styles' ), 9999 );
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'strip_scripts' ), 9999 );
			add_action( 'wp_print_footer_scripts', array( __CLASS__, 'strip_footer_scripts' ), 1 );
		}

		/**
		 * True when the guard should fire for the current request.
		 */
		private static function should_guard() {
			$page = (string) get_query_var( 'webinarignition_page', '' );
			if ( '' === $page ) {
				return false;
			}

			if ( in_array( $page, self::$always_guard_pages, true ) ) {
				return true;
			}

			return false;
		}

		/**
		 * Check whether a handle should be kept.
		 */
		private static function is_allowed_handle( $handle ) {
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

			return false;
		}

		/**
		 * Read user-configured allowed plugin prefixes from webinar meta.
		 */
		private static function get_user_allowed_prefixes() {
			static $cached = null;
			if ( null !== $cached ) {
				return $cached;
			}

			$cached  = array();
			$raw     = '';
			$webinar = get_query_var( 'webinar_data' );
			if ( is_object( $webinar ) && ! empty( $webinar->asset_guard_allowed_plugins ) ) {
				$raw = $webinar->asset_guard_allowed_plugins;
			}

			if ( '' !== $raw ) {
				$cached = array_map( 'trim', explode( ',', $raw ) );
				$cached = array_filter( $cached, 'strlen' );
			}

			return $cached;
		}

		public static function strip_styles() {
			if ( ! self::should_guard() ) {
				return;
			}

			global $wp_styles;
			if ( ! ( $wp_styles instanceof WP_Styles ) ) {
				return;
			}

			foreach ( array_keys( $wp_styles->registered ) as $handle ) {
				if ( ! self::is_allowed_handle( $handle ) ) {
					wp_dequeue_style( $handle );
					wp_deregister_style( $handle );
				}
			}
		}

		public static function strip_scripts() {
			if ( ! self::should_guard() ) {
				return;
			}

			global $wp_scripts;
			if ( ! ( $wp_scripts instanceof WP_Scripts ) ) {
				return;
			}

			foreach ( array_keys( $wp_scripts->registered ) as $handle ) {
				if ( ! self::is_allowed_handle( $handle ) ) {
					wp_dequeue_script( $handle );
					wp_deregister_script( $handle );
				}
			}
		}

		/**
		 * Catch scripts that plugins enqueue late (in wp_footer).
		 */
		public static function strip_footer_scripts() {
			if ( ! self::should_guard() ) {
				return;
			}

			global $wp_scripts;
			if ( ! ( $wp_scripts instanceof WP_Scripts ) ) {
				return;
			}

			foreach ( array_keys( $wp_scripts->registered ) as $handle ) {
				if ( ! self::is_allowed_handle( $handle ) ) {
					wp_dequeue_script( $handle );
					wp_deregister_script( $handle );
				}
			}
		}
	}
}
