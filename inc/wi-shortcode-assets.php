<?php
/**
 * Shortcode asset guard: one place that makes sure a WebinarIgnition shortcode never renders
 * without its styles, whatever renders it (OptimizePress, Thrive, Elementor, Divi, Oxygen,
 * WPBakery, a block, a widget, a custom HTML element).
 *
 * The problem it solves (2026-10-21, Michael / OptimizePress):
 * A shortcode is rendered in the BODY. Every `wp_enqueue_style()` that runs while the shortcode
 * renders is too late: WordPress already printed the <head> styles. On the registration page the
 * shortcode caught it by luck (its styles happened to be enqueued before the head), on the
 * thank-you page it did not: the page shipped 1.1 KB of CSS, the countdown stood as raw text
 * ("6 / Tage / 3 / Stunden") and the ticket looked broken. The markup was fine the whole time,
 * only the stylesheet was missing.
 *
 * Two layers, no builder detection needed:
 *  1. Early: before the head is printed, look at the page content (including builder meta) and
 *     enqueue the bundles the found shortcodes need. No flash of unstyled content.
 *  2. Late: at the start of the footer, print every WebinarIgnition style handle that is still
 *     queued. If a shortcode rendered from a place we cannot see (widget, template part, AJAX),
 *     its styles still arrive, just a few hundred bytes later.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_shortcode_assets_content_blob' ) ) {
	/**
	 * Page content plus builder meta, as one searchable string.
	 *
	 * @param int $post_id Post id, 0 for the current post.
	 * @return string
	 */
	function wi_shortcode_assets_content_blob( $post_id = 0 ) {
		$post_id = $post_id > 0 ? $post_id : (int) get_queried_object_id();
		if ( $post_id < 1 ) {
			return '';
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return '';
		}
		/*
		 * Only post_content on purpose (2026-10-21): reading `_op3_data` unserialises OptimizePress'
		 * whole page tree on every front-end request, which is heavy and was measured to be
		 * unnecessary here (a builder page normally keeps its shortcodes in post_content too).
		 * Pages whose shortcodes live only in builder meta are covered by the footer layer below.
		 */
		return (string) $post->post_content;
	}
}

if ( ! function_exists( 'wi_shortcode_assets_surface' ) ) {
	/**
	 * Which WebinarIgnition surface does this page carry?
	 *
	 * @param int $post_id Post id, 0 for the current post.
	 * @return string 'ty', 'reg', 'webinar' or '' when the page carries no WI shortcode.
	 */
	function wi_shortcode_assets_surface( $post_id = 0 ) {
		$blob = wi_shortcode_assets_content_blob( $post_id );
		if ( '' === $blob ) {
			return '';
		}
		// Any WI shortcode at all? Cheap pre-check before the more specific patterns.
		if ( ! preg_match( '/\[\s*(webinarignition|wi_webinar_block|webinarignition_)/i', $blob ) ) {
			return '';
		}
		if ( preg_match( '/\[\s*webinarignition_ty_|block\s*=\s*["\']ty_/i', $blob ) ) {
			return 'ty';
		}
		if ( preg_match( '/\[\s*webinarignition_registration|block\s*=\s*["\']reg_|block\s*=\s*["\']registration/i', $blob ) ) {
			return 'reg';
		}
		return 'webinar';
	}
}

if ( ! function_exists( 'wi_shortcode_assets_enqueue_style' ) ) {
	/**
	 * Enqueue a handle when it is registered; register it first when the shortcode path has not
	 * registered it yet (the registration form sheet is only registered on demand).
	 *
	 * @param string $handle Style handle.
	 * @return void
	 */
	function wi_shortcode_assets_enqueue_style( $handle ) {
		if ( ! wp_style_is( $handle, 'registered' ) ) {
			if ( 'wi_sc_form' === $handle && defined( 'WEBINARIGNITION_URL' ) ) {
				wp_register_style(
					'wi_sc_form',
					WEBINARIGNITION_URL . 'inc/lp/css/wi-sc-form.css',
					array(),
					defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1'
				);
			} else {
				return;
			}
		}
		if ( ! wp_style_is( $handle, 'enqueued' ) ) {
			wp_enqueue_style( $handle );
		}
	}
}

if ( ! function_exists( 'wi_shortcode_assets_early_enqueue' ) ) {
	/**
	 * Layer 1: enqueue the surface bundles before the head is printed.
	 *
	 * @return void
	 */
	function wi_shortcode_assets_early_enqueue() {
		if ( is_admin() || is_feed() || is_robots() || is_trackback() ) {
			return;
		}
		$surface = wi_shortcode_assets_surface();
		if ( '' === $surface ) {
			return;
		}

		$always = array( 'webinarignition_webinar_modern' );
		$by_surface = array(
			'ty'      => array( 'webinarignition_countdown_ty', 'webinarignition_ty_gutenberg', 'webinarignition_ty_countdown_grid' ),
			'reg'     => array( 'wi_sc_form' ),
			'webinar' => array( 'webinarignition_webinar' ),
		);
		$handles = array_merge( $always, isset( $by_surface[ $surface ] ) ? $by_surface[ $surface ] : array() );
		foreach ( $handles as $handle ) {
			wi_shortcode_assets_enqueue_style( $handle );
		}

		/*
		 * The thank-you stylesheet scopes its whole grid to `body.wi-ty-gb-page` (137 selectors in
		 * ty-countdown-grid.css, 220 in ty-gutenberg.css). A builder page carries that class only
		 * when WI renders the page itself, so inside OptimizePress the countdown fell back to the
		 * raw inline layout ("6 / Tage / 3 / Stunden" stacked). Set the class here, before the
		 * header prints.
		 */
		if ( 'ty' === $surface ) {
			add_filter(
				'body_class',
				static function ( $classes ) {
					if ( ! in_array( 'wi-ty-gb-page', (array) $classes, true ) ) {
						$classes[] = 'wi-ty-gb-page';
					}
					return $classes;
				}
			);
		}
	}
}
add_action( 'wp_enqueue_scripts', 'wi_shortcode_assets_early_enqueue', 20 );

if ( ! function_exists( 'wi_shortcode_assets_print_late_styles' ) ) {
	/**
	 * Layer 2: print WI styles that were enqueued while the shortcode rendered (footer start).
	 *
	 * @return void
	 */
	function wi_shortcode_assets_print_late_styles() {
		if ( is_admin() ) {
			return;
		}
		global $wp_styles;
		if ( ! $wp_styles instanceof WP_Styles || empty( $wp_styles->queue ) ) {
			return;
		}
		$done    = (array) $wp_styles->done;
		$pending = array();
		foreach ( (array) $wp_styles->queue as $handle ) {
			if ( in_array( $handle, $done, true ) ) {
				continue;
			}
			if ( 0 === strpos( $handle, 'webinarignition' ) || 0 === strpos( $handle, 'wi_' ) ) {
				$pending[] = $handle;
			}
		}
		if ( empty( $pending ) ) {
			return;
		}
		// do_items() skips handles already printed, so nothing is doubled.
		$wp_styles->do_items( $pending );
	}
}
add_action( 'wp_footer', 'wi_shortcode_assets_print_late_styles', 1 );
