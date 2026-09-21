<?php
/**
 * Blocksy Companion Pro editor namespace shim (require_once from WI only).
 *
 * @package WebinarIgnition
 */

namespace Blocksy\Editor {

	defined( 'ABSPATH' ) || exit;

	if ( ! function_exists( __NAMESPACE__ . '\\blocksy_get_wp_parent_theme' ) ) {
		/**
		 * @param mixed $a Unused.
		 * @param mixed $b Unused.
		 * @param mixed $c Unused.
		 * @return \WP_Theme
		 */
		function blocksy_get_wp_parent_theme( $a = null, $b = null, $c = null ) {
			if ( \function_exists( 'blocksy_get_wp_parent_theme' ) ) {
				return \call_user_func_array( 'blocksy_get_wp_parent_theme', \func_get_args() );
			}

			return \wp_get_theme();
		}
	}
}
