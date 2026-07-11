<?php
/**
 * Builder / admin request detection — loaded on every request (admin + frontend).
 * Must not depend on wi-frontend-functions.php (that file is frontend-only in bootstrap).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Repair WordPress's `stylesheet_root` / `template_root` options when a builder
 * (e.g. Oxygen 6 / Breakdance via `Breakdance\Themeless\ThemeDisabler\getThemeRoot`)
 * has redirected them to its own themeless directory.
 *
 * The Themeless plugin returns its own theme root for the legitimate active
 * theme slug, which makes WordPress fail with "theme directory <slug> does not
 * exist" because the requested theme physically lives in `wp-content/themes/`.
 *
 * Fix: hook the same filters at PHP_INT_MAX. When the prior result points to a
 * directory that does NOT contain `<active_slug>/style.css`, but the canonical
 * `wp-content/themes/<active_slug>/style.css` does, force the canonical root.
 *
 * For builder iframes that legitimately run `oxygen-zero` as active stylesheet,
 * the canonical root has no matching theme, so the filter stays neutral and
 * core (or Breakdance's own filter) keeps the themeless path it set first.
 *
 * No builder-specific code: works for any plugin that incorrectly diverts
 * `stylesheet_root` or `template_root` for the active theme.
 */
if ( ! function_exists( 'webinarignition_filter_repaired_theme_root' ) ) {
	/**
	 * Repair the *_root option only when the runtime active theme physically
	 * lives in `wp-content/themes/<slug>/style.css` but a prior filter
	 * (Breakdance/Oxygen) has redirected the root elsewhere. In builder
	 * editor iframes Breakdance overrides the active stylesheet to
	 * `oxygen-zero`, which legitimately lives in the themeless directory;
	 * in that case `WP_CONTENT_DIR/themes/oxygen-zero/style.css` does not
	 * exist and the filter stays neutral.
	 *
	 * @param mixed  $pre         Filter chain value (may be false or a path set by a prior filter).
	 * @param string $slug_option Option name carrying the active theme slug.
	 * @return mixed
	 */
	function webinarignition_filter_repaired_theme_root( $pre, $slug_option ) {
		// Resolve the runtime active slug via get_option so prior filters
		// (e.g. Breakdance's builder iframe stylesheet override) win.
		// pre_option_stylesheet/template is a different option from
		// pre_option_stylesheet_root/template_root, so no recursion.
		$slug = function_exists( 'get_option' ) ? (string) get_option( $slug_option ) : '';
		if ( '' === $slug ) {
			return $pre;
		}

		$standard_root   = WP_CONTENT_DIR . '/themes';
		$canonical_style = $standard_root . '/' . $slug . '/style.css';
		if ( ! is_file( $canonical_style ) ) {
			// Active theme on this request does not live in the canonical
			// themes directory. The builder is rendering its own theme
			// (e.g. oxygen-zero in an iframe) and the chain's path is
			// theirs to choose.
			return $pre;
		}

		$current_root = is_string( $pre ) && '' !== $pre ? $pre : '';
		if ( '' === $current_root || $current_root === $standard_root ) {
			return $pre;
		}

		if ( is_file( $current_root . '/' . $slug . '/style.css' ) ) {
			return $pre;
		}


		return $standard_root;
	}
}

if ( ! function_exists( 'webinarignition_filter_repaired_stylesheet_root' ) ) {
	function webinarignition_filter_repaired_stylesheet_root( $pre ) {
		return webinarignition_filter_repaired_theme_root( $pre, 'stylesheet' );
	}
}

if ( ! function_exists( 'webinarignition_filter_repaired_template_root' ) ) {
	function webinarignition_filter_repaired_template_root( $pre ) {
		return webinarignition_filter_repaired_theme_root( $pre, 'template' );
	}
}

/**
 * Register pre_option theme-root repair after other plugins on plugins_loaded.
 *
 * @return void
 */
function webinarignition_register_repaired_theme_root_filters() {
	add_filter( 'pre_option_stylesheet_root', 'webinarignition_filter_repaired_stylesheet_root', PHP_INT_MAX );
	add_filter( 'pre_option_template_root', 'webinarignition_filter_repaired_template_root', PHP_INT_MAX );
}

add_action( 'plugins_loaded', 'webinarignition_register_repaired_theme_root_filters', PHP_INT_MAX );

if ( ! function_exists( 'webinarignition_filter_repaired_theme_root_for_theme_root_hook' ) ) {
	/**
	 * Same repair as pre_option_stylesheet_root but via the theme_root filter (single arg).
	 * WP_Theme consults this after get_raw_theme_root(); fixing here prevents wp_die for
	 * logged-in Oxygen requests where pre_option order is not enough.
	 *
	 * @param string $theme_root Absolute themes directory path.
	 * @return string
	 */
	function webinarignition_filter_repaired_theme_root_for_theme_root_hook( $theme_root ) {
		static $guard = false;
		if ( $guard ) {
			return $theme_root;
		}
		$guard = true;
		$slug = function_exists( 'get_option' ) ? (string) get_option( 'stylesheet' ) : '';
		$guard = false;
		if ( '' === $slug ) {
			return $theme_root;
		}
		$standard        = WP_CONTENT_DIR . '/themes';
		$canonical_style = $standard . '/' . $slug . '/style.css';
		if ( ! is_file( $canonical_style ) ) {
			return $theme_root;
		}
		$current = (string) $theme_root;
		if ( '' === $current || $current === $standard ) {
			return $theme_root;
		}
		if ( is_file( $current . '/' . $slug . '/style.css' ) ) {
			return $theme_root;
		}
		return $standard;
	}
}
add_filter( 'theme_root', 'webinarignition_filter_repaired_theme_root_for_theme_root_hook', 9999 );

if ( ! function_exists( 'webinarignition_filter_repair_theme_subdir' ) ) {
	/**
	 * When options point stylesheet/template at a real theme in wp-content/themes but
	 * get_stylesheet_directory() / get_template_directory() resolved a path without style.css
	 * (e.g. Breakdance themeless root), force the canonical directory.
	 *
	 * @param string $dir  Computed directory.
	 * @param string $slug Theme slug (stylesheet or template).
	 * @param string $root Unused theme root from core (may be wrong).
	 * @return string
	 */
	function webinarignition_filter_repair_theme_subdir( $dir, $slug, $root ) {
		unset( $root );
		$slug = (string) $slug;
		$dir  = (string) $dir;
		if ( '' === $slug ) {
			return $dir;
		}
		$standard  = WP_CONTENT_DIR . '/themes';
		$canonical = $standard . '/' . $slug;
		if ( ! is_file( $canonical . '/style.css' ) ) {
			return $dir;
		}
		if ( is_file( $dir . '/style.css' ) ) {
			return $dir;
		}
		return $canonical;
	}
}
add_filter( 'stylesheet_directory', 'webinarignition_filter_repair_theme_subdir', 9999, 3 );
add_filter( 'template_directory', 'webinarignition_filter_repair_theme_subdir', 9999, 3 );

if ( ! function_exists( 'webinarignition_get_wi_page_id_for_request_path' ) ) {
	/**
	 * Published WI page ID for a front-end path (matches WebinarIgnition_Theme_Manager::get_wi_page_id_for_path).
	 *
	 * @param string $path Request path without trailing slash (e.g. /slug).
	 * @return int
	 */
	function webinarignition_get_wi_page_id_for_request_path( $path ) {
		global $wpdb;
		$path     = rtrim( (string) $path, '/' );
		$segments = array_filter( explode( '/', $path ) );
		if ( empty( $segments ) ) {
			return 0;
		}
		$slug = (string) end( $segments );
		if ( '' === $slug ) {
			return 0;
		}
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
				 WHERE p.post_type   = 'page'
				 AND   p.post_status = 'publish'
				 AND   p.post_name   = %s
				 AND   pm.meta_key  IN (
					 'webinarignition_page',
					 'webinarignition_has_sc_page',
					 'webinarignitionx_webinar_id',
					 'webinarignition_webinar_id'
				 )
				 AND   pm.meta_value != ''",
				$slug
			)
		);
		if ( empty( $results ) ) {
			return 0;
		}
		foreach ( $results as $row ) {
			$permalink_path = rtrim( (string) wp_parse_url( get_permalink( (int) $row->ID ), PHP_URL_PATH ), '/' );
			if ( $permalink_path === $path ) {
				return (int) $row->ID;
			}
		}
		return 0;
	}
}

if ( ! function_exists( 'webinarignition_post_id_has_wi_funnel_meta' ) ) {
	/**
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function webinarignition_post_id_has_wi_funnel_meta( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return false;
		}
		return (bool) (
			get_post_meta( $post_id, 'webinarignition_page', true )
			|| get_post_meta( $post_id, 'webinarignition_has_sc_page', true )
			|| get_post_meta( $post_id, 'webinarignitionx_webinar_id', true )
			|| get_post_meta( $post_id, 'webinarignition_webinar_id', true )
			|| get_post_meta( $post_id, 'webinarignition_thank_you_page', true )
		);
	}
}

if ( ! function_exists( 'webinarignition_is_wi_funnel_frontend_request' ) ) {
	/**
	 * True when the HTTP request targets a WebinarIgnition funnel surface (registration, TY,
	 * live/replay URL pattern, or cached WI path). Excludes Oxygen/Breakdance editor iframes.
	 *
	 * @return bool
	 */
	function webinarignition_is_wi_funnel_frontend_request() {
		if ( isset( $_GET['oxygen'] ) && 'builder' === sanitize_text_field( wp_unslash( (string) $_GET['oxygen'] ) ) ) {
			return false;
		}
		if ( isset( $_GET['breakdance_iframe'] ) ) {
			return false;
		}
		if ( function_exists( 'webinarignition_is_builder_editor_request' ) && webinarignition_is_builder_editor_request() ) {
			return false;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
		$path = rtrim( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/' );
		if ( $path !== '' ) {
			$cached = get_option( 'webinarignition_frontend_paths', array() );
			if ( is_array( $cached ) && in_array( $path, $cached, true ) ) {
				return true;
			}
			if ( webinarignition_get_wi_page_id_for_request_path( $path ) > 0 ) {
				return true;
			}
		}
		if ( isset( $_GET['live'], $_GET['webinar'] ) && ( isset( $_GET['lid'] ) || isset( $_GET['watch_type'] ) ) ) {
			return true;
		}
		foreach ( array( 'page_id', 'p', 'preview_id' ) as $key ) {
			if ( isset( $_GET[ $key ] ) ) {
				$candidate = absint( wp_unslash( $_GET[ $key ] ) );
				if ( $candidate > 0 && webinarignition_post_id_has_wi_funnel_meta( $candidate ) ) {
					return true;
				}
			}
		}
		return false;
	}
}

if ( ! function_exists( 'webinarignition_strip_themeless_pre_option_theme_roots_on_wi_funnel' ) ) {
	/**
	 * Oxygen/Breakdance hook pre_option_stylesheet_root / template_root to a themeless path.
	 * On WI funnel pages the real options in the DB point at wp-content/themes; removing these
	 * filters restores raw option reads and avoids wp_die() for logged-in users.
	 *
	 * @return void
	 */
	function webinarignition_strip_themeless_pre_option_theme_roots_on_wi_funnel() {
		if ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}
		if ( ! webinarignition_is_wi_funnel_frontend_request() ) {
			return;
		}
		remove_all_filters( 'pre_option_stylesheet_root' );
		remove_all_filters( 'pre_option_template_root' );
	}
}
add_action( 'init', 'webinarignition_strip_themeless_pre_option_theme_roots_on_wi_funnel', -9999999 );
add_action( 'wp', 'webinarignition_strip_themeless_pre_option_theme_roots_on_wi_funnel', -9999999 );

if ( ! function_exists( 'webinarignition_wi_funnel_post_id_for_logged_in_theme_cache' ) ) {
	/**
	 * Resolve a WI funnel page ID early (init / wp) for theme-cache busting.
	 *
	 * @return int
	 */
	function webinarignition_wi_funnel_post_id_for_logged_in_theme_cache() {
		$pid = 0;
		if ( function_exists( 'get_queried_object_id' ) ) {
			$pid = (int) get_queried_object_id();
		}
		if ( $pid <= 0 ) {
			foreach ( array( 'page_id', 'p', 'preview_id' ) as $key ) {
				if ( isset( $_GET[ $key ] ) ) {
					$pid = absint( wp_unslash( $_GET[ $key ] ) );
					if ( $pid > 0 ) {
						break;
					}
				}
			}
		}
		if ( $pid <= 0 ) {
			$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
			$path = rtrim( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/' );
			if ( $path !== '' ) {
				$pid = webinarignition_get_wi_page_id_for_request_path( $path );
			}
		}
		return $pid;
	}
}

if ( ! function_exists( 'webinarignition_maybe_clean_themes_cache_for_logged_in_wi_page' ) ) {
	/**
	 * Oxygen/Breakdance can populate theme caches with a themeless root before the main query
	 * resolves; logged-in frontend then hits wp_die() while anonymous requests stay on the
	 * single-directory fast path. Bust the cache early on WI funnel pages.
	 *
	 * @return void
	 */
	function webinarignition_maybe_clean_themes_cache_for_logged_in_wi_page() {
		if ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			return;
		}
		if ( ! webinarignition_is_wi_funnel_frontend_request() ) {
			return;
		}
		if ( function_exists( 'wp_clean_themes_cache' ) ) {
			wp_clean_themes_cache( false );
		}
	}
}
add_action( 'init', 'webinarignition_maybe_clean_themes_cache_for_logged_in_wi_page', -999999 );
add_action( 'wp', 'webinarignition_maybe_clean_themes_cache_for_logged_in_wi_page', -999999 );

if ( ! function_exists( 'webinarignition_is_wi_admin_context' ) ) {
	/**
	 * True when the current admin / AJAX / REST request belongs to WI itself.
	 *
	 * @return bool
	 */
	function webinarignition_is_wi_admin_context() {
		if ( ! is_admin() && ! ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) ) {
			return false;
		}
		if ( isset( $_GET['page'] ) ) {
			$page = (string) $_GET['page'];
			if ( 0 === strpos( $page, 'webinarignition' ) ) {
				return true;
			}
		}
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			$ajax_action = '';
			if ( isset( $_REQUEST['action'] ) ) {
				$ajax_action = (string) $_REQUEST['action'];
			}
			if ( 0 === strpos( $ajax_action, 'webinarignition' )
				|| 0 === strpos( $ajax_action, 'wi_' ) ) {
				return true;
			}
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
			if ( '' !== $uri && false !== strpos( $uri, '/wp-json/webinarignition' ) ) {
				return true;
			}
		}
		if ( function_exists( 'get_current_screen' ) ) {
			$screen = get_current_screen();
			if ( $screen && isset( $screen->post_type ) && 'wi_webinar' === $screen->post_type ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_sc_is_invalid_campaign_id_attr' ) ) {
	/**
	 * True when a shortcode id attribute is empty, zero, or an unreplaced wizard placeholder.
	 *
	 * @param mixed $id Raw id attribute.
	 * @return bool
	 */
	function wi_sc_is_invalid_campaign_id_attr( $id ) {
		$s = strtolower( trim( (string) $id ) );
		if ( '' === $s || '0' === $s ) {
			return true;
		}
		return in_array( $s, array( 'webinarid', '[webinar_id]', 'webinar_id' ), true );
	}
}

if ( ! function_exists( 'wi_sc_resolve_campaign_id_from_page' ) ) {
	/**
	 * Resolve campaign ID from page meta when shortcode id attr is missing or invalid.
	 *
	 * @param int $page_id Post ID (0 = current singular).
	 * @return int
	 */
	function wi_sc_resolve_campaign_id_from_page( $page_id = 0 ) {
		$page_id = (int) $page_id;
		if ( $page_id <= 0 && is_singular() ) {
			$page_id = (int) get_the_ID();
		}
		if ( $page_id <= 0 && class_exists( 'WebinarIgnition_Theme_Manager' )
			&& is_callable( array( 'WebinarIgnition_Theme_Manager', 'resolve_frontend_context_post_id' ) ) ) {
			$page_id = (int) WebinarIgnition_Theme_Manager::resolve_frontend_context_post_id();
		}
		if ( $page_id <= 0 ) {
			return 0;
		}
		$meta_cid = (int) get_post_meta( $page_id, 'webinarignitionx_webinar_id', true );
		if ( $meta_cid > 0 ) {
			return $meta_cid;
		}
		$select_cid = (int) get_post_meta( $page_id, 'webinarignitionx_meta_box_select', true );
		if ( $select_cid > 0 ) {
			return $select_cid;
		}
		return 0;
	}
}


if ( ! function_exists( 'wi_admin_safe_preview_url' ) ) {
	/**
	 * Build a frontend preview URL from a page ID; never falls back to the current admin URL.
	 *
	 * @param int   $post_id    Page/post ID.
	 * @param array $query_args Optional query args.
	 * @return string Empty when the page or permalink is invalid.
	 */
	function wi_admin_safe_preview_url( $post_id, $query_args = array() ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 || ! get_post( $post_id ) ) {
			return '';
		}
		return wi_admin_safe_preview_url_from_base( get_permalink( $post_id ), $query_args );
	}
}

if ( ! function_exists( 'wi_admin_safe_preview_url_from_base' ) ) {
	/**
	 * Append query args to a base URL only when the base is a valid http(s) permalink.
	 *
	 * @param string $base_url   Permalink.
	 * @param array  $query_args Optional query args.
	 * @return string
	 */
	function wi_admin_safe_preview_url_from_base( $base_url, $query_args = array() ) {
		if ( empty( $base_url ) || ! is_string( $base_url ) ) {
			return '';
		}
		if ( 0 !== strpos( $base_url, 'http://' ) && 0 !== strpos( $base_url, 'https://' ) ) {
			return '';
		}
		if ( empty( $query_args ) || ! is_array( $query_args ) ) {
			return $base_url;
		}
		return add_query_arg( $query_args, $base_url );
	}
}

if ( ! function_exists( 'wi_resolve_webinar_room_base_url' ) ) {
	/**
	 * Live-room base permalink for admin preview / join URLs (never thank-you fallback).
	 *
	 * @param object|int $webinar_data     Campaign row or campaign ID.
	 * @param int        $fallback_post_id Optional WP post ID when campaign object lacks postID.
	 * @return string
	 */
	function wi_resolve_webinar_room_base_url( $webinar_data, $fallback_post_id = 0 ) {
		if ( is_numeric( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( (int) $webinar_data );
		}
		if ( empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			return '';
		}
		$base_url = '';
		if ( empty( $base_url ) && class_exists( 'WebinarignitionManager' ) ) {
			$base_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'registration' );
		}
		if ( empty( $base_url ) ) {
			$page_id = ! empty( $webinar_data->postID ) ? (int) $webinar_data->postID : (int) $fallback_post_id;
			if ( $page_id <= 0 && class_exists( 'WebinarignitionManager' ) && ! empty( $webinar_data->id ) ) {
				$page_id = (int) WebinarignitionManager::webinarignition_get_webinar_post_id( (int) $webinar_data->id );
			}
			if ( $page_id > 0 && get_post( $page_id ) ) {
				$base_url = get_permalink( $page_id );
			}
		}
		if ( empty( $base_url ) ) {
			return '';
		}
		if ( class_exists( 'WebinarignitionManager' ) ) {
			return WebinarignitionManager::wi_ensure_absolute_email_url( $base_url );
		}
		return $base_url;
	}
}

if ( ! function_exists( 'wi_get_order_tracking_pixel_url' ) ) {
	/**
	 * Absolute order-tracking pixel URL for console / external thank-you pages.
	 *
	 * @param object|int $webinar_data Campaign row or campaign ID.
	 * @return string
	 */
	function wi_get_order_tracking_pixel_url( $webinar_data ) {
		$base = wi_resolve_webinar_room_base_url( $webinar_data );
		$id   = 0;
		if ( is_numeric( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( (int) $webinar_data );
		}
		if ( is_object( $webinar_data ) && ! empty( $webinar_data->id ) ) {
			$id = (int) $webinar_data->id;
		}
		if ( ! $base || ! $id ) {
			return '';
		}
		return esc_url( add_query_arg( 'trkorder', $id, $base ) );
	}
}

if ( ! function_exists( 'wi_replay_admin_dashboard_preview_url' ) ) {
	/**
	 * Dashboard replay preview URL (custom replay page when set).
	 *
	 * @param object|int $webinar_data     Campaign row or campaign ID.
	 * @param int        $fallback_post_id Optional WP post ID when campaign object lacks postID.
	 * @param string     $lid              Preview lead token.
	 * @return string
	 */
	function wi_replay_admin_dashboard_preview_url( $webinar_data, $fallback_post_id = 0, $lid = '[lead_id]' ) {
		if ( is_numeric( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( (int) $webinar_data );
		}
		if ( empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			return '';
		}
		$base_url = '';
		if ( ! empty( $webinar_data->custom_replay_page ) && get_post( (int) $webinar_data->custom_replay_page ) ) {
			$base_url = get_permalink( (int) $webinar_data->custom_replay_page );
		}
		if ( empty( $base_url ) ) {
			$base_url = wi_resolve_webinar_room_base_url( $webinar_data, $fallback_post_id );
		}
		return wi_admin_safe_preview_url_from_base(
			$base_url,
			array(
				'replay'  => '',
				'lid'     => $lid,
				'preview' => 'true',
			)
		);
	}
}

if ( ! function_exists( 'wi_webinar_admin_dashboard_preview_url' ) ) {
	/**
	 * Dashboard / console webinar-room preview entry URL (redirects to canonical live room).
	 *
	 * @param object|int $webinar_data     Campaign row or campaign ID.
	 * @param int        $fallback_post_id Optional WP post ID when campaign object lacks postID.
	 * @return string
	 */
	function wi_webinar_admin_dashboard_preview_url( $webinar_data, $fallback_post_id = 0 ) {
		if ( is_numeric( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( (int) $webinar_data );
		}
		if ( empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			return '';
		}
		$base_url = wi_resolve_webinar_room_base_url( $webinar_data, $fallback_post_id );
		return wi_admin_safe_preview_url_from_base(
			$base_url,
			array(
				'live'       => '1',
				'webinar'    => '1',
				'lid'        => '11111',
				'watch_type' => 'live',
				'preview'    => 'true',
			)
		);
	}
}

if ( ! function_exists( 'wi_request_is_webinar_room_frontend_surface' ) ) {
	/**
	 * True on live/replay webinar room URLs (not registration or thank-you).
	 *
	 * @return bool
	 */
	function wi_request_is_webinar_room_frontend_surface() {
		if ( is_admin() ) {
			return false;
		}
		if ( isset( $_GET['confirmed'] ) || isset( $_GET['thankyou'] ) ) {
			return false;
		}
		if ( isset( $_GET['replay'] ) ) {
			return true;
		}
		if ( isset( $_GET['live'], $_GET['webinar'] ) ) {
			return true;
		}
		$wi_page = get_query_var( 'webinarignition_page' );
		return in_array( (string) $wi_page, array( 'webinar', 'live' ), true );
	}
}

if ( ! function_exists( 'wi_request_is_hsr_room_frontend_surface' ) ) {
	/**
	 * True on HSR / HCR dedicated room pages (keep admin bar "Edit Page").
	 *
	 * @return bool
	 */
	function wi_request_is_hsr_room_frontend_surface() {
		return false;
	}
}

if ( ! function_exists( 'wi_request_hide_admin_bar_edit_on_modern_room_surface' ) ) {
	/**
	 * Modern Room renders on the reg permalink — core "Edit Page" targets reg, not the room shell.
	 *
	 * @return bool
	 */
	function wi_request_hide_admin_bar_edit_on_modern_room_surface() {
		if ( ! wi_request_is_webinar_room_frontend_surface() || ! is_user_logged_in() ) {
			return false;
		}
		return ! wi_request_is_hsr_room_frontend_surface();
	}
}

if ( ! function_exists( 'wi_resolve_webinar_room_edit_page_id' ) ) {
	/**
	 * WP page id for "Edit Page" from the webinar room (custom room page, HSR editor page, or campaign post).
	 *
	 * @param object|int $webinar_data          Campaign row or id.
	 * @param int        $context_post_id       Queried page id (room may render on reg permalink).
	 * @param bool       $seed_room_shortcodes  Seed GB room shortcodes when the edit page is empty.
	 * @return int
	 */
	function wi_resolve_webinar_room_edit_page_id( $webinar_data, $context_post_id = 0, $seed_room_shortcodes = false ) {
		if ( is_numeric( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( (int) $webinar_data );
		}
		if ( empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			return 0;
		}
		$campaign_id = ! empty( $webinar_data->id ) ? (int) $webinar_data->id : 0;
		$page_id     = 0;
		if ( ! empty( $webinar_data->custom_webinar_page ) && get_post( (int) $webinar_data->custom_webinar_page ) ) {
			$page_id = (int) $webinar_data->custom_webinar_page;
		} elseif ( class_exists( 'WebinarignitionManager' ) ) {
			$page_id = (int) WebinarignitionManager::webinarignition_get_webinar_page_id( $webinar_data, 'webinar' );
			if ( is_array( $page_id ) ) {
				$page_id = 0;
			}
			if ( $page_id < 1 && $campaign_id > 0 ) {
				$page_id = (int) WebinarignitionManager::webinarignition_get_webinar_post_id( $campaign_id );
			}
		}
		$page_id = absint( $page_id );
		if ( $page_id < 1 && $campaign_id > 0 && function_exists( 'wi_ensure_gb_modern_room_edit_page' ) ) {
			$page_id = wi_ensure_gb_modern_room_edit_page( $campaign_id, $webinar_data );
		}
		if ( $page_id < 1 ) {
			return 0;
		}
		if ( $seed_room_shortcodes && $campaign_id > 0 && function_exists( 'wi_maybe_seed_gb_modern_room_edit_page_content' ) ) {
			wi_maybe_seed_gb_modern_room_edit_page_content( $campaign_id, $page_id, $webinar_data );
		}
		return $page_id;
	}
}

if ( ! function_exists( 'wi_filter_get_edit_post_link_for_webinar_room_surface' ) ) {
	/**
	 * From live/replay room, core "Edit Page" should open the webinar room page, not the reg landing.
	 *
	 * @param string $link    Edit URL.
	 * @param int    $post_id Post id for the link.
	 * @param string $context Link context.
	 * @return string
	 */
	function wi_filter_get_edit_post_link_for_webinar_room_surface( $link, $post_id, $context ) {
		if ( is_admin() || ! wi_request_is_webinar_room_frontend_surface() ) {
			return $link;
		}
		if ( function_exists( 'wi_request_hide_admin_bar_edit_on_modern_room_surface' ) && wi_request_hide_admin_bar_edit_on_modern_room_surface() ) {
			return $link;
		}
		$post_id = absint( $post_id );
		if ( $post_id < 1 || ! is_user_logged_in() || ! current_user_can( 'edit_page', $post_id ) ) {
			return $link;
		}
		$context_post_id = (int) get_queried_object_id();
		if ( $context_post_id < 1 ) {
			$context_post_id = $post_id;
		}
		if ( $post_id !== $context_post_id ) {
			return $link;
		}
		if ( ! class_exists( 'WebinarignitionManager' ) || ! is_callable( array( 'WebinarignitionManager', 'wi_resolve_campaign_id_for_front_request' ) ) ) {
			return $link;
		}
		$campaign_id = (int) WebinarignitionManager::wi_resolve_campaign_id_for_front_request();
		if ( $campaign_id < 1 ) {
			return $link;
		}
		$room_edit_id = wi_resolve_webinar_room_edit_page_id( $campaign_id, $context_post_id, true );
		if ( $room_edit_id < 1 || $room_edit_id === $post_id ) {
			return $link;
		}
		if ( ! current_user_can( 'edit_page', $room_edit_id ) ) {
			return $link;
		}
		remove_filter( 'get_edit_post_link', 'wi_filter_get_edit_post_link_for_webinar_room_surface', 10 );
		$new_link = get_edit_post_link( $room_edit_id, $context );
		add_filter( 'get_edit_post_link', 'wi_filter_get_edit_post_link_for_webinar_room_surface', 10, 3 );
		return is_string( $new_link ) ? $new_link : $link;
	}
	add_filter( 'get_edit_post_link', 'wi_filter_get_edit_post_link_for_webinar_room_surface', 10, 3 );
}

if ( ! function_exists( 'webinarignition_admin_bar_override_room_edit_page_link' ) ) {
	/**
	 * Align admin bar "Edit Page" with wi_resolve_webinar_room_edit_page_id on room surfaces.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar.
	 * @return void
	 */
	function webinarignition_admin_bar_override_room_edit_page_link( $wp_admin_bar ) {
		if ( ! wi_request_is_webinar_room_frontend_surface() || ! is_user_logged_in() ) {
			return;
		}
		if ( function_exists( 'wi_request_hide_admin_bar_edit_on_modern_room_surface' ) && wi_request_hide_admin_bar_edit_on_modern_room_surface() ) {
			$wp_admin_bar->remove_node( 'edit' );
			return;
		}
		$node = $wp_admin_bar->get_node( 'edit' );
		if ( ! $node || empty( $node->href ) ) {
			return;
		}
		if ( ! class_exists( 'WebinarignitionManager' ) || ! is_callable( array( 'WebinarignitionManager', 'wi_resolve_campaign_id_for_front_request' ) ) ) {
			return;
		}
		$context_post_id = (int) get_queried_object_id();
		if ( $context_post_id < 1 ) {
			return;
		}
		$campaign_id = (int) WebinarignitionManager::wi_resolve_campaign_id_for_front_request();
		if ( $campaign_id < 1 ) {
			return;
		}
		$room_edit_id = wi_resolve_webinar_room_edit_page_id( $campaign_id, $context_post_id, true );
		if ( $room_edit_id < 1 || $room_edit_id === $context_post_id ) {
			return;
		}
		if ( ! current_user_can( 'edit_page', $room_edit_id ) ) {
			return;
		}
		remove_filter( 'get_edit_post_link', 'wi_filter_get_edit_post_link_for_webinar_room_surface', 10 );
		$new_href = get_edit_post_link( $room_edit_id, 'raw' );
		add_filter( 'get_edit_post_link', 'wi_filter_get_edit_post_link_for_webinar_room_surface', 10, 3 );
		if ( ! is_string( $new_href ) || '' === $new_href ) {
			return;
		}
		$wp_admin_bar->add_node(
			array(
				'id'     => 'edit',
				'title'  => $node->title,
				'href'   => $new_href,
				'parent' => $node->parent,
				'meta'   => isset( $node->meta ) ? $node->meta : array(),
			)
		);
	}
	add_action( 'admin_bar_menu', 'webinarignition_admin_bar_override_room_edit_page_link', 85 );
}

if ( ! function_exists( 'wi_get_gb_modern_room_edit_page_campaign_id' ) ) {
	/**
	 * Campaign id for a GB Modern Room editor shell page (_wi_gb_modern_room_edit_page).
	 *
	 * @param int $post_id Page ID.
	 * @return int
	 */
	function wi_get_gb_modern_room_edit_page_campaign_id( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return 0;
		}
		return absint( get_post_meta( $post_id, '_wi_gb_modern_room_edit_page', true ) );
	}
}

if ( ! function_exists( 'wi_gb_modern_room_editor_live_preview_url' ) ) {
	/**
	 * Modern Room admin preview URL for the GB room editor page (reg base + live + preview).
	 *
	 * @param int $campaign_id Campaign id.
	 * @return string
	 */
	function wi_gb_modern_room_editor_live_preview_url( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! function_exists( 'wi_webinar_admin_dashboard_preview_url' ) ) {
			return '';
		}
		return wi_webinar_admin_dashboard_preview_url( $campaign_id );
	}
}

if ( ! function_exists( 'wi_maybe_redirect_gb_modern_room_edit_page_frontend' ) ) {
	/**
	 * GB room editor pages are not public room URLs — send visitors to Modern Room preview/join.
	 *
	 * @return void
	 */
	function wi_maybe_redirect_gb_modern_room_edit_page_frontend() {
		if ( is_admin() || ! is_singular( 'page' ) ) {
			return;
		}
		$post_id     = (int) get_queried_object_id();
		$campaign_id = wi_get_gb_modern_room_edit_page_campaign_id( $post_id );
		if ( $campaign_id < 1 ) {
			return;
		}
		if ( wi_request_is_webinar_room_frontend_surface() ) {
			return;
		}
		$target = '';
		if ( is_user_logged_in() && current_user_can( 'edit_page', $post_id ) ) {
			$target = wi_gb_modern_room_editor_live_preview_url( $campaign_id );
		} elseif ( class_exists( 'WebinarignitionManager' ) && function_exists( 'wi_resolve_webinar_room_base_url' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			if ( is_object( $webinar_data ) ) {
				$target = wi_resolve_webinar_room_base_url( $webinar_data );
				if ( '' !== $target && function_exists( 'wi_admin_safe_preview_url_from_base' ) ) {
					$target = wi_admin_safe_preview_url_from_base(
						$target,
						array(
							'live'       => '1',
							'webinar'    => '1',
							'lid'        => '11111',
							'watch_type' => 'live',
						)
					);
				}
			}
		}
		if ( ! is_string( $target ) || '' === $target ) {
			return;
		}
		$target = esc_url_raw( $target );
		if ( '' === $target ) {
			return;
		}
		wp_safe_redirect( $target, 302 );
		exit;
	}
	add_action( 'template_redirect', 'wi_maybe_redirect_gb_modern_room_edit_page_frontend', 1 );
}

if ( ! function_exists( 'wi_filter_preview_post_link_for_gb_modern_room_edit_page' ) ) {
	/**
	 * Block editor preview opens Modern Room on the canonical reg base URL, not the editor slug.
	 *
	 * @param string  $link Preview URL.
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	function wi_filter_preview_post_link_for_gb_modern_room_edit_page( $link, $post ) {
		if ( ! $post instanceof WP_Post || 'page' !== $post->post_type ) {
			return $link;
		}
		$campaign_id = wi_get_gb_modern_room_edit_page_campaign_id( (int) $post->ID );
		if ( $campaign_id < 1 ) {
			return $link;
		}
		$preview = wi_gb_modern_room_editor_live_preview_url( $campaign_id );
		return is_string( $preview ) && '' !== $preview ? $preview : $link;
	}
	add_filter( 'preview_post_link', 'wi_filter_preview_post_link_for_gb_modern_room_edit_page', 10, 2 );
}

if ( ! function_exists( 'wi_filter_sample_permalink_for_gb_modern_room_edit_page' ) ) {
	/**
	 * Show canonical Modern Room preview URL in the page editor permalink field.
	 *
	 * @param array   $permalink Permalink sample.
	 * @param int     $post_id   Post ID.
	 * @param string  $title     Post title.
	 * @param string  $name      Post name.
	 * @param WP_Post $post      Post object.
	 * @return array
	 */
	function wi_filter_sample_permalink_for_gb_modern_room_edit_page( $permalink, $post_id, $title, $name, $post ) {
		unset( $title, $name, $post );
		$campaign_id = wi_get_gb_modern_room_edit_page_campaign_id( (int) $post_id );
		if ( $campaign_id < 1 ) {
			return $permalink;
		}
		$preview = wi_gb_modern_room_editor_live_preview_url( $campaign_id );
		if ( ! is_string( $preview ) || '' === $preview ) {
			return $permalink;
		}
		return array( $preview, '' );
	}
	add_filter( 'get_sample_permalink', 'wi_filter_sample_permalink_for_gb_modern_room_edit_page', 10, 5 );
}

if ( ! function_exists( 'webinarignition_replace_wi_webinar_id_placeholders_in_content' ) ) {
	/**
	 * Replace unreplaced webinar ID tokens inside page content / shortcodes.
	 *
	 * @param string $content     Post content.
	 * @param int    $campaign_id Campaign ID.
	 * @return string
	 */
	function webinarignition_replace_wi_webinar_id_placeholders_in_content( $content, $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! is_string( $content ) || '' === $content ) {
			return $content;
		}
		$cid = (string) $campaign_id;
		$content = str_replace( '[WEBINAR_ID]', $cid, $content );
		$content = str_replace( 'WEBINARID', $cid, $content );
		$content = str_replace( 'id="0"', 'id="' . $cid . '"', $content );
		$content = str_replace( "id='0'", "id='" . $cid . "'", $content );
		$content = str_replace( 'id="WEBINARID"', 'id="' . $cid . '"', $content );
		$content = str_replace( "id='WEBINARID'", "id='" . $cid . "'", $content );
		$content = str_replace( 'id="[WEBINAR_ID]"', 'id="' . $cid . '"', $content );
		$content = str_replace( "id='[WEBINAR_ID]'", "id='" . $cid . "'", $content );
		return $content;
	}
}

if ( ! function_exists( 'webinarignition_is_gutenberg_editor_preview_request' ) ) {
	/**
	 * True when WI shortcodes should show a lightweight editor placeholder (Gutenberg / builder).
	 *
	 * @return bool
	 */
	function webinarignition_is_gutenberg_editor_preview_request() {
		if ( function_exists( 'webinarignition_is_builder_editor_request' ) && webinarignition_is_builder_editor_request() ) {
			return true;
		}
		if ( is_admin() && isset( $_GET['action'] ) && in_array( (string) $_GET['action'], array( 'architect', 'elementor' ), true ) ) {
			return true;
		}
		if ( function_exists( 'get_current_screen' ) ) {
			$screen = get_current_screen();
			if ( $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
				return true;
			}
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST && isset( $_SERVER['REQUEST_URI'] ) ) {
			$uri = (string) wp_unslash( $_SERVER['REQUEST_URI'] );
			if ( false !== strpos( $uri, '/wp-json/wp/v2/block-renderer/' ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'webinarignition_builder_shortcode_placeholder_html' ) ) {
	/**
	 * Lightweight placeholder when WI shortcodes run inside builder editors (avoid heavy render + enqueues).
	 *
	 * @param string $tag     Shortcode tag.
	 * @param string $id_attr Optional campaign id for data attribute.
	 * @param string $block   Optional wi_webinar_block block name.
	 * @return string
	 */
	function webinarignition_builder_shortcode_placeholder_html( string $tag, string $id_attr = '', string $block = '' ): string {
		$label = ( 'wi_grid' === $tag )
			? __( 'WebinarIgnition — webinar grid (full layout on the live page)', 'webinar-ignition' )
			: __( 'WebinarIgnition — registration block (full layout on the live page)', 'webinar-ignition' );
		$data_id = $id_attr !== '' ? ' data-wi-campaign-id="' . esc_attr( $id_attr ) . '"' : '';
		$data_block = $block !== '' ? ' data-wi-block="' . esc_attr( $block ) . '"' : '';
		$detail = $tag;
		if ( $block !== '' ) {
			$detail .= ' · ' . $block;
		}
		if ( $id_attr !== '' && function_exists( 'wi_sc_is_invalid_campaign_id_attr' ) && ! wi_sc_is_invalid_campaign_id_attr( $id_attr ) ) {
			$detail .= ' · #' . $id_attr;
		}
		return '<div class="wi-shortcode-builder-placeholder" style="box-sizing:border-box;padding:14px 16px;margin:8px 0;border:1px dashed #c4c4c4;border-radius:6px;background:#f9f9f9;color:#333;font:14px/1.45 system-ui,-apple-system,sans-serif;"'
			. $data_id . $data_block . '><strong style="display:block;margin-bottom:6px;">' . esc_html( $label ) . '</strong>'
			. '<span style="font-size:12px;opacity:.85;">' . esc_html( $detail ) . '</span></div>';
	}
}

if ( ! function_exists( 'webinarignition_admin_should_stand_down' ) ) {
	/**
	 * True when WI should not inject admin assets / notices on this request.
	 *
	 * @return bool
	 */
	function webinarignition_admin_should_stand_down() {
		if ( is_admin() && ! webinarignition_is_wi_admin_context() ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'webinarignition_oxygen_layout_meta_has_content' ) ) {
	/**
	 * True when Oxygen/Breakdance-style meta actually describes a layout tree (not empty JSON / whitespace).
	 *
	 * @param mixed $val Raw post meta value.
	 * @return bool
	 */
	function webinarignition_oxygen_layout_meta_has_content( $val ) {
		if ( is_array( $val ) ) {
			return ! empty( $val );
		}
		if ( ! is_string( $val ) || '' === $val ) {
			return false;
		}
		$t = trim( $val );
		if ( '' === $t ) {
			return false;
		}
		if ( '[]' === $t || '{}' === $t ) {
			return false;
		}
		return true;
	}
}

if ( ! function_exists( 'webinarignition_post_built_with_layout_builder' ) ) {
	/**
	 * True when post meta indicates a third-party layout builder owns the page (Elementor, Thrive, Oxygen, …).
	 * Loaded here so admin and frontend both see the same signals (wi-frontend-functions.php is frontend-only).
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function webinarignition_post_built_with_layout_builder( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return false;
		}
		// Native Custom-SC pages are an existing WI mode: the theme/builder owns layout,
		// WI only renders shortcodes inside the page. Do not infer this from a theme name.
		if ( metadata_exists( 'post', $post_id, '_wi_page_mode' ) ) {
			$mode = (string) get_post_meta( $post_id, '_wi_page_mode', true );
			if ( 'gb_sc_custom' === $mode ) {
				return true;
			}
		}
		if ( '1' === (string) get_post_meta( $post_id, 'webinarignition_has_sc_page', true ) ) {
			return true;
		}
		$post_content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		$has_wi_registration_shortcode = (bool) preg_match( '/\[\s*wi_webinar_block\b/i', $post_content );
		$is_wi_created_page = '1' === (string) get_post_meta( $post_id, '_wi_created_by_wi', true )
			|| '' !== (string) get_post_meta( $post_id, 'webinarignition_registration_page_number', true );
		if ( $has_wi_registration_shortcode && ! $is_wi_created_page ) {
			return true;
		}
		if ( get_post_meta( $post_id, '_elementor_edit_mode', true ) === 'builder' ) {
			return true;
		}
		if ( get_post_meta( $post_id, '_et_pb_use_builder', true ) === 'on' ) {
			return true;
		}
		if ( get_post_meta( $post_id, '_fl_builder_enabled', true ) ) {
			return true;
		}
		// Thrive Architect: tcb_editor_enabled = page-level flag; _tve_content / tve_updated_post
		// are also present when Thrive owns the layout (some TAr versions skip tcb_editor_enabled).
		if ( get_post_meta( $post_id, 'tcb_editor_enabled', true ) ) {
			return true;
		}
		foreach ( array( '_tve_content', 'tve_updated_post', 'tve_landing_page' ) as $tve_key ) {
			$val = get_post_meta( $post_id, $tve_key, true );
			if ( is_string( $val ) && $val !== '' ) {
				return true;
			}
		}
		// OptimizePress 3
		if ( 'yes' === (string) get_post_meta( $post_id, 'op3_page_builder', true ) ) {
			return true;
		}
		if ( get_post_meta( $post_id, 'op3_is_landing_page', true ) ) {
			return true;
		}
		if ( function_exists( 'is_op3_page' ) && is_op3_page( $post_id ) ) {
			return true;
		}
		// OptimizePress 2
		if ( 'Y' === (string) get_post_meta( $post_id, '_optimizepress', true ) ) {
			return true;
		}
		if ( function_exists( 'bricks_is_built_with_bricks' ) && bricks_is_built_with_bricks( $post_id ) ) {
			return true;
		}
		// Oxygen Builder — ignore empty / placeholder JSON so SC-custom + Gutenberg body can stay native.
		foreach ( array( 'ct_builder_shortcodes', 'ct_builder_json', 'ct_other_template', '_oxygen_data' ) as $oxy_key ) {
			$val = get_post_meta( $post_id, $oxy_key, true );
			if ( ! webinarignition_oxygen_layout_meta_has_content( $val ) ) {
				continue;
			}
			return true;
		}
		// Oxygen 6 / Breakdance document tree (often no populated legacy ct_* meta on SC pages).
		foreach ( array( '_breakdance_document', 'breakdance_document', '_breakdance_page_settings', 'breakdance_page_settings' ) as $oxy6_key ) {
			$val = get_post_meta( $post_id, $oxy6_key, true );
			if ( ! webinarignition_oxygen_layout_meta_has_content( $val ) ) {
				continue;
			}
			return true;
		}
		// Breakdance
		$bd = get_post_meta( $post_id, '_breakdance_data', true );
		if ( ( is_string( $bd ) && $bd !== '' ) || ( is_array( $bd ) && ! empty( $bd ) ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'webinarignition_post_built_with_layout_builder_excluding_sc_link_meta' ) ) {
	/**
	 * True when third-party layout builder meta/content suggests the theme owns layout.
	 *
	 * Unlike {@see webinarignition_post_built_with_layout_builder()}, this does **not** treat
	 * `_wi_page_mode = gb_sc_custom` or `webinarignition_has_sc_page = 1` alone as a builder.
	 * Those flags are set when an admin links a Custom SC registration page; until Elementor
	 * or similar payload exists, treating them as builder blocked HC empty-page coercion and
	 * produced a blank registration view.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function webinarignition_post_built_with_layout_builder_excluding_sc_link_meta( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return false;
		}
		$post_content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		$has_wi_registration_shortcode = (bool) preg_match( '/\[\s*wi_webinar_block\b/i', $post_content );
		$is_wi_created_page              = '1' === (string) get_post_meta( $post_id, '_wi_created_by_wi', true )
			|| '' !== (string) get_post_meta( $post_id, 'webinarignition_registration_page_number', true );
		if ( $has_wi_registration_shortcode && ! $is_wi_created_page ) {
			return true;
		}
		if ( get_post_meta( $post_id, '_elementor_edit_mode', true ) === 'builder' ) {
			return true;
		}
		if ( get_post_meta( $post_id, '_et_pb_use_builder', true ) === 'on' ) {
			return true;
		}
		if ( get_post_meta( $post_id, '_fl_builder_enabled', true ) ) {
			return true;
		}
		if ( get_post_meta( $post_id, 'tcb_editor_enabled', true ) ) {
			return true;
		}
		foreach ( array( '_tve_content', 'tve_updated_post', 'tve_landing_page' ) as $tve_key ) {
			$val = get_post_meta( $post_id, $tve_key, true );
			if ( is_string( $val ) && $val !== '' ) {
				return true;
			}
		}
		if ( 'yes' === (string) get_post_meta( $post_id, 'op3_page_builder', true ) ) {
			return true;
		}
		if ( get_post_meta( $post_id, 'op3_is_landing_page', true ) ) {
			return true;
		}
		if ( function_exists( 'is_op3_page' ) && is_op3_page( $post_id ) ) {
			return true;
		}
		if ( 'Y' === (string) get_post_meta( $post_id, '_optimizepress', true ) ) {
			return true;
		}
		if ( function_exists( 'bricks_is_built_with_bricks' ) && bricks_is_built_with_bricks( $post_id ) ) {
			return true;
		}
		foreach ( array( 'ct_builder_shortcodes', 'ct_builder_json', 'ct_other_template', '_oxygen_data' ) as $oxy_key ) {
			$val = get_post_meta( $post_id, $oxy_key, true );
			if ( ! webinarignition_oxygen_layout_meta_has_content( $val ) ) {
				continue;
			}
			return true;
		}
		foreach ( array( '_breakdance_document', 'breakdance_document', '_breakdance_page_settings', 'breakdance_page_settings' ) as $oxy6_key ) {
			$val = get_post_meta( $post_id, $oxy6_key, true );
			if ( ! webinarignition_oxygen_layout_meta_has_content( $val ) ) {
				continue;
			}
			return true;
		}
		$bd = get_post_meta( $post_id, '_breakdance_data', true );
		if ( ( is_string( $bd ) && $bd !== '' ) || ( is_array( $bd ) && ! empty( $bd ) ) ) {
			return true;
		}
		return false;
	}
}


if ( ! function_exists( 'webinarignition_builder_runtime_registry' ) ) {
	/**
	 * Small, bounded builder registry. Keep request checks cheap and post-meta scans post-ID scoped.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	function webinarignition_builder_runtime_registry() {
		return array(
			'oxygen' => array(
				'label'            => 'Oxygen Builder',
				'theme_runtime'    => 'theme_disabled',
				'native_theme'      => 'oxygen-zero',
				'editor_query_key' => 'oxygen',
				'editor_query_val' => 'builder',
				'post_id_keys'     => array( 'id' ),
				'meta_keys'        => array( 'ct_builder_shortcodes', 'ct_builder_json', 'ct_other_template', '_oxygen_data', '_breakdance_document', 'breakdance_document', '_breakdance_page_settings' ),
			),
			'elementor' => array(
				'label'            => 'Elementor',
				'theme_runtime'    => 'theme_wrapped',
				'editor_query_key' => 'action',
				'editor_query_val' => 'elementor',
				'post_id_keys'     => array( 'post' ),
				'meta_keys'        => array( '_elementor_data' ),
			),
			'thrive' => array(
				'label'         => 'Thrive Architect',
				'theme_runtime' => 'theme_wrapped',
				'post_id_keys'  => array( 'post', 'post_id' ),
				'meta_keys'     => array( '_tve_content', 'tve_updated_post', 'tve_landing_page' ),
			),
			'breakdance' => array(
				'label'            => 'Breakdance',
				'theme_runtime'    => 'theme_disabled',
				'native_theme'      => 'oxygen-zero',
				'editor_query_key' => 'breakdance_iframe',
				'editor_query_val' => 'true',
				'post_id_keys'     => array( 'breakdance_open_document', 'post_id', 'id' ),
				'meta_keys'        => array( '_breakdance_data' ),
			),
		);
	}
}

if ( ! function_exists( 'webinarignition_get_builder_editor_context' ) ) {
	/**
	 * Detect known builder editor requests from bounded query args.
	 *
	 * @return array<string,mixed>|null
	 */
	function webinarignition_get_builder_editor_context() {
		// Per-request memoization: $_GET is constant within a single request,
		// so resolving once is safe and avoids repeated capability/DB calls.
		static $cached      = false;
		// Recursion-guard: current_user_can('edit_post') -> map_meta_cap -> get_post
		// -> get_post_metadata filter (builder_editor_template_meta_stand_down) calls
		// this function again before $cached is set -> infinite recursion -> fatal.
		// Return null on re-entry; the outer call sets $cached when it finishes.
		static $in_progress = false;

		if ( false !== $cached ) {
			return $cached;
		}
		if ( $in_progress ) {
			return null;
		}
		$in_progress = true;

		$result = null;
		foreach ( webinarignition_builder_runtime_registry() as $id => $builder ) {
			if ( ! empty( $builder['editor_query_key'] ) ) {
				$key = (string) $builder['editor_query_key'];
				$val = isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
				if ( '' === $val || ( isset( $builder['editor_query_val'] ) && (string) $builder['editor_query_val'] !== $val ) ) {
					continue;
				}
			} elseif ( 'thrive' === $id ) {
				$val = isset( $_GET['tve'] ) ? sanitize_text_field( wp_unslash( $_GET['tve'] ) ) : '';
				if ( 'true' !== $val && '1' !== $val ) {
					continue;
				}
			} else {
				continue;
			}

			$post_id = 0;
			foreach ( (array) ( $builder['post_id_keys'] ?? array() ) as $post_key ) {
				if ( isset( $_GET[ $post_key ] ) ) {
					$post_id = absint( wp_unslash( $_GET[ $post_key ] ) );
					break;
				}
			}
			if ( $post_id < 1 || ! get_post( $post_id ) ) {
				continue;
			}
			if ( is_user_logged_in() && ! current_user_can( 'edit_post', $post_id ) ) {
				continue;
			}

			$result = array(
				'id'            => $id,
				'label'         => $builder['label'],
				'post_id'       => $post_id,
				'theme_runtime' => $builder['theme_runtime'],
				'native_theme'   => isset( $builder['native_theme'] ) ? (string) $builder['native_theme'] : '',
				'is_editor'     => true,
				'meta_keys'     => $builder['meta_keys'],
			);
			break;
		}

		$in_progress = false;
		$cached      = $result;
		return $result;
	}
}

if ( ! function_exists( 'webinarignition_is_builder_editor_request' ) ) {
	/**
	 * @return bool
	 */
	function webinarignition_is_builder_editor_request() {
		return null !== webinarignition_get_builder_editor_context();
	}
}

if ( ! function_exists( 'webinarignition_builder_uses_disabled_theme_runtime' ) ) {
	/**
	 * @return bool
	 */
	function webinarignition_builder_uses_disabled_theme_runtime() {
		$ctx = webinarignition_get_builder_runtime_context_for_request();
		return is_array( $ctx ) && 'theme_disabled' === (string) ( $ctx['theme_runtime'] ?? '' );
	}
}

if ( ! function_exists( 'webinarignition_get_builder_runtime_context_for_request' ) ) {
	/**
	 * Resolve builder runtime for editor iframes or the current page request.
	 *
	 * @return array<string,mixed>|null
	 */
	function webinarignition_get_builder_runtime_context_for_request() {
		$editor_context = webinarignition_get_builder_editor_context();
		if ( is_array( $editor_context ) ) {
			return $editor_context;
		}

		$post_id = 0;
		foreach ( array( 'page_id', 'p', 'id' ) as $post_key ) {
			if ( isset( $_GET[ $post_key ] ) ) {
				$post_id = absint( wp_unslash( $_GET[ $post_key ] ) );
				break;
			}
		}
		if ( $post_id <= 0 ) {
			return null;
		}

		foreach ( webinarignition_builder_runtime_registry() as $id => $builder ) {
			foreach ( (array) ( $builder['meta_keys'] ?? array() ) as $meta_key ) {
				$val = get_post_meta( $post_id, (string) $meta_key, true );
				$has = ( 'oxygen' === $id || 'breakdance' === $id )
					? webinarignition_oxygen_layout_meta_has_content( $val )
					: ( ( is_string( $val ) && '' !== $val ) || ( is_array( $val ) && ! empty( $val ) ) );
				if ( $has ) {
					return array(
						'id'            => $id,
						'label'         => $builder['label'],
						'post_id'       => $post_id,
						'theme_runtime' => $builder['theme_runtime'],
						'native_theme'  => isset( $builder['native_theme'] ) ? (string) $builder['native_theme'] : '',
						'is_editor'     => false,
						'meta_keys'     => $builder['meta_keys'],
					);
				}
			}
		}

		return null;
	}
}

if ( ! function_exists( 'webinarignition_layout_builder_markup_meta_keys' ) ) {
	/**
	 * Meta keys that may contain builder-owned markup/shortcodes for the current post.
	 *
	 * @return string[]
	 */
	function webinarignition_layout_builder_markup_meta_keys() {
		$keys = array();
		foreach ( webinarignition_builder_runtime_registry() as $builder ) {
			foreach ( (array) ( $builder['meta_keys'] ?? array() ) as $key ) {
				$keys[] = (string) $key;
			}
		}
		return array_values( array_unique( array_filter( $keys ) ) );
	}
}

if ( ! function_exists( 'wi_is_strict_wi_native_block_registration_shell' ) ) {
	/**
	 * True only for WI funnel pages that use the native block/Gutenberg shell (empty or gutenberg mode)
	 * and are not owned by a third-party builder — these are the pages where we may strip external builder chrome.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function wi_is_strict_wi_native_block_registration_shell( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return false;
		}
		$funnel = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) > 0
			|| (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true ) > 0
			|| 'yes' === (string) get_post_meta( $post_id, 'webinarignition_thank_you_page', true );
		if ( ! $funnel ) {
			return false;
		}
		$mode = metadata_exists( 'post', $post_id, '_wi_page_mode' )
			? (string) get_post_meta( $post_id, '_wi_page_mode', true )
			: '';
		// Only the default WI block funnel shell (empty legacy or explicit gutenberg), not gb_sc_custom / legacy strings.
		if ( '' !== $mode && 'gutenberg' !== $mode ) {
			return false;
		}
		if ( webinarignition_post_built_with_layout_builder( $post_id ) ) {
			return false;
		}
		return true;
	}
}

if ( ! function_exists( 'webinarignition_sc_page_allows_builder_chrome' ) ) {
	/**
	 * True only for pages in Shortcode custom mode (`gb_sc_custom`): keep Thrive/Elementor/etc.
	 * admin-bar and editor chrome on that page’s frontend and on wp-admin post edit for that page.
	 * All other WI funnel surfaces stay under WI’s builder suppression (no stray builder chrome).
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function webinarignition_sc_page_allows_builder_chrome( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return (bool) apply_filters( 'webinarignition_sc_page_allows_builder_chrome', false, $post_id );
		}
		$mode = metadata_exists( 'post', $post_id, '_wi_page_mode' )
			? (string) get_post_meta( $post_id, '_wi_page_mode', true )
			: '';
		$is_sc_only = function_exists( 'wi_is_gb_sc_mode' )
			? wi_is_gb_sc_mode( $mode )
			: ( 'gb_sc_custom' === $mode );
		if ( $is_sc_only ) {
			return (bool) apply_filters( 'webinarignition_sc_page_allows_builder_chrome', true, $post_id );
		}
		return (bool) apply_filters( 'webinarignition_sc_page_allows_builder_chrome', false, $post_id );
	}
}

if ( ! function_exists( 'wi_sc_fix_webinar_id_placeholders_on_save' ) ) {
	/**
	 * On page save, replace id=0 / WEBINARID tokens when webinarignitionx_webinar_id meta is set.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @param bool    $update  Whether this is an existing post being updated.
	 */
	function wi_sc_fix_webinar_id_placeholders_on_save( $post_id, $post, $update ) {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! $post instanceof WP_Post || 'page' !== $post->post_type ) {
			return;
		}
		$cid = absint( get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) );
		if ( $cid < 1 ) {
			return;
		}
		$content = (string) $post->post_content;
		if ( '' === $content || false === stripos( $content, 'wi_webinar_block' ) ) {
			return;
		}
		$needs_fix = false !== strpos( $content, '[WEBINAR_ID]' )
			|| false !== stripos( $content, 'WEBINARID' )
			|| false !== strpos( $content, 'id="0"' )
			|| false !== strpos( $content, "id='0'" );
		if ( ! $needs_fix ) {
			return;
		}
		$updated = webinarignition_replace_wi_webinar_id_placeholders_in_content( $content, $cid );
		if ( $updated === $content ) {
			return;
		}
		wp_update_post( array(
			'ID'           => $post_id,
			'post_content' => $updated,
		) );
	}
	wi_register_save_surface( array( 'surfaces' => array( 'shortcode', 'reg' ), 'priority' => 20, 'callback' => 'wi_sc_fix_webinar_id_placeholders_on_save' ) );
}

if ( ! function_exists( 'wi_render_wi_shortcode_block_editor_placeholder' ) ) {
	/**
	 * Show WI placeholder for core/shortcode blocks in the block editor canvas.
	 *
	 * @param string $block_content Block HTML.
	 * @param array  $block         Block data.
	 * @return string
	 */
	function wi_render_wi_shortcode_block_editor_placeholder( $block_content, $block ) {
		if ( ! is_admin() || empty( $block['blockName'] ) || 'core/shortcode' !== $block['blockName'] ) {
			return $block_content;
		}
		if ( ! function_exists( 'get_current_screen' ) ) {
			return $block_content;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! method_exists( $screen, 'is_block_editor' ) || ! $screen->is_block_editor() ) {
			return $block_content;
		}
		$shortcode = isset( $block['attrs']['text'] ) ? (string) $block['attrs']['text'] : '';
		if ( '' === $shortcode || false === stripos( $shortcode, 'wi_webinar_block' ) ) {
			return $block_content;
		}
		$id_attr = '';
		$block_attr = '';
		if ( preg_match( '/\[wi_webinar_block\s+(.*)\]/i', $shortcode, $m_sc ) ) {
			$_parsed = shortcode_parse_atts( $m_sc[1] );
			if ( is_array( $_parsed ) ) {
				$id_attr = isset( $_parsed['id'] ) ? (string) $_parsed['id'] : '';
				$block_attr = isset( $_parsed['block'] ) ? (string) $_parsed['block'] : '';
			}
		}
		return function_exists( 'webinarignition_builder_shortcode_placeholder_html' )
			? webinarignition_builder_shortcode_placeholder_html( 'wi_webinar_block', $id_attr, $block_attr )
			: $block_content;
	}
	add_filter( 'render_block', 'wi_render_wi_shortcode_block_editor_placeholder', 10, 2 );
}

if ( ! function_exists( 'wi_site_has_third_party_page_builder' ) ) {
	/**
	 * Whether a layout page builder (not core Gutenberg alone) is active.
	 *
	 * @return bool
	 */
	function wi_site_has_third_party_page_builder() {
		static $cached = null;
		if ( null !== $cached ) {
			return $cached;
		}
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugins = array(
			'elementor/elementor.php',
			'divi-builder/divi-builder.php',
			'js_composer/js_composer.php',
			'beaver-builder-lite-version/fl-builder.php',
			'beaver-builder/fl-builder.php',
			'thrive-visual-editor/thrive-visual-editor.php',
			'oxygen/functions.php',
			'breakdance/plugin.php',
			'bricks/bricks.php',
		);
		foreach ( $plugins as $plugin ) {
			if ( is_plugin_active( $plugin ) ) {
				$cached = true;
				return true;
			}
		}
		$cached = false;
		return false;
	}
}
