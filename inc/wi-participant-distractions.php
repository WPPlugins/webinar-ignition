<?php
/**
 * Suppress site-wide distraction widgets (GTranslate, Cookie consent banners) on the
 * WebinarIgnition webinar room surface only (live / replay). Registration and thank-you
 * pages are untouched, and every other page on the site keeps its banners.
 *
 * Gate: wi_request_is_webinar_room_frontend_surface() from inc/wi-builder-context.php.
 * Pattern mirrors wi_suppress_third_party_tawk_on_cta_embed() in inc/wi-support-chat.php.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_distractions_on_webinar_room_surface' ) ) {
	/**
	 * True only on the live/replay webinar room (never reg / TY / admin).
	 *
	 * @return bool
	 */
	function wi_distractions_on_webinar_room_surface() {
		if ( is_admin() ) {
			return false;
		}
		if ( ! function_exists( 'wi_request_is_webinar_room_frontend_surface' ) ) {
			return false;
		}
		return wi_request_is_webinar_room_frontend_surface();
	}
}

if ( ! function_exists( 'wi_distractions_handle_is_third_party' ) ) {
	/**
	 * Match GTranslate / Real Cookie Banner assets by handle or source URL, generically.
	 *
	 * @param string $handle Registered script/style handle.
	 * @param string $src    Registered source URL (may be empty).
	 * @return bool
	 */
	function wi_distractions_handle_is_third_party( $handle, $src ) {
		$handle = strtolower( (string) $handle );
		$src    = strtolower( (string) $src );

		$handle_prefixes = array(
			'gtranslate',
			'gt_',
			'gt-',
			'real-cookie-banner',
			'rcb',
			'devowl',
		);
		foreach ( $handle_prefixes as $prefix ) {
			if ( 0 === strpos( $handle, $prefix ) ) {
				return true;
			}
		}

		$src_needles = array(
			'/plugins/gtranslate/',
			'/plugins/real-cookie-banner/',
			'/plugins/real-cookie-banner-pro/',
			'/devowl-wp/',
		);
		foreach ( $src_needles as $needle ) {
			if ( '' !== $src && false !== strpos( $src, $needle ) ) {
				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'wi_participant_distraction_hide_css' ) ) {
	/**
	 * Hide any leftover translate / cookie-banner DOM that renders without its own assets.
	 *
	 * @return string
	 */
	function wi_participant_distraction_hide_css() {
		return '#glt-translate-trigger,.gtranslate_wrapper,.gt_switcher_wrapper,#glt-footer,'
			. '.rcb-banner,.rcb-content-blocker-overlay,#real-cookie-banner,'
			. '[id^="real-cookie-banner"],.wp-block-real-cookie-banner-banner'
			. '{display:none!important;visibility:hidden!important}';
	}
}

if ( ! function_exists( 'wi_print_participant_distraction_hide_css' ) ) {
	/**
	 * Fallback inline style when the modern room stylesheet is not enqueued.
	 *
	 * @return void
	 */
	function wi_print_participant_distraction_hide_css() {
		if ( ! wi_distractions_on_webinar_room_surface() ) {
			return;
		}
		echo '<style id="wi-participant-distractions">' . wi_participant_distraction_hide_css() . '</style>' . "\n";
	}
}

if ( ! function_exists( 'wi_add_participant_distraction_hide_css' ) ) {
	/**
	 * Attach the hide CSS to the modern room stylesheet when enqueued, else print in head.
	 *
	 * @return void
	 */
	function wi_add_participant_distraction_hide_css() {
		if ( wp_style_is( 'webinarignition_webinar_modern', 'enqueued' ) ) {
			wp_add_inline_style( 'webinarignition_webinar_modern', wi_participant_distraction_hide_css() );
			return;
		}
		add_action( 'wp_head', 'wi_print_participant_distraction_hide_css', 99 );
	}
}

if ( ! function_exists( 'wi_dequeue_participant_distraction_assets' ) ) {
	/**
	 * Dequeue site-wide translate / cookie-banner scripts + styles on the room surface.
	 *
	 * @return void
	 */
	function wi_dequeue_participant_distraction_assets() {
		if ( ! wi_distractions_on_webinar_room_surface() ) {
			return;
		}

		$scripts = wp_scripts();
		if ( $scripts && ! empty( $scripts->registered ) ) {
			foreach ( $scripts->registered as $handle => $dep ) {
				$src = isset( $dep->src ) ? $dep->src : '';
				if ( wi_distractions_handle_is_third_party( $handle, $src ) ) {
					wp_dequeue_script( $handle );
				}
			}
		}

		$styles = wp_styles();
		if ( $styles && ! empty( $styles->registered ) ) {
			foreach ( $styles->registered as $handle => $dep ) {
				$src = isset( $dep->src ) ? $dep->src : '';
				if ( wi_distractions_handle_is_third_party( $handle, $src ) ) {
					wp_dequeue_style( $handle );
				}
			}
		}

		wi_add_participant_distraction_hide_css();
	}

	add_action( 'wp_enqueue_scripts', 'wi_dequeue_participant_distraction_assets', 999 );
}

if ( ! function_exists( 'wi_remove_participant_distraction_hook_callbacks' ) ) {
	/**
	 * Strip object callbacks whose class name matches a known distraction plugin.
	 *
	 * @param string $hook Hook tag to scan.
	 * @return void
	 */
	function wi_remove_participant_distraction_hook_callbacks( $hook ) {
		global $wp_filter;
		if ( empty( $wp_filter[ $hook ] ) || ! isset( $wp_filter[ $hook ]->callbacks ) ) {
			return;
		}

		$class_needles = array( 'gtranslate', 'realcookiebanner', 'cookiebanner', 'devowl' );

		foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( empty( $callback['function'] ) || ! is_array( $callback['function'] ) ) {
					continue;
				}
				$object = $callback['function'][0];
				if ( ! is_object( $object ) ) {
					continue;
				}
				$class = strtolower( get_class( $object ) );
				foreach ( $class_needles as $needle ) {
					if ( false !== strpos( $class, $needle ) ) {
						remove_action( $hook, $callback['function'], $priority );
						break;
					}
				}
			}
		}
	}
}

if ( ! function_exists( 'wi_remove_participant_distraction_hooks' ) ) {
	/**
	 * Remove wp_footer / wp_body_open render hooks that print banners without enqueued assets.
	 *
	 * @return void
	 */
	function wi_remove_participant_distraction_hooks() {
		if ( ! wi_distractions_on_webinar_room_surface() ) {
			return;
		}

		$hooks = array( 'wp_footer', 'wp_body_open', 'wp_head' );
		foreach ( $hooks as $hook ) {
			wi_remove_participant_distraction_hook_callbacks( $hook );
		}
	}

	add_action( 'template_redirect', 'wi_remove_participant_distraction_hooks', 15 );
}
