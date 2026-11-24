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

if ( ! function_exists( 'wi_normalize_shortcode_quotes' ) ) {
	/**
	 * Normalize the quote escaping a page builder stores around a WI shortcode, so ONE matcher
	 * works for every form. Builders keep the shortcode inside a JSON attribute
	 * (Kubio/Gutenberg/WPBakery/Elementor), which turns a quote into one of:
	 *   - JSON-unicode:      \u0022  -> "   and   \u0027 -> '   (one or more leading backslashes)
	 *   - backslash-escaped: \"     -> "   and   \'     -> '
	 *   - HTML entities:     &quot; &apos; &#34; &#39; &#x22; &#x27; (also &#034; / &#x022; / &apos;)
	 * Plain quotes stay untouched; only quotes are decoded, nothing else about the string.
	 * This is the ONE shared source (#Builder-Escape, Fremd-Fund 2026-09-27) and it lives here
	 * because this file is loaded on every request — admin AND anonymous frontend — unlike
	 * wi-builder-panel.php (admin/builder only) and wi-host-task-bar.php (agent stack only).
	 *
	 * @param string $content Raw post_content, block markup or builder meta.
	 * @return string
	 */
	function wi_normalize_shortcode_quotes( $content ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return '';
		}
		$out = preg_replace( '/\\\\+u0022/i', '"', $content );
		$out = preg_replace( '/\\\\+u0027/i', "'", $out );
		$out = preg_replace( '/\\\\+"/', '"', $out );
		$out = preg_replace( '/\\\\+\'/', "'", $out );
		$out = preg_replace( '/&(?:quot|#0*34|#x0*22);/i', '"', $out );
		$out = preg_replace( '/&(?:apos|#0*39|#x0*27);/i', "'", $out );
		return is_string( $out ) ? $out : $content;
	}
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
		if ( ( function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active() && ( isset( $_GET['lid'] ) || isset( $_GET['watch_type'] ) || isset( $_GET['preview'] ) ) )
			|| ( isset( $_GET['live'], $_GET['webinar'] ) && ( isset( $_GET['lid'] ) || isset( $_GET['watch_type'] ) ) ) ) { // WI_LEGACY_ROOM_QUERY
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

if ( ! function_exists( 'wi_admin_registration_preview_page_id' ) ) {
	/**
	 * Page ID the admin registration preview must open (tab1 tile + tab3 button).
	 *
	 * #A1224 resolved the attached default registration page instead of the legacy campaign post.
	 * #A1386: that is right for Gutenberg, but a plain HC campaign keeps its landing page in tab3
	 * (banner/headline/video) — switching its preview to an attached GB page shows the host a
	 * foreign, usually empty page. Decided by page mode, not by engine, so an HC campaign whose
	 * landing page really lives on a custom shortcode page still previews that page.
	 * Every uncertain case falls back to the #A1224 behaviour.
	 *
	 * @param int         $webinar_id     Campaign ID.
	 * @param object|null $webinar_data   Campaign object.
	 * @param int         $legacy_post_id Campaign post ID ($data->postID).
	 * @return int Page ID, or 0 when nothing can be resolved.
	 */
	function wi_admin_registration_preview_page_id( $webinar_id, $webinar_data = null, $legacy_post_id = 0 ) {
		$webinar_id     = absint( $webinar_id );
		$legacy_post_id = absint( $legacy_post_id );

		$resolved = function_exists( 'wi_admin_resolve_default_registration_page_id' )
			? (int) wi_admin_resolve_default_registration_page_id( $webinar_id, $webinar_data )
			: 0;
		if ( $resolved <= 0 ) {
			return $legacy_post_id; // No attached default: unchanged pre-4.17.30 behaviour.
		}

		if ( ! function_exists( 'wi_is_hc' ) || ! wi_is_hc( $webinar_id ) ) {
			return $resolved; // Gutenberg and unclassified campaigns keep #A1224 untouched.
		}

		if ( $legacy_post_id < 1
			|| 'page' !== get_post_type( $legacy_post_id )
			|| in_array( (string) get_post_status( $legacy_post_id ), array( 'draft', 'pending', 'trash', 'auto-draft' ), true ) ) {
			return $resolved; // HC campaign without a usable landing page of its own.
		}

		if ( ! function_exists( 'wi_get_page_mode_for_post' ) || ! function_exists( 'wi_hc_lp_coerce_registration_context_mode' ) ) {
			return $legacy_post_id;
		}

		$mode = wi_hc_lp_coerce_registration_context_mode(
			$resolved,
			$webinar_id,
			wi_get_page_mode_for_post( $resolved, $webinar_id )
		);

		return ( 'legacy' === (string) $mode ) ? $legacy_post_id : $resolved;
	}
}

if ( ! function_exists( 'wi_page_is_participant_reachable' ) ) {
	/**
	 * Whether a guest can really open this page, or only a logged-in host can.
	 *
	 * #A1422: same question the room resolver asks per candidate, needed outside the room too. A draft
	 * or non-public-type page still has a permalink — WP hands out the `?page_id=N` form, which answers
	 * 404 for a participant while the host, being logged in, sees the page and assumes it works.
	 *
	 * @param int $page_id Page ID.
	 * @return bool
	 */
	function wi_page_is_participant_reachable( $page_id ) {
		$page_id = absint( $page_id );
		if ( $page_id < 1 || ! get_post( $page_id ) instanceof WP_Post ) {
			return false;
		}
		if ( function_exists( 'wi_sc_unlinked_page_is_publicly_viewable_status' )
			&& ! wi_sc_unlinked_page_is_publicly_viewable_status( $page_id ) ) {
			return false;
		}
		return (bool) is_post_type_viewable( get_post_type( $page_id ) );
	}
}

if ( ! function_exists( 'wi_room_base_url_for_page_id' ) ) {
	/**
	 * Room base permalink for one candidate page — empty unless a participant can actually open it.
	 *
	 * #A1401: WP returns the `?page_id=N` form for any post that is not publicly viewable, and that URL
	 * answers 404 for guests. The room front controller needs a resolved singular page (is_singular('page')
	 * in webinarignition_post_has_webinar_id()), so it never runs there — a join link built on such a page
	 * sends the participant into a 404 while the logged-in host still sees the room.
	 *
	 * @param int $page_id Candidate page ID.
	 * @return string Permalink, or empty when the page is missing or not publicly viewable.
	 */
	function wi_room_base_url_for_page_id( $page_id ) {
		$page_id = absint( $page_id );
		if ( $page_id < 1 || ! get_post( $page_id ) instanceof WP_Post ) {
			return '';
		}
		if ( function_exists( 'wi_sc_unlinked_page_is_publicly_viewable_status' )
			&& ! wi_sc_unlinked_page_is_publicly_viewable_status( $page_id ) ) {
			return '';
		}
		// #A1420: the status gate above passes a published post of a NON-public type, and such a post
		// still has a pretty permalink — WP just canonical-redirects it to the front page. Two staging
		// campaigns resolved their registration page to a `wi_webinar` post (public=false) that way, so
		// the mail/backend link dropped the registrant on the home page instead of the opt-in form.
		if ( ! is_post_type_viewable( get_post_type( $page_id ) ) ) {
			return '';
		}
		// #Page-Hijack (Tobias 2026-10-29, measured on webinarignition.com): a permalink is NOT the
		// page's address when a link plugin rewrites it. Five pages of campaign #10 carried a
		// "Page Links To" onto the page of #77, so wi_resolve_webinar_room_base_url(#10) returned
		// #77's page. Every mail of #10 then sent participants to #77 with ?wi_id=10 and a lead
		// that cannot be resolved there ("This link is no longer valid"). A room link may only be
		// built on the page's OWN address, so a rewritten one is refused and the next candidate wins.
		$wi_own_link = get_post_meta( $page_id, '_links_to', true );
		if ( ! empty( $wi_own_link ) ) {
			return '';
		}
		$permalink = get_permalink( $page_id );
		if ( 'page' === get_post_type( $page_id ) ) {
			$wi_own_uri = (string) get_page_uri( $page_id );
			if ( '' !== $wi_own_uri ) {
				$wi_own_path  = '/' . trim( (string) wp_parse_url( home_url( '/' . ltrim( $wi_own_uri, '/' ) . '/' ), PHP_URL_PATH ), '/' ) . '/';
				$wi_link_path = '/' . trim( (string) wp_parse_url( (string) $permalink, PHP_URL_PATH ), '/' ) . '/';
				if ( $wi_own_path !== $wi_link_path ) {
					return '';
				}
			}
		}
		return is_string( $permalink ) ? $permalink : '';
	}
}

if ( ! function_exists( 'wi_resolve_webinar_room_base_url' ) ) {
	/**
	 * Live-room base permalink for admin preview / join URLs (never thank-you fallback).
	 *
	 * Candidate order stays the historic one — attached default registration page, campaign post,
	 * shortcode registration pages — plus custom_webinar_page as a last rescue. Each candidate must be
	 * publicly viewable; an unreachable one is skipped instead of handed out as a dead `?page_id=` URL.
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
		$campaign_id = ! empty( $webinar_data->id ) ? (int) $webinar_data->id : 0;
		$candidates  = array();
		if ( $campaign_id > 0 && function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
			// Der Raum folgt der gespeicherten Seite, nicht der ausgelieferten Registrierungsseite:
			// ein Ersatz für ein fehlendes Formular darf den Beitrittslink nicht auf eine andere
			// Seite ziehen (Scheibe B, 2026-11-11).
			$candidates[] = (int) wi_get_default_registration_page_id_for_campaign( $campaign_id, false );
		}
		$candidates[] = ! empty( $webinar_data->postID ) ? (int) $webinar_data->postID : (int) $fallback_post_id;
		if ( $campaign_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
			$candidates[] = (int) WebinarignitionManager::webinarignition_get_webinar_post_id( $campaign_id );
		}
		if ( ! empty( $webinar_data->custom_registration_page ) ) {
			foreach ( (array) $webinar_data->custom_registration_page as $wi_room_reg_page ) {
				$candidates[] = (int) $wi_room_reg_page;
			}
		}
		if ( ! empty( $webinar_data->custom_webinar_page ) ) {
			$candidates[] = (int) $webinar_data->custom_webinar_page;
		}
		$base_url = '';
		foreach ( $candidates as $wi_room_candidate ) {
			$base_url = wi_room_base_url_for_page_id( $wi_room_candidate );
			if ( '' !== $base_url ) {
				break;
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
		// Signed since 4.28.14: the legacy trkorder link has no other proof, and without one it
		// could mark a lead purchased for anyone who knows the campaign id.
		$args = function_exists( 'wi_funnel_purchase_signed_order_args' )
			? wi_funnel_purchase_signed_order_args( $id, $id )
			: array( 'trkorder' => $id );
		return esc_url( add_query_arg( $args, $base ) );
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
		$cid  = ! empty( $webinar_data->id ) ? (int) $webinar_data->id : 0;
		$args = function_exists( 'wi_build_room_query_args' )
			? wi_build_room_query_args( $cid, 'replay', $lid, true )
			: array(
				'replay'  => '',
				'lid'     => $lid,
				'preview' => 'true',
			);
		return wi_admin_safe_preview_url_from_base( $base_url, $args );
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
		$cid      = ! empty( $webinar_data->id ) ? (int) $webinar_data->id : 0;
		$args     = function_exists( 'wi_build_room_query_args' )
			? wi_build_room_query_args( $cid, 'live', '11111', true )
			: array(
				'live'       => '1',
				'webinar'    => '1',
				'lid'        => '11111',
				'watch_type' => 'live',
				'preview'    => 'true',
				'wi_id'      => $cid,
			);
		/*
		 * #Webinar-Page-Knopf (Tobias 21.10.2026, gemessen): der Knopf "Webinar Page" im Backend
		 * lieferte nur wi_id/wi_state/lid/preview. Damit zeigte der Raum die Countdown-Huelle, auf
		 * dem Handy nur die CTA-Leiste. Die drei Raum-Parameter sind die, die der Raum ohnehin als
		 * "ich will den Live-Raum" liest (WI_LEGACY_ROOM_QUERY): ohne sie bleibt der Rahmen leer.
		 * Sie gehoeren deshalb an DENSELBEN Knopf, damit niemand die Adresse von Hand bauen muss.
		 */
		$args['live']       = '1';
		$args['webinar']    = '1';
		$args['watch_type'] = 'live';
		return wi_admin_safe_preview_url_from_base( $base_url, $args );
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
		if ( ! empty( $_GET['wi_state'] ) ) {
			$state = sanitize_key( wp_unslash( (string) $_GET['wi_state'] ) );
			if ( in_array( $state, array( 'live', 'replay' ), true ) ) {
				return true;
			}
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
		// Console requests are not stray visitors. This guard shared priority 1
		// with the old console router and won by include order, so ?console on a
		// GB room editor page was redirected away before the console could render.
		if ( function_exists( 'wi_console_is_request' ) && wi_console_is_request() ) {
			return;
		}
		$target = '';
		if ( is_user_logged_in() && current_user_can( 'edit_page', $post_id ) ) {
			$target = wi_gb_modern_room_editor_live_preview_url( $campaign_id );
		} elseif ( class_exists( 'WebinarignitionManager' ) && function_exists( 'wi_resolve_webinar_room_base_url' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			if ( is_object( $webinar_data ) ) {
				$_wi_gb_lid = '11111';
				if ( isset( $_GET['lid'] ) ) {
					$_wi_gb_lid_raw = trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) );
					if ( '' !== $_wi_gb_lid_raw && 0 !== strcasecmp( $_wi_gb_lid_raw, '[lead_id]' ) ) {
						$_wi_gb_lid = $_wi_gb_lid_raw;
					}
				}
				if ( function_exists( 'wi_ty_build_live_join_url' ) && '' !== $_wi_gb_lid && '11111' !== $_wi_gb_lid ) {
					$target = wi_ty_build_live_join_url( $webinar_data, $_wi_gb_lid, 'live' );
					if ( '' !== (string) $target && false === stripos( (string) $target, 'live=' ) ) {
						$target = add_query_arg(
							array(
								'live'       => '1',
								'webinar'    => '1',
								'watch_type' => 'live',
							),
							$target
						);
					}
				}
				if ( '' === (string) $target ) {
					$target = wi_resolve_webinar_room_base_url( $webinar_data );
					if ( '' !== $target && function_exists( 'wi_admin_safe_preview_url_from_base' ) ) {
						$target = wi_admin_safe_preview_url_from_base(
							$target,
							array(
								'live'       => '1',
								'webinar'    => '1',
								'lid'        => $_wi_gb_lid,
								'watch_type' => 'live',
							)
						);
					}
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

if ( ! function_exists( 'wi_webinar_id_placeholder_quote_patterns' ) ) {
	/**
	 * Quote patterns (plain + every builder escape form) that may wrap a WI webinar id attribute.
	 *
	 * #Builder-Escape (2026-09-28): Kubio/Gutenberg/WPBakery/Elementor keep the shortcode inside a
	 * JSON attribute, so the quotes around the value arrive escaped as `\"` / `\'`, JSON-unicode
	 * `\u0022` / `\u0027` (one or more leading backslashes) or as HTML entities (`&quot;` `&apos;`
	 * `&#34;` `&#39;` `&#x22;` `&#x27;`, incl. zero-padded forms). Kept in sync with
	 * {@see wi_normalize_shortcode_quotes()} — but here they are only *recognized*, never rewritten.
	 *
	 * @return array{double:string,single:string}
	 */
	function wi_webinar_id_placeholder_quote_patterns() {
		return array(
			'double' => '(?:\\\\+u0022|\\\\+"|&(?i:quot|#0*34|#x0*22);|")',
			'single' => '(?:\\\\+u0027|\\\\+\'|&(?i:apos|#0*39|#x0*27);|\')',
		);
	}
}

if ( ! function_exists( 'wi_webinar_id_placeholder_attr_regex' ) ) {
	/**
	 * Regex for `id=<quote><placeholder><quote>` across every builder escape form.
	 *
	 * The literal str_replace() pairs in
	 * {@see webinarignition_replace_wi_webinar_id_placeholders_in_content()} never match an escaped
	 * attribute, so an escaped `id=\"0\"` stayed `0` forever and the page lost its campaign. Groups:
	 * 1 = opening quote string, 2 = placeholder, 3 = closing quote string — both quotes captured
	 * verbatim so a caller can write them back byte-for-byte.
	 *
	 * @return string PCRE pattern.
	 */
	function wi_webinar_id_placeholder_attr_regex() {
		$quotes = wi_webinar_id_placeholder_quote_patterns();
		$either = $quotes['double'] . '|' . $quotes['single'];
		return '/id=(' . $either . ')(0|\[WEBINAR_ID\]|WEBINARID)(' . $either . ')/';
	}
}

if ( ! function_exists( 'wi_webinar_id_placeholder_quote_is_double' ) ) {
	/**
	 * True when a captured quote string resolves to a double quote (any escape form).
	 *
	 * Keeps opening/closing quotes in the same class while leaving the captured bytes untouched, so
	 * a builder's own escaping survives (write-preserving — no normalization of the content).
	 *
	 * @param string $quote Captured opening/closing quote string.
	 * @return bool
	 */
	function wi_webinar_id_placeholder_quote_is_double( $quote ) {
		$quotes = wi_webinar_id_placeholder_quote_patterns();
		return 1 === preg_match( '/^(?:' . $quotes['double'] . ')$/', (string) $quote );
	}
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

		// #Builder-Escape (write-preserving): also catch the escaped attribute forms above. Only the
		// placeholder text is swapped; the captured opening/closing quote strings (escape kind,
		// backslash count, HTML entity) are written back exactly as found, and the rest of the post
		// content is never touched — so a builder's own format (e.g. escaped JSON) survives.
		$replaced = preg_replace_callback(
			wi_webinar_id_placeholder_attr_regex(),
			static function ( $matches ) use ( $cid ) {
				$open  = (string) $matches[1];
				$close = (string) $matches[3];
				if ( wi_webinar_id_placeholder_quote_is_double( $open ) !== wi_webinar_id_placeholder_quote_is_double( $close ) ) {
					return $matches[0];
				}
				return 'id=' . $open . $cid . $close;
			},
			$content
		);
		if ( is_string( $replaced ) ) {
			$content = $replaced;
		}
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
			? __( 'WebinarIgnition: webinar grid (full layout on the live page)', 'webinar-ignition' )
			: __( 'WebinarIgnition: registration block (full layout on the live page)', 'webinar-ignition' );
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

if ( ! function_exists( 'webinarignition_elementor_owns_layout' ) ) {
	/**
	 * True only when Elementor actually holds a layout for this page.
	 *
	 * `_elementor_edit_mode = builder` is written the moment the Elementor editor is OPENED, even
	 * when the host changes nothing (measured 2026-09-13). Treating that alone as a takeover made WI
	 * abandon the landing template and show the "overwritten" rescue banner on a page the host only
	 * looked at. A real layout exists only when `_elementor_data` carries content (not empty / [] ).
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function webinarignition_elementor_owns_layout( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return false;
		}
		if ( 'builder' !== (string) get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
			return false;
		}
		$data = get_post_meta( $post_id, '_elementor_data', true );
		if ( is_array( $data ) ) {
			return ! empty( $data );
		}
		if ( ! is_string( $data ) ) {
			return false;
		}
		$data = trim( $data );
		return '' !== $data && '[]' !== $data && 'null' !== $data;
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
		if ( function_exists( 'webinarignition_elementor_owns_layout' ) && webinarignition_elementor_owns_layout( $post_id ) ) {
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
		if ( function_exists( 'webinarignition_elementor_owns_layout' ) && webinarignition_elementor_owns_layout( $post_id ) ) {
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
				// Nur Oxygen-eigene Werte. `_breakdance_document`, `breakdance_document` und
				// `_breakdance_page_settings` standen hier und machten aus einer Gutenberg-Seite
				// eine Oxygen-Seite, sobald Breakdance sie einmal angefasst hatte; sie gehören
				// Breakdance (unten). `ct_other_template` bleibt als Scan-Quelle, zählt aber nicht
				// als Besitz (Oxygen legt dort -1 ab, siehe wi_page_builder_owns_post()).
				'meta_keys'        => array( 'ct_builder_shortcodes', 'ct_builder_json', 'ct_other_template', '_oxygen_data' ),
				// Plugin-Dateien, über die dieser Builder installiert ist. Gelesen vom
				// Editor-Schutz (inc/wi-builder-deactivation-guard.php), damit das Ausschalten
				// dieses Plugins an genau diesem Builder erkannt wird. Nur belegte Namen:
				// `oxygen/plugin.php` liegt auf Staging, `oxygen/functions.php` steht in
				// wi_site_has_third_party_page_builder() in dieser Datei. Oxygen 6 unter anderem
				// Ordnernamen deckt die Klassenprüfung (OxyEl) im Schutz ab.
				'plugin_files'     => array( 'oxygen/plugin.php', 'oxygen/functions.php' ),
				// Laufzeitprüfung als Callable, weil Oxygen 6 sich anders meldet (gemessen am
				// 2026-11-11 auf Staging): Oxygen 4/5 setzen CT_VERSION, OXYGEN_VSB_VERSION und die
				// Klasse OxyEl, Oxygen 6.2.0 setzt keine davon, sondern `BREAKDANCE_MODE`.
				'active_check'     => 'wi_page_builder_oxygen_is_active',
				// Klassen für den Editor-Schutz (Reflection auf den Plugin-Ordner). Steht getrennt
				// von active_check, weil das jetzt ein Callable ist: so bleibt die Ordnermeldung
				// für Oxygen 4/5 erhalten, das unter anderem Ordnernamen liegen kann.
				'guard_classes'    => array( 'OxyEl' ),
			),
			'elementor' => array(
				'label'            => 'Elementor',
				'theme_runtime'    => 'theme_wrapped',
				'editor_query_key' => 'action',
				'editor_query_val' => 'elementor',
				// Elementor loads its canvas on `?elementor-preview=<id>`, not on the designer
				// URL. The canvas is the page's own template: no page template overrides it.
				'editor_canvas_keys'   => array( 'elementor-preview' ),
				'canvas_template'      => '',
				'post_id_keys'     => array( 'post' ),
				'meta_keys'        => array( '_elementor_data' ),
				'plugin_files'     => array( 'elementor/elementor.php' ),
				'active_check'     => array(
					'constants' => array( 'ELEMENTOR_VERSION' ),
					'classes'   => array( '\Elementor\Plugin' ),
				),
			),
			'thrive' => array(
				'label'         => 'Thrive Architect',
				'theme_runtime' => 'theme_wrapped',
				'post_id_keys'  => array( 'post', 'post_id' ),
				'meta_keys'     => array( '_tve_content', 'tve_updated_post', 'tve_landing_page' ),
				'plugin_files'  => array( 'thrive-visual-editor/thrive-visual-editor.php' ),
				// Belegt in wi_editor_is_active(): TVD_VERSION, Klasse Thrive_Architect,
				// Funktion tve_editor_init. TVE_EDITOR_VERSION steht nirgends im Repo.
				'active_check'  => array(
					'constants' => array( 'TVD_VERSION' ),
					'classes'   => array( 'Thrive_Architect' ),
					'functions' => array( 'tve_editor_init' ),
				),
			),
			'optimizepress' => array(
				// Parity with elementor/thrive: OptimizePress wraps the host theme (no themeless
				// stylesheet), so theme_runtime is theme_wrapped and native_theme stays empty.
				// Only op3_is_landing_page is a present-only truthy meta; op3_page_builder /
				// _optimizepress carry explicit no/N values the loose meta scan would misread.
				'label'            => 'OptimizePress',
				'theme_runtime'    => 'theme_wrapped',
				'editor_query_key' => 'op3editor',
				'editor_query_val' => '1',
				// The designer frame arrives as `?preview=true&aiEnableCheckShortcode=true` on
				// the page permalink, without op3editor. `aiEnableCheckShortcode` is that frame.
				// Its canvas is OptimizePress' own blank page: op-builder reads the page template
				// `op_builder_blank` in RegisterPageTemplates::viewTemplate() and renders
				// blank.php. A page template of WebinarIgnition inside the frame is the wrong
				// canvas ("issue with your editor").
				'editor_canvas_keys'   => array( 'aiEnableCheckShortcode' ),
				'canvas_template'      => 'op_builder_blank',
				'post_id_keys'     => array( 'post', 'post_id', 'id', 'page_id' ),
				'meta_keys'        => array( 'op3_is_landing_page' ),
				// OptimizePress 3 hat keinen festen Ordner in jeder Installation; der Schutz
				// erkennt es zusätzlich über OPBuilder\Providers\BuilderBootstrap (siehe
				// wi_list_active_page_builders()).
				'plugin_files'     => array( 'op-builder/op-builder.php', 'optimizepress/optimizepress.php' ),
				// Belegt im Repo: OP3_VERSION (wi_editor_is_active) und is_op3_page()
				// (webinarignition_post_built_with_layout_builder).
				'active_check'     => array(
					'constants' => array( 'OP3_VERSION' ),
					'functions' => array( 'is_op3_page' ),
				),
			),
			'breakdance' => array(
				'label'            => 'Breakdance',
				'theme_runtime'    => 'theme_disabled',
				'native_theme'      => 'oxygen-zero',
				'editor_query_key' => 'breakdance_iframe',
				'editor_query_val' => 'true',
				'post_id_keys'     => array( 'breakdance_open_document', 'post_id', 'id' ),
				// Breakdance legt seinen Baum in eigenen Schlüsseln ab. `_breakdance_document` und
				// `_breakdance_page_settings` standen vorher bei Oxygen und ließen eine gesunde
				// Gutenberg-Seite wie eine Oxygen-Seite aussehen.
				'meta_keys'        => array( '_breakdance_data', '_breakdance_document', 'breakdance_document', '_breakdance_page_settings', 'breakdance_page_settings' ),
				'plugin_files'     => array( 'breakdance/plugin.php' ),
				// Belegt in webinarignition_frontend_render_owned_by_page_builder():
				// Breakdance definiert __BREAKDANCE_VERSION. Eine Klassennahme
				// (\Breakdance\Breakdance) steht nirgends im Repo und wird deshalb nicht geraten.
				'active_check'     => array(
					'constants' => array( '__BREAKDANCE_VERSION' ),
				),
			),
			/*
			 * 2026-11-11: the four builders below were only known through ad-hoc checks (Divi in
			 * class.WebinarignitionManager, the other three not at all). One list, so every consumer
			 * of this registry (theme override, builder panel, participant-redirect guard) covers them.
			 * Their editor flag is a presence flag, see editor_query_presence in the resolver.
			 */
			'divi' => array(
				'label'                 => 'Divi',
				'theme_runtime'         => 'theme_wrapped',
				'editor_query_key'      => 'et_fb',
				'editor_query_presence' => true,
				'post_id_keys'          => array( 'post_id', 'post', 'id' ),
				'meta_keys'             => array( '_et_pb_use_builder', '_et_pb_old_content' ),
				'plugin_files'          => array( 'divi-builder/divi-builder.php' ),
			),
			'beaver' => array(
				'label'                 => 'Beaver Builder',
				'theme_runtime'         => 'theme_wrapped',
				'editor_query_key'      => 'fl_builder',
				'editor_query_presence' => true,
				'post_id_keys'          => array( 'post_id', 'post', 'id' ),
				'meta_keys'             => array( '_fl_builder_enabled', '_fl_builder_data', '_fl_builder_draft' ),
				'plugin_files'          => array( 'beaver-builder-lite-version/fl-builder.php', 'beaver-builder/fl-builder.php' ),
			),
			'wpbakery' => array(
				'label'                 => 'WPBakery Page Builder',
				'theme_runtime'         => 'theme_wrapped',
				'editor_query_key'      => 'vc_editable',
				'editor_query_presence' => true,
				'post_id_keys'          => array( 'post_id', 'post', 'id' ),
				'meta_keys'             => array( '_wpb_vc_js_status' ),
				'plugin_files'          => array( 'js_composer/js_composer.php' ),
			),
			'bricks' => array(
				'label'                 => 'Bricks',
				'theme_runtime'         => 'theme_wrapped',
				'editor_query_key'      => 'bricks',
				'editor_query_presence' => true,
				'post_id_keys'          => array( 'post_id', 'post', 'id' ),
				'meta_keys'             => array( '_bricks_page_content_2', '_bricks_page_header_2', '_bricks_page_footer_2' ),
				'plugin_files'          => array( 'bricks/bricks.php' ),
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
		// Per-request memo in $GLOBALS, the house pattern (see wi_live_over_closed_page_memo):
		// one request asks once, and a script can ask several requests inside one process by
		// unsetting the key. $_GET is constant within a real request, so the answer is too.
		$wi_memo_key = 'wi_builder_editor_context';
		// Recursion-guard: current_user_can('edit_post') -> map_meta_cap -> get_post
		// -> get_post_metadata filter (builder_editor_template_meta_stand_down) calls
		// this function again before the memo is set -> infinite recursion -> fatal.
		// Return null on re-entry; the outer call stores its answer.
		static $in_progress = false;

		if ( array_key_exists( $wi_memo_key, $GLOBALS ) ) {
			return $GLOBALS[ $wi_memo_key ];
		}
		if ( $in_progress ) {
			return null;
		}
		$in_progress = true;

		$result = null;
		foreach ( webinarignition_builder_runtime_registry() as $id => $builder ) {
			$wi_frame_hit = false;
			$wi_frame_pid = 0;

			// (1) The editor canvas. Every builder loads its canvas on its own query key
			// (`?elementor-preview=<id>`, `?aiEnableCheckShortcode=true`), and the designer URL
			// is not in that request. A numeric value names the page, so the canvas needs no
			// separate id list. Without this the canvas kept WebinarIgnition's page template
			// and showed the funnel shell instead of the builder's own canvas.
			foreach ( (array) ( $builder['editor_canvas_keys'] ?? array() ) as $wi_canvas_key ) {
				$wi_canvas_key = (string) $wi_canvas_key;
				if ( '' === $wi_canvas_key || ! isset( $_GET[ $wi_canvas_key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					continue;
				}
				$wi_canvas_val = sanitize_text_field( wp_unslash( $_GET[ $wi_canvas_key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( in_array( strtolower( $wi_canvas_val ), array( '', '0', 'false', 'off' ), true ) ) {
					continue;
				}
				if ( ctype_digit( $wi_canvas_val ) ) {
					$wi_frame_pid = (int) $wi_canvas_val;
				}
				$wi_frame_hit = true;
				break;
			}

			// (2) The designer URL. Presence flags carry no meaning (see below).
			if ( ! $wi_frame_hit && ! empty( $builder['editor_query_key'] ) ) {
				$key = (string) $builder['editor_query_key'];
				if ( ! isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					continue;
				}
				$val = sanitize_text_field( wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				/*
				 * Presence flags (2026-11-11): Divi (`et_fb`), Beaver (`fl_builder`), WPBakery
				 * (`vc_editable`) and Bricks (`bricks`) send the flag empty or with a short token
				 * the value of which carries no meaning. Only an explicit off counts as "not editing".
				 */
				if ( ! empty( $builder['editor_query_presence'] ) ) {
					if ( in_array( strtolower( (string) $val ), array( '0', 'false', 'off' ), true ) ) {
						continue;
					}
				} elseif ( '' === $val || ( isset( $builder['editor_query_val'] ) && (string) $builder['editor_query_val'] !== $val ) ) {
					continue;
				}
			} elseif ( ! $wi_frame_hit && 'thrive' === $id ) {
				$val = isset( $_GET['tve'] ) ? sanitize_text_field( wp_unslash( $_GET['tve'] ) ) : '';
				if ( 'true' !== $val && '1' !== $val ) {
					continue;
				}
			} elseif ( ! $wi_frame_hit ) {
				continue;
			}

			$post_id = $wi_frame_pid;
			if ( $post_id < 1 ) {
				foreach ( (array) ( $builder['post_id_keys'] ?? array() ) as $post_key ) {
					if ( isset( $_GET[ $post_key ] ) ) {
						$post_id = absint( wp_unslash( $_GET[ $post_key ] ) );
						break;
					}
				}
			}
			// Designer frames reach us on the page permalink, without a post id
			// (OptimizePress `?op3editor=1`, Divi `?et_fb=1`, Beaver `?fl_builder`).
			if ( $post_id < 1 ) {
				$post_id = (int) get_queried_object_id();
				if ( $post_id < 1 && isset( $GLOBALS['post'] ) && $GLOBALS['post'] instanceof WP_Post ) {
					$post_id = (int) $GLOBALS['post']->ID;
				}
			}
			if ( $post_id < 1 || ! get_post( $post_id ) ) {
				// Flag alone still stands down (prevents WI shortcodes/PHP noise in the designer).
				$result = array(
					'id'            => $id,
					'label'         => $builder['label'],
					'post_id'       => 0,
					'theme_runtime' => $builder['theme_runtime'],
					'native_theme'   => isset( $builder['native_theme'] ) ? (string) $builder['native_theme'] : '',
					'is_editor'     => true,
					'meta_keys'     => $builder['meta_keys'],
					'canvas_template' => isset( $builder['canvas_template'] ) ? (string) $builder['canvas_template'] : '',
				);
				break;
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
				'canvas_template' => isset( $builder['canvas_template'] ) ? (string) $builder['canvas_template'] : '',
			);
			break;
		}

		$in_progress = false;
		// Condition A (2026-11-16): a result without a page is not remembered. Before `wp` the
		// queried page is still unknown, so the first call only knows the flag. Remembering that
		// answer would leave every later call with post_id 0, and the page template comparison
		// then never matches the page the request asks for. Cheap to resolve twice, wrong to
		// remember once.
		if ( null === $result || (int) ( $result['post_id'] ?? 0 ) > 0 ) {
			$GLOBALS[ $wi_memo_key ] = $result;
		}
		return $result;
	}
}

if ( ! function_exists( 'webinarignition_builder_editor_canvas_for_post' ) ) {
	/**
	 * The page template an editor canvas needs for this page, or null when no canvas applies.
	 *
	 * One place decides the canvas (2026-11-16). The registry names the template per builder
	 * (`canvas_template`), so a new builder is one line, not a new special case. Three
	 * conditions keep the exception narrow:
	 *   1. only the page the request actually asks for (`get_queried_object_id()`),
	 *   2. only on the front end (not wp-admin, not AJAX, not REST, not an autosave),
	 *   3. only for a user who may edit that page. A frame flag alone is a query string any
	 *      guest can send, so it never changes the canvas.
	 *
	 * @param int $post_id Meta owner / page id.
	 * @return array{builder:string,canvas_template:string}|null
	 */
	function webinarignition_builder_editor_canvas_for_post( $post_id ) {
		// Re-entry guard: current_user_can('edit_post') -> map_meta_cap -> get_post ->
		// get_post_metadata -> this filter -> here again. The inner call answers null; the
		// outer call still decides.
		static $in_progress = false;

		$post_id = (int) $post_id;
		if ( $post_id < 1 || $in_progress ) {
			return null;
		}
		if ( is_admin() || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) ) {
			return null;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return null;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return null;
		}
		if ( $post_id !== (int) get_queried_object_id() ) {
			return null;
		}

		// The guard must be up before the capability call: that call is what re-enters.
		$in_progress = true;
		$can_edit    = function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' )
			&& wi_user_can_bypass_wi_funnel_guest_redirects( $post_id );
		$ctx         = $can_edit ? webinarignition_get_builder_editor_context() : null;
		$in_progress = false;
		if ( ! is_array( $ctx ) || (int) ( $ctx['post_id'] ?? 0 ) !== $post_id ) {
			return null;
		}
		return array(
			'builder'         => (string) ( $ctx['id'] ?? '' ),
			'canvas_template' => (string) ( $ctx['canvas_template'] ?? '' ),
		);
	}
}

if ( ! function_exists( 'webinarignition_is_builder_editor_request' ) ) {
	/**
	 * @return bool
	 */
	function webinarignition_is_builder_editor_request() {
		if ( isset( $_GET['op3editor'] ) && '1' === (string) wp_unslash( $_GET['op3editor'] ) ) {
			return true;
		}
		// WordPress core post preview (get_preview_post_link: ?preview_id=&preview_nonce=) is the
		// frame a page builder loads in its editor canvas. OptimizePress uses exactly that URL for
		// the live editor, so without this case the participant funnel took the frame over and the
		// builder reported "issue with your editor" (2026-11-14, Michael, thank-you page 437).
		// WI's own dashboard preview uses ?preview=true, so the two stay distinguishable.
		if ( ! empty( $_GET['preview_id'] ) && ! empty( $_GET['preview_nonce'] ) ) {
			return true;
		}
		// Same canvas, other URL shape: WordPress preview links for a published page are just
		// ?preview=true. The Referer names the editor (wp-admin post.php, the builder path, or the
		// builder flag), while WI's dashboard preview comes from the dashboard page. Measured
		// 2026-11-14: OptimizePress opens post.php?post=437&action=edit and loads
		// ?preview=true&aiEnableCheckShortcode=true in the designer frame.
		if ( isset( $_SERVER['HTTP_REFERER'] )
			&& ( ! empty( $_GET['preview'] ) || ! empty( $_GET['op3editor'] ) ) ) {
			$wi_builder_ref = (string) wp_unslash( $_SERVER['HTTP_REFERER'] );
			if ( preg_match( '#/wp-admin/post(-new)?\.php|/op-builder|op3editor#', $wi_builder_ref ) ) {
				return true;
			}
		}
		if ( function_exists( 'wi_is_optimizepress_builder_request' ) && wi_is_optimizepress_builder_request() ) {
			return true;
		}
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

if ( ! function_exists( 'webinarignition_frontend_render_owned_by_page_builder' ) ) {
	/**
	 * True when a page builder owns the current front-end render even though the viewed page
	 * carries no per-page builder meta. Oxygen/Breakdance commonly apply a layout through a
	 * shared Template (matched by conditions) or run themeless as the `oxygen-zero` stylesheet,
	 * so WI shortcodes render outside `the_content` and the per-page builder-meta gate misses.
	 * Used to still surface the admin "Link to campaign" box on the live page (never in the
	 * editor iframe, AJAX or REST, which have their own handling).
	 *
	 * @return bool
	 */
	function webinarignition_frontend_render_owned_by_page_builder() {
		if ( is_admin() ) {
			return false;
		}
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return false;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}
		// Oxygen 6 / Breakdance disable the host theme and serve the `oxygen-zero` stylesheet.
		if ( function_exists( 'get_stylesheet' ) ) {
			$sheet = (string) get_stylesheet();
			if ( '' !== $sheet ) {
				foreach ( webinarignition_builder_runtime_registry() as $builder ) {
					if ( ! empty( $builder['native_theme'] ) && $sheet === (string) $builder['native_theme'] ) {
						return true;
					}
				}
			}
		}
		// Classic Oxygen keeps the host theme but renders via its own template engine (CT_VERSION);
		// Breakdance defines __BREAKDANCE_VERSION. Either means the page body is not under the_content.
		if ( defined( 'CT_VERSION' ) || defined( '__BREAKDANCE_VERSION' ) ) {
			return true;
		}
		return false;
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

if ( ! function_exists( 'wi_page_builder_oxygen_is_active' ) ) {
	/**
	 * Läuft Oxygen im Moment, in beiden Linien?
	 *
	 * Oxygen 6 meldet sich über `BREAKDANCE_MODE` (gemessen am 2026-11-11 auf Staging:
	 * `wp-content/plugins/oxygen/plugin.php` Zeile 16 setzt
	 * `define( 'BREAKDANCE_MODE', 'oxygen' )`), und setzt die Kennungen von Oxygen 4/5 nicht:
	 * `CT_VERSION`, `OXYGEN_VSB_VERSION` und die Klasse `OxyEl` kommen in Oxygen 6.2.0 nirgends
	 * vor. Breakdance setzt dieselbe Konstante auf `breakdance`; deshalb zählt hier nur der Wert
	 * `oxygen`, und die alten Kennungen zählen nur, solange `BREAKDANCE_MODE` nicht gesetzt ist.
	 *
	 * @return bool
	 */
	function wi_page_builder_oxygen_is_active() {
		if ( defined( 'BREAKDANCE_MODE' ) ) {
			return 'oxygen' === strtolower( trim( (string) constant( 'BREAKDANCE_MODE' ) ) );
		}
		return defined( 'CT_VERSION' ) || defined( 'OXYGEN_VSB_VERSION' ) || class_exists( 'OxyEl' );
	}
}

if ( ! function_exists( 'wi_page_builder_is_active' ) ) {
	/**
	 * Ist der Page Builder im Moment eingeschaltet?
	 *
	 * Die eine Laufzeitprüfung, die das Urteil (wi_page_render_verdict) braucht: eine Seite kann
	 * ihren WI-Shortcode in `_oxygen_data` tragen, und solange Oxygen aus ist, sieht kein Besucher
	 * ein Formular. Die Quelle je Builder steht in der Registry unter `active_check`: ein Callable
	 * oder eine Liste aus Konstanten, Klassen und Funktionen; nur belegte Namen, keine geratenen.
	 *
	 * @param string $builder_id Registry-Schlüssel, z. B. oxygen.
	 * @return bool
	 */
	function wi_page_builder_is_active( $builder_id ) {
		$builder_id = (string) $builder_id;
		static $memo = array();
		if ( isset( $memo[ $builder_id ] ) ) {
			return $memo[ $builder_id ];
		}
		$active   = false;
		$registry = webinarignition_builder_runtime_registry();
		$check    = isset( $registry[ $builder_id ]['active_check'] ) ? $registry[ $builder_id ]['active_check'] : array();
		if ( is_callable( $check ) ) {
			$active = (bool) call_user_func( $check );
		} elseif ( is_array( $check ) ) {
			foreach ( (array) ( $check['constants'] ?? array() ) as $constant ) {
				if ( '' !== (string) $constant && defined( (string) $constant ) ) {
					$active = true;
					break;
				}
			}
			if ( ! $active ) {
				foreach ( (array) ( $check['classes'] ?? array() ) as $class_name ) {
					if ( '' !== (string) $class_name && class_exists( (string) $class_name ) ) {
						$active = true;
						break;
					}
				}
			}
			if ( ! $active ) {
				foreach ( (array) ( $check['functions'] ?? array() ) as $function_name ) {
					if ( '' !== (string) $function_name && function_exists( (string) $function_name ) ) {
						$active = true;
						break;
					}
				}
			}
		}
		/**
		 * Ein Builder, den wir nicht kennen, kann hier melden, dass er läuft.
		 *
		 * @param bool   $active     Ergebnis der Registry-Prüfung.
		 * @param string $builder_id Registry-Schlüssel.
		 */
		$active              = (bool) apply_filters( 'wi_page_builder_is_active', $active, $builder_id );
		$memo[ $builder_id ] = $active;
		return $active;
	}
}

if ( ! function_exists( 'wi_page_builder_owns_post' ) ) {
	/**
	 * Besitzt dieser Builder das Layout dieser Seite, also hat er echten Inhalt abgelegt?
	 *
	 * „Meta nicht leer" reicht nicht: Oxygen schreibt `ct_other_template = -1` auf Seiten, die es
	 * gar nicht gebaut hat, und ein einzelner Zahlenwert machte daraus eine Oxygen-Seite. Deshalb
	 * zählt je Builder nur sein Layout-Inhalt, geprüft mit
	 * webinarignition_oxygen_layout_meta_has_content() (leer, `[]`, `{}` und Leerraum fallen raus).
	 * `ct_other_template` ist ein Zeiger auf eine andere Vorlage, kein Layout, und zählt nicht.
	 *
	 * @param string $builder_id Registry-Schlüssel, z. B. oxygen.
	 * @param int    $post_id    Post ID.
	 * @return bool
	 */
	function wi_page_builder_owns_post( $builder_id, $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return false;
		}
		$has_content = function_exists( 'webinarignition_oxygen_layout_meta_has_content' )
			? 'webinarignition_oxygen_layout_meta_has_content'
			: static function ( $val ) {
				if ( is_array( $val ) ) {
					return ! empty( $val );
				}
				if ( ! is_string( $val ) || '' === trim( $val ) ) {
					return false;
				}
				$t = trim( $val );
				return ( '[]' !== $t && '{}' !== $t );
			};

		switch ( (string) $builder_id ) {
			case 'oxygen':
				foreach ( array( 'ct_builder_shortcodes', 'ct_builder_json', '_oxygen_data' ) as $key ) {
					if ( call_user_func( $has_content, get_post_meta( $post_id, $key, true ) ) ) {
						return true;
					}
				}
				return false;

			case 'breakdance':
				foreach ( array( '_breakdance_data', '_breakdance_document', 'breakdance_document', '_breakdance_page_settings', 'breakdance_page_settings' ) as $key ) {
					if ( call_user_func( $has_content, get_post_meta( $post_id, $key, true ) ) ) {
						return true;
					}
				}
				return false;

			case 'elementor':
				if ( function_exists( 'webinarignition_elementor_owns_layout' ) ) {
					return (bool) webinarignition_elementor_owns_layout( $post_id );
				}
				return call_user_func( $has_content, get_post_meta( $post_id, '_elementor_data', true ) );

			case 'thrive':
				// Nur echte Layout-Texte. `tcb_editor_enabled` und `tve_landing_page` sind
				// Schalter, keine Inhalte: sie stehen auch auf Seiten, die Thrive nur einmal
				// geöffnet hat, und dürften post_content nicht verdrängen.
				foreach ( array( '_tve_content', 'tve_updated_post' ) as $key ) {
					$val = get_post_meta( $post_id, $key, true );
					if ( is_string( $val ) && '' !== trim( $val ) ) {
						return true;
					}
				}
				return false;

			case 'optimizepress':
				$op3_builder = strtolower( trim( (string) get_post_meta( $post_id, 'op3_page_builder', true ) ) );
				if ( 'yes' === $op3_builder ) {
					return true;
				}
				$op3_landing = strtolower( trim( (string) get_post_meta( $post_id, 'op3_is_landing_page', true ) ) );
				return ( '' !== $op3_landing && '0' !== $op3_landing && 'no' !== $op3_landing );
		}

		// Unbekannter Builder: seine Registry-Schlüssel sind die einzige Auskunft, die wir haben.
		$registry = webinarignition_builder_runtime_registry();
		foreach ( (array) ( $registry[ (string) $builder_id ]['meta_keys'] ?? array() ) as $key ) {
			if ( call_user_func( $has_content, get_post_meta( $post_id, (string) $key, true ) ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_page_source_has_wi_marker' ) ) {
	/**
	 * Trägt dieser Text einen WebinarIgnition-Shortcode oder -Block?
	 *
	 * Dieselbe Erkennung wie WebinarIgnition_Theme_Manager::post_string_contains_wi_markup(), die
	 * privat ist. Sie steht hier öffentlich, weil das Urteil sie für jede Quelle braucht (Inhalt,
	 * Builder-Daten, Snapshot). `[wi_grid]` zählt mit: eine Seite mit Grid und ohne Block zeigt
	 * trotzdem WI-Inhalt.
	 *
	 * @param string $blob Roh-Text einer Quelle.
	 * @return bool
	 */
	function wi_page_source_has_wi_marker( string $blob ): bool {
		if ( '' === $blob ) {
			return false;
		}
		// Nur ein echter Shortcode zählt, nie eine bloße Erwähnung des Namens. Gemessen auf
		// Staging: Seite 861 trug den Text "wi_webinar_block" als Beschriftung, zeigte aber kein
		// Formular; die alte Fassung zählte den Text und meldete "Shows the form".
		// Erlaubt sind "[" mit optionalem Leerzeichen (Classic-Editor, eingefügtes HTML), die
		// maskierte Fassung "[[…" sowie die HTML- und JSON-Schreibweise der Klammer, wie sie
		// Builder beim Speichern erzeugen.
		return 1 === preg_match( '/(?:\[|&#91;|&#x5[bB];|\\\\u005[bB])\s*(?:wi_webinar_block|wi_grid)\b/i', $blob );
	}
}

if ( ! function_exists( 'wi_page_source_blobs' ) ) {
	/**
	 * Alle gespeicherten Texte einer Seite, in denen ein WI-Shortcode liegen kann.
	 *
	 * Eine Quelle, viele Leser: wi_page_sources() entscheidet damit über Marker, der Seiten-Prüfer
	 * sucht damit eine Kampagnen-ID in Builder-Daten, und die Edit-Notice holt sich dort die
	 * Kampagnen-IDs. Die Schlüssel sind die Quellen-IDs (`post_content`, `builder:<id>`,
	 * `meta:<key>`, `filter:<name>`), damit beide Funktionen dieselbe Sprache sprechen.
	 *
	 * `get_post_meta( …, true )` packt serialisierte Werte bereits aus; Arrays und Objekte werden
	 * für die Textsuche als JSON lesbar gemacht. Anführungszeichen werden einmal vereinheitlicht
	 * (wi_normalize_shortcode_quotes), damit jeder Vergleich gleich trifft.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string,string> Quelle => Text (leerer Text heißt: Quelle vorhanden, aber leer).
	 */
	function wi_page_source_blobs( $post_id ) {
		$post_id = (int) $post_id;
		$out     = array();
		if ( $post_id <= 0 ) {
			return $out;
		}
		// Ein Request liest dieselbe Seite mehrfach (Urteil, Anhänge-Liste, Checkliste). Die
		// Texte ändern sich dabei nicht; geschrieben wird nur `_wi_page_mode` und die
		// Danke-Markierung, und beide sind keine Quelle. Deshalb ein Memo je Post, das
		// wi_page_source_flush() nach einem echten Inhalts-Schreibvorgang leeren kann.
		// Der Schlüssel trägt die Blog-ID: im Multisite-Lauf teilen sich die Blogs dieselben
		// Post-IDs, und ein Memo ohne Blog-ID lieferte dem zweiten Blog die Texte des ersten.
		$memo_key = wi_page_memo_key( $post_id );
		if ( ! isset( $GLOBALS['wi_page_source_blobs_memo'] ) || ! is_array( $GLOBALS['wi_page_source_blobs_memo'] ) ) {
			$GLOBALS['wi_page_source_blobs_memo'] = array();
		}
		if ( isset( $GLOBALS['wi_page_source_blobs_memo'][ $memo_key ] ) ) {
			return $GLOBALS['wi_page_source_blobs_memo'][ $memo_key ];
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return $out;
		}
		// Der Seiteninhalt ist immer eine Quelle, auch wenn er leer ist: sonst könnte das Urteil
		// nicht sagen, dass dort nichts steht.
		$out['post_content'] = is_string( $post->post_content ) ? $post->post_content : '';

		foreach ( webinarignition_builder_runtime_registry() as $builder_id => $builder ) {
			$chunks = array();
			foreach ( (array) ( $builder['meta_keys'] ?? array() ) as $meta_key ) {
				$value = get_post_meta( $post_id, (string) $meta_key, true );
				if ( is_string( $value ) ) {
					if ( '' !== trim( $value ) ) {
						$chunks[] = $value;
					}
					continue;
				}
				if ( is_array( $value ) || is_object( $value ) ) {
					$encoded = wp_json_encode( $value );
					if ( is_string( $encoded ) && '' !== $encoded ) {
						$chunks[] = $encoded;
					}
				}
			}
			$out[ 'builder:' . (string) $builder_id ] = implode( "\n", $chunks );
		}

		// WI-eigener Gutenberg-Snapshot: die Layout-Wahrheit, auch wenn ein Builder den
		// post_content mit maskierten Shortcode-Anführungszeichen neu geschrieben hat.
		$snapshot = get_post_meta( $post_id, '_wi_gb_layout_snapshot', true );
		if ( is_string( $snapshot ) && '' !== trim( $snapshot ) ) {
			$out['meta:_wi_gb_layout_snapshot'] = $snapshot;
		} elseif ( is_array( $snapshot ) || is_object( $snapshot ) ) {
			$encoded = wp_json_encode( $snapshot );
			if ( is_string( $encoded ) && '' !== $encoded ) {
				$out['meta:_wi_gb_layout_snapshot'] = $encoded;
			}
		}

		// Dritte dürfen weitere Texte anmelden (derselbe Filter, den der Theme-Manager nutzt).
		$extra = apply_filters( 'wi_sc_markup_scan_strings', array(), $post_id );
		if ( is_array( $extra ) && ! empty( $extra ) ) {
			$merged = '';
			foreach ( $extra as $chunk ) {
				if ( is_string( $chunk ) && '' !== $chunk ) {
					$merged .= "\n" . $chunk;
				}
			}
			if ( '' !== $merged ) {
				$out['filter:wi_sc_markup_scan_strings'] = $merged;
			}
		}

		if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
			foreach ( $out as $source_id => $blob ) {
				$out[ $source_id ] = wi_normalize_shortcode_quotes( (string) $blob );
			}
		}
		$GLOBALS['wi_page_source_blobs_memo'][ $memo_key ] = $out;
		return $out;
	}
}

if ( ! function_exists( 'wi_page_memo_key' ) ) {
	/**
	 * Schlüssel für die Request-Memos in dieser Datei: Blog-ID und Post-ID.
	 *
	 * Im Multisite-Lauf haben zwei Blogs dieselben Post-IDs. Ein Memo, das nur die Post-ID kennt,
	 * gibt dem zweiten Blog die Texte und das Urteil des ersten. Ein Blog-Wechsel innerhalb eines
	 * Requests (switch_to_blog) ist damit ebenfalls abgedeckt.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	function wi_page_memo_key( $post_id ) {
		$blog_id = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		return $blog_id . ':' . (int) $post_id;
	}
}

if ( ! function_exists( 'wi_page_source_flush' ) ) {
	/**
	 * Memo von Quellen und Urteil leeren, nachdem eine Seite echten Inhalt bekommen hat.
	 *
	 * Das Urteil ist je Request gemerkt, weil es sonst je Zeile dreimal dieselben Meta-Werte läse.
	 * Schreibt ein Pfad innerhalb desselben Requests neuen Inhalt (der Danke-Pfad tut das), ist der
	 * gemerkte Stand veraltet und würde eine Seite als „ohne Formular" zeigen, die gerade eins
	 * bekommen hat.
	 *
	 * @param int $post_id Eine Seite, oder 0 für alle.
	 * @return void
	 */
	function wi_page_source_flush( $post_id = 0 ) {
		$post_id = (int) $post_id;
		if ( $post_id > 0 ) {
			$memo_key = wi_page_memo_key( $post_id );
			if ( isset( $GLOBALS['wi_page_source_blobs_memo'][ $memo_key ] ) ) {
				unset( $GLOBALS['wi_page_source_blobs_memo'][ $memo_key ] );
			}
			if ( isset( $GLOBALS['wi_page_render_verdict_memo'][ $memo_key ] ) ) {
				unset( $GLOBALS['wi_page_render_verdict_memo'][ $memo_key ] );
			}
			// Die Verknüpfung ist je Seite UND Kampagne gemerkt, deshalb hier über den Schlüssel.
			if ( isset( $GLOBALS['wi_page_link_state_memo'] ) && is_array( $GLOBALS['wi_page_link_state_memo'] ) ) {
				$prefix = $memo_key . ':';
				foreach ( array_keys( $GLOBALS['wi_page_link_state_memo'] ) as $key ) {
					if ( 0 === strpos( (string) $key, $prefix ) ) {
						unset( $GLOBALS['wi_page_link_state_memo'][ $key ] );
					}
				}
			}
			return;
		}
		$GLOBALS['wi_page_source_blobs_memo']   = array();
		$GLOBALS['wi_page_render_verdict_memo'] = array();
		$GLOBALS['wi_page_link_state_memo']     = array();
	}
}

if ( ! function_exists( 'wi_page_sources' ) ) {
	/**
	 * Alle Quellen einer Seite, geordnet: Seiteninhalt zuerst, dann je Builder eine Quelle.
	 *
	 * Je Builder eine Quelle (nicht je Meta-Schlüssel): `theme_runtime` und `active` gelten für den
	 * Builder, und die effektive Quelle im Urteil heißt `builder:oxygen`. Die Meta-Schlüssel des
	 * Builders stehen in der Registry und fließen alle in diese eine Quelle ein.
	 *
	 * @param int $post_id Post ID.
	 * @return array<int,array{id:string,label:string,has_marker:bool,active:bool,theme_runtime:string,builder:string,owns:bool}>
	 */
	function wi_page_sources( $post_id ) {
		$post_id = (int) $post_id;
		$out     = array();
		if ( $post_id <= 0 ) {
			return $out;
		}
		$blobs = wi_page_source_blobs( $post_id );
		if ( empty( $blobs ) ) {
			return $out;
		}

		$out[] = array(
			'id'            => 'post_content',
			'label'         => _x( 'Page content', 'admin_ui', 'webinar-ignition' ),
			'has_marker'    => wi_page_source_has_wi_marker( (string) ( $blobs['post_content'] ?? '' ) ),
			'active'        => true,
			'theme_runtime' => '',
			'builder'       => '',
			'owns'          => '' !== trim( (string) ( $blobs['post_content'] ?? '' ) ),
		);

		foreach ( webinarignition_builder_runtime_registry() as $builder_id => $builder ) {
			$blob   = (string) ( $blobs[ 'builder:' . (string) $builder_id ] ?? '' );
			$out[] = array(
				'id'            => 'builder:' . (string) $builder_id,
				'label'         => (string) ( $builder['label'] ?? $builder_id ),
				'has_marker'    => wi_page_source_has_wi_marker( $blob ),
				'active'        => wi_page_builder_is_active( (string) $builder_id ),
				'theme_runtime' => (string) ( $builder['theme_runtime'] ?? '' ),
				'builder'       => (string) $builder_id,
				// owns = der Builder hält ein echtes Layout für diese Seite (nicht: er hält den
				// Shortcode, und nicht: irgendein Meta-Wert ist gesetzt).
				'owns'          => wi_page_builder_owns_post( (string) $builder_id, $post_id ),
			);
		}

		$extra_labels = array(
			'meta:_wi_gb_layout_snapshot'      => _x( 'Saved layout snapshot', 'admin_ui', 'webinar-ignition' ),
			'filter:wi_sc_markup_scan_strings' => _x( 'Markup added by a plugin', 'admin_ui', 'webinar-ignition' ),
		);
		foreach ( $extra_labels as $source_id => $label ) {
			if ( ! isset( $blobs[ $source_id ] ) ) {
				continue;
			}
			$out[] = array(
				'id'            => $source_id,
				'label'         => $label,
				'has_marker'    => wi_page_source_has_wi_marker( (string) $blobs[ $source_id ] ),
				'active'        => true,
				'theme_runtime' => '',
				'builder'       => '',
				'owns'          => false,
			);
		}

		return $out;
	}
}

if ( ! function_exists( 'wi_page_renders_by_wi_template' ) ) {
	/**
	 * Rendert WebinarIgnition diese Seite selbst, ohne Shortcode im Inhalt?
	 *
	 * Manche Seiten brauchen keinen Marker: das Legacy-HC-Template (`legacy_hc`) baut die
	 * Registrierungsseite komplett, und das WI-Registrierungs-Template
	 * (`templates/registration/page-webinar-registration.php`) tut dasselbe. Beides ist Rendern,
	 * nur nicht durch einen Shortcode.
	 *
	 * Gemessen auf Staging am 2026-11-11: Seite 93 (Kampagne 8, `webinar_status = published`)
	 * trägt keinen Shortcode, `wi_page_render_plan()` meldet `legacy_hc`/`hc_lp`, und das Frontend
	 * liefert 2 Formulare mit 8 `wi_`-Feldern. Das Urteil sagte „kein Formular" und hätte damit
	 * eine laufende Registrierungsseite für kaputt erklärt.
	 *
	 * Ein Builder, der ein eigenes Layout hält, gewinnt nicht hier: dann rendert der Builder, und
	 * ob dort ein Formular steht, sagt das Urteil über seine Quellen.
	 *
	 * **Anfrageunabhängig (Prüfbericht 2026-11-11, Fund 2).** Diese Antwort entscheidet über die
	 * *Adresse*, an die Teilnehmer geschickt werden (Auslieferungs-Routing in `inc/lp/wi-router.php`).
	 * Sie darf deshalb nicht davon abhängen, ob gerade `?live`, `?replay` oder `?console` in der
	 * Anfrage steht: sonst liefert dieselbe Kampagne je nach Aufruf eine andere Adresse, und ein Gast
	 * auf der echten Registrierungsseite wird während einer Raum-Anfrage weggeleitet.
	 *   - `pipeline` `legacy_hc` ist eine Eigenschaft der Seite (Kampagnentyp, Modus, Riegel), nicht
	 *     der Anfrage. `is_room_request` ändert nur den Renderer und wird hier deshalb ignoriert.
	 *   - Der Renderer `wi_reg_shell` hängt an `webinarignition_wi_landing_should_render_reg_shell()`,
	 *     die drei Anfrage-Tore (`?replay`, Konsole, Live-Flags) trägt. Hier wird sie mit
	 *     `$ignore_request = true` gefragt; die Tore bleiben für den echten Rendering-Pfad scharf.
	 *   - Danke- und Closed-Seiten sind keine Registrierungsseite, auch wenn WI sie rendert: sie
	 *     zeigen die Danke-Oberfläche, nicht das Formular.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function wi_page_renders_by_wi_template( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || ! function_exists( 'wi_page_render_plan' ) ) {
			return false;
		}
		// Reentrancy: `wi_page_render_plan()` zieht über Modus und Rollen wieder in Auflösungen,
		// die dieses Urteil fragen können. Die zweite Frage derselben Seite antwortet „nein" und
		// beendet damit den Kreis; die äußere Frage beantwortet sie vollständig.
		if ( ! empty( $GLOBALS['wi_page_wi_template_stack'][ $post_id ] ) ) {
			return false;
		}
		$GLOBALS['wi_page_wi_template_stack'][ $post_id ] = true;
		$plan = wi_page_render_plan( $post_id );
		unset( $GLOBALS['wi_page_wi_template_stack'][ $post_id ] );
		if ( ! is_array( $plan ) ) {
			return false;
		}
		// Die Legacy-Pipeline ist abgeschaltet: dann sagt dieser Plan nichts über das Formular.
		if ( ! empty( $plan['hc_disabled'] ) ) {
			return false;
		}
		if ( ! empty( $plan['builder_outside_content'] ) ) {
			return false;
		}
		// Rolle: Danke und Closed zeigen die Danke-Oberfläche, nie das Formular. Eine Raum-Seite
		// zählt nur dann nicht, wenn WI dort auch nicht die Legacy-Pipeline fährt: im HC-Einseiter
		// IST die Raum-Seite die Anmeldeseite, und `legacy_hc` rendert das Formular darauf
		// (Prüfberichte 2026-11-11, Fund 2 / Opus-Punkt 5).
		$wi_reg_plan_pipeline = (string) ( $plan['pipeline'] ?? '' );
		if ( function_exists( 'wi_page_role' ) ) {
			$wi_reg_plan_role = (string) wi_page_role( $post_id );
			if ( 'thankyou' === $wi_reg_plan_role || 'closed' === $wi_reg_plan_role ) {
				return false;
			}
			if ( 'room' === $wi_reg_plan_role && 'legacy_hc' !== $wi_reg_plan_pipeline ) {
				return false;
			}
		}
		if ( 'legacy_hc' === $wi_reg_plan_pipeline ) {
			return true;
		}
		// Zweiter Weg: das WI-Registrierungs-Template. Dieselben drei Bedingungen, die auch der
		// Render-Plan für `wi_reg_shell` prüft, nur ohne die Anfrage-Tore.
		if ( ! in_array( (string) ( $plan['theme_category'] ?? '' ), array( 'classic_gb', 'classic_no_gb' ), true ) ) {
			return false;
		}
		if ( empty( $plan['has_wi_template'] ) || ! function_exists( 'webinarignition_wi_landing_should_render_reg_shell' ) ) {
			return false;
		}
		$campaign_id = function_exists( 'wi_page_render_plan_resolve_campaign_id' )
			? (int) wi_page_render_plan_resolve_campaign_id( $post_id )
			: 0;
		return (bool) webinarignition_wi_landing_should_render_reg_shell( $post_id, $campaign_id, '', true );
	}
}

if ( ! function_exists( 'wi_page_render_verdict' ) ) {
	/**
	 * Das Urteil: sieht ein Besucher auf dieser Seite ein WebinarIgnition-Formular?
	 *
	 * Drei Begriffe steckten bisher in einem Häkchen: verknüpft, aktiv, rendert. Diese Funktion
	 * beantwortet nur die letzte Frage, für jede Seite und ohne Kampagne. Sie liest ausschließlich
	 * vorhandene Daten (Post, Meta) und merkt sich das Ergebnis je Post für den laufenden Request.
	 *
	 * Regeln:
	 * - Ein `theme_disabled`-Builder (Oxygen, Breakdance), der die Seite besitzt und eingeschaltet
	 *   ist, gewinnt: er rendert die Seite, `post_content` wird nicht ausgegeben.
	 * - Ist er aus, rendert `post_content` (die normale Theme-Ausgabe).
	 * - Ein `theme_wrapped`-Builder (Elementor, Thrive, OptimizePress) gewinnt nur, wenn er
	 *   eingeschaltet ist und seine Daten den Marker tragen; sonst entscheidet `post_content`.
	 * - `renders` ist die Sperre für „Aktiv". `state` ist nur das Etikett: eine Draft-Seite bleibt
	 *   `draft`, auch wenn sie rendern könnte.
	 *
	 * @param int $post_id Post ID.
	 * @return array{renders:bool,state:string,source:string,source_label:string,needs:string,markers:string[],wp_status:string}
	 */
	function wi_page_render_verdict( $post_id ) {
		$post_id = (int) $post_id;
		if ( ! isset( $GLOBALS['wi_page_render_verdict_memo'] ) || ! is_array( $GLOBALS['wi_page_render_verdict_memo'] ) ) {
			$GLOBALS['wi_page_render_verdict_memo'] = array();
		}
		$memo_key = wi_page_memo_key( $post_id );
		if ( isset( $GLOBALS['wi_page_render_verdict_memo'][ $memo_key ] ) ) {
			return $GLOBALS['wi_page_render_verdict_memo'][ $memo_key ];
		}

		$out = array(
			'renders'      => false,
			'state'        => 'gone',
			'source'       => '',
			'source_label' => '',
			'needs'        => '',
			'markers'      => array(),
			'wp_status'    => '',
		);

		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post instanceof WP_Post ) {
			$GLOBALS['wi_page_render_verdict_memo'][ $memo_key ] = $out;
			return $out;
		}

		$wp_status        = (string) $post->post_status;
		$out['wp_status'] = $wp_status;

		$sources      = wi_page_sources( $post_id );
		$markers      = array();
		$content_src  = null;
		$content_has  = false;
		$disabled_on  = null; // theme_disabled, besitzt die Seite, ist an.
		$disabled_off = null; // theme_disabled, besitzt die Seite, ist aus.
		$wrapped_on   = null; // theme_wrapped, an, Daten tragen den Marker.
		$wrapped_owned = null; // theme_wrapped, an, besitzt die Seite, aber ohne Marker in den Daten.
		foreach ( $sources as $source ) {
			if ( ! empty( $source['has_marker'] ) ) {
				$markers[] = (string) $source['id'];
			}
			if ( 'post_content' === $source['id'] ) {
				$content_src = $source;
				$content_has = ! empty( $source['has_marker'] );
				continue;
			}
			if ( '' === (string) $source['builder'] || empty( $source['owns'] ) ) {
				continue;
			}
			$is_disabled_runtime = ( 'theme_disabled' === (string) $source['theme_runtime'] );
			if ( $is_disabled_runtime ) {
				if ( ! empty( $source['active'] ) ) {
					if ( null === $disabled_on ) {
						$disabled_on = $source;
					}
				} elseif ( null === $disabled_off ) {
					$disabled_off = $source;
				}
				continue;
			}
			if ( empty( $source['active'] ) ) {
				continue;
			}
			if ( ! empty( $source['has_marker'] ) ) {
				if ( null === $wrapped_on ) {
					$wrapped_on = $source;
				}
			} elseif ( null === $wrapped_owned ) {
				// Elementor, Thrive und OptimizePress legen ihren Inhalt über den Theme-Inhalt.
				// Hält ein eingeschalteter Builder ein echtes Layout für diese Seite, gibt er
				// post_content nicht aus: dann rendert die Seite ohne Formular, und `ok` über
				// post_content wäre eine Lüge (Fund 4).
				$wrapped_owned = $source;
			}
		}

		$winner = null;

		if ( null !== $disabled_on ) {
			// Der Builder rendert die Seite; post_content kommt nicht zum Zug.
			if ( ! empty( $disabled_on['has_marker'] ) ) {
				$winner = $disabled_on;
			}
		} elseif ( null !== $wrapped_on ) {
			$winner = $wrapped_on;
		} elseif ( $content_has && null !== $content_src && null === $wrapped_owned ) {
			$winner = $content_src;
		}

		if ( null !== $winner ) {
			$out['renders']      = true;
			$out['state']        = 'ok';
			$out['source']       = (string) $winner['id'];
			$out['source_label'] = (string) $winner['label'];
		} elseif ( wi_page_renders_by_wi_template( $post_id ) ) {
			// Zweiter Weg zum Formular: WI rendert die Seite selbst (Legacy-HC oder das
			// WI-Registrierungs-Template). Diese Seiten tragen keinen Shortcode und wurden
			// vorher als „kein Formular" gemeldet, obwohl Teilnehmer dort eins sehen.
			$out['renders']      = true;
			$out['state']        = 'ok';
			$out['source']       = 'wi_template';
			$out['source_label'] = _x( 'WebinarIgnition template', 'admin_ui', 'webinar-ignition' );
		} else {
			// Kein Rendern: liegt der Shortcode in einem ausgeschalteten Builder?
			$off_builder = null;
			foreach ( $sources as $source ) {
				if ( '' === (string) $source['builder'] || empty( $source['has_marker'] ) || ! empty( $source['active'] ) ) {
					continue;
				}
				$off_builder = $source;
				break;
			}
			if ( null !== $off_builder ) {
				$out['state']        = 'editor_off';
				$out['needs']        = (string) $off_builder['label'];
				$out['source']       = (string) $off_builder['id'];
				$out['source_label'] = (string) $off_builder['label'];
			} else {
				$out['state'] = 'no_shortcode';
				$owner        = null !== $disabled_on ? $disabled_on : $disabled_off;
				if ( null === $owner && null !== $wrapped_owned ) {
					// Ein eingeschalteter Builder hält das Layout, nur ohne Formular: dann sagt
					// die Zeile, wer die Seite rendert, statt auf post_content zu zeigen.
					$owner = $wrapped_owned;
				}
				if ( null !== $owner ) {
					$out['source']       = (string) $owner['id'];
					$out['source_label'] = (string) $owner['label'];
				} else {
					$out['source']       = 'post_content';
					$out['source_label'] = null !== $content_src ? (string) $content_src['label'] : '';
				}
			}
		}

		$out['markers'] = $markers;

		// Das Etikett: Draft bleibt Draft. `renders` sagt weiter, ob die Seite es könnte.
		if ( 'publish' !== $wp_status ) {
			$out['state'] = 'draft';
		}

		$GLOBALS['wi_page_render_verdict_memo'][ $memo_key ] = $out;
		return $out;
	}
}

if ( ! function_exists( 'wi_page_link_state' ) ) {
	/**
	 * Wie hängt diese Seite an dieser Kampagne?
	 *
	 * `selected`   steht in custom_registration_page
	 * `default`    ist nur default_registration_page
	 * `both`       beides
	 * `thankyou`   ist die Danke-Seite der Kampagne
	 * `meta_only`  steht in keiner Auswahl, trägt aber noch webinarignitionx_webinar_id
	 * `none`       kein Bezug
	 *
	 * Ohne Kampagne ($campaign_id = 0) bleibt nur der Meta-Bezug, damit die Funktion auch dort
	 * antwortet, wo keine Kampagne geladen ist.
	 *
	 * @param int         $post_id     Page ID.
	 * @param int         $campaign_id Kampagnen-ID, 0 erlaubt.
	 * @param object|null $webinar_data Optional geladene Kampagne (spart get_option je Zeile).
	 * @return array{link:string,in_selection:bool,is_default:bool,meta_campaign:int}
	 */
	function wi_page_link_state( $post_id, $campaign_id, $webinar_data = null ) {
		$post_id     = (int) $post_id;
		$campaign_id = (int) $campaign_id;
		if ( ! isset( $GLOBALS['wi_page_link_state_memo'] ) || ! is_array( $GLOBALS['wi_page_link_state_memo'] ) ) {
			$GLOBALS['wi_page_link_state_memo'] = array();
		}
		$memo_key = wi_page_memo_key( $post_id ) . ':' . $campaign_id;
		if ( isset( $GLOBALS['wi_page_link_state_memo'][ $memo_key ] ) ) {
			return $GLOBALS['wi_page_link_state_memo'][ $memo_key ];
		}

		$out = array(
			'link'          => 'none',
			'in_selection'  => false,
			'is_default'    => false,
			'meta_campaign' => 0,
		);
		if ( $post_id <= 0 ) {
			$GLOBALS['wi_page_link_state_memo'][ $memo_key ] = $out;
			return $out;
		}

		$meta                   = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		$out['meta_campaign']   = $meta;
		$in_selection           = false;
		$is_default             = false;
		$is_thankyou            = false;

		if ( $campaign_id > 0 ) {
			$data = $webinar_data;
			if ( ! is_object( $data ) ) {
				$data = get_option( 'webinarignition_campaign_' . $campaign_id );
				if ( is_array( $data ) ) {
					$data = json_decode( wp_json_encode( $data ), false );
				}
			}
			if ( is_object( $data ) ) {
				$linked       = isset( $data->custom_registration_page )
					? array_values( array_filter( array_map( 'intval', (array) $data->custom_registration_page ) ) )
					: array();
				$in_selection = in_array( $post_id, $linked, true );
				$is_default   = isset( $data->default_registration_page ) && (int) $data->default_registration_page === $post_id;
				$is_thankyou  = isset( $data->custom_thankyou_page ) && (int) $data->custom_thankyou_page === $post_id;
				if ( ! $is_thankyou && function_exists( 'wi_page_is_expected_secondary_thankyou_for_campaign' ) ) {
					$is_thankyou = (bool) wi_page_is_expected_secondary_thankyou_for_campaign( $post_id, $campaign_id );
				}
			}
		}

		$out['in_selection'] = $in_selection;
		$out['is_default']   = $is_default;

		if ( $in_selection && $is_default ) {
			$out['link'] = 'both';
		} elseif ( $in_selection ) {
			$out['link'] = 'selected';
		} elseif ( $is_default ) {
			$out['link'] = 'default';
		} elseif ( $is_thankyou ) {
			$out['link'] = 'thankyou';
		} elseif ( $meta > 0 ) {
			$out['link'] = 'meta_only';
		}

		$GLOBALS['wi_page_link_state_memo'][ $memo_key ] = $out;
		return $out;
	}
}

if ( ! function_exists( 'wi_campaign_funnel_step_page_ids' ) ) {
	/**
	 * Welche Seiten bedienen für DIESE Kampagne einen anderen Funnel-Schritt?
	 *
	 * Nur Felder der Kampagne selbst: Raum (`custom_webinar_page`), Danke
	 * (`custom_thankyou_page`, plus die kanonische Auflösung) und Ended/Closed
	 * (`custom_closed_page`). Einmal je Kampagne und Request, weil die Zeilen-Schleife des Panels
	 * sonst je Seite dieselbe Auflösung anstieße.
	 *
	 * @param int $campaign_id Kampagnen-ID.
	 * @return int[] Page IDs.
	 */
	function wi_campaign_funnel_step_page_ids( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id < 1 ) {
			return array();
		}
		if ( ! isset( $GLOBALS['wi_campaign_funnel_step_page_ids_memo'] ) || ! is_array( $GLOBALS['wi_campaign_funnel_step_page_ids_memo'] ) ) {
			$GLOBALS['wi_campaign_funnel_step_page_ids_memo'] = array();
		}
		if ( isset( $GLOBALS['wi_campaign_funnel_step_page_ids_memo'][ $campaign_id ] ) ) {
			return (array) $GLOBALS['wi_campaign_funnel_step_page_ids_memo'][ $campaign_id ];
		}

		$data = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( is_array( $data ) ) {
			$data = json_decode( wp_json_encode( $data ), false );
		}
		$ids = array();
		if ( is_object( $data ) ) {
			foreach ( array( 'custom_webinar_page', 'custom_thankyou_page', 'custom_closed_page' ) as $field ) {
				if ( ! empty( $data->{$field} ) ) {
					$ids[] = (int) $data->{$field};
				}
			}
			if ( function_exists( 'wi_resolve_campaign_thankyou_page_id' ) ) {
				$ty = (int) wi_resolve_campaign_thankyou_page_id( $data );
				if ( $ty > 0 ) {
					$ids[] = $ty;
				}
			}
		}
		$ids = array_values( array_unique( array_filter( $ids ) ) );

		$GLOBALS['wi_campaign_funnel_step_page_ids_memo'][ $campaign_id ] = $ids;
		return $ids;
	}
}

if ( ! function_exists( 'wi_page_serves_another_funnel_step' ) ) {
	/**
	 * Trägt diese Seite eine Kampagnen-Markierung, weil sie einen anderen Schritt bedient?
	 *
	 * Gemessen auf Staging (2026-11-10): acht Seiten (1189, 1190, 1241, 1705 bis 1710, „… High-Capacity
	 * Room") tragen nur `webinarignitionx_webinar_id`, stehen in keiner Auswahl und sind trotzdem
	 * keine Reste: der Raum, die Danke-Seite und die Closed-Seite hängen über genau dieses Meta an
	 * der Kampagne (wi_try_standalone_modern_room_funnel_for_post liest es). Ein Detach löschte die
	 * Raum-Bindung. Deshalb sind diese Rollen von „Meta-Rest" ausgenommen.
	 *
	 * Zwei Fragen, zwei Antworten (Fund 6, dritter Durchgang):
	 *
	 * - **Mit Kampagne** (`$campaign_id > 0`, der Detach-Zweig): ist die Seite FÜR DIESE Kampagne
	 *   ein anderer Schritt? Nur dann darf ein Detach nicht löschen. Die Rolle allein genügt hier
	 *   nicht: `_wi_primary_surface = 'reg'` lässt `wi_page_role()` „registration" melden, auch wenn
	 *   die Seite der Raum ist. Deshalb zählen die Kampagnen-Felder (Raum, Danke, Closed) und die
	 *   Seiten-Marken, die zusammen mit der Kampagnen-Marke gelten.
	 * - **Ohne Kampagne** (`$campaign_id = 0`, der Stale-Block): ist die Seite überhaupt ein
	 *   Funnel-Schritt? Dort geht es nur um „diese Seite ist ein Rest", also bleibt es global bei
	 *   Rolle und Marken.
	 *
	 * Eine Seite, die diese Kampagne selbst als Registrierungsseite führt, ist nie eine Sperre:
	 * ein HC-Onepager ist Registrierung UND Raum, und die Auswahl der Kampagne entscheidet, nicht
	 * eine Rollen-Heuristik (nicht `wi_page_role_blocks_registration_use()`).
	 *
	 * @param int $page_id     Page ID.
	 * @param int $campaign_id Kampagnen-ID, 0 für die globale Frage.
	 * @return bool
	 */
	function wi_page_serves_another_funnel_step( $page_id, $campaign_id = 0 ) {
		$page_id     = (int) $page_id;
		$campaign_id = (int) $campaign_id;
		if ( $page_id < 1 ) {
			return false;
		}

		if ( $campaign_id > 0 ) {
			$data = get_option( 'webinarignition_campaign_' . $campaign_id );
			if ( is_array( $data ) ) {
				$data = json_decode( wp_json_encode( $data ), false );
			}
			// Die Auswahl dieser Kampagne gewinnt: steht die Seite drin, ist sie hier eine
			// Registrierungsseite, auch wenn sie zusätzlich den Raum trägt.
			if ( is_object( $data ) && ! empty( $data->custom_registration_page ) ) {
				$selected = array_values( array_filter( array_map( 'intval', (array) $data->custom_registration_page ) ) );
				if ( in_array( $page_id, $selected, true ) ) {
					return false;
				}
			}
			if ( in_array( $page_id, wi_campaign_funnel_step_page_ids( $campaign_id ), true ) ) {
				return true;
			}
			// Marken auf der Seite selbst, die nur mit der Marke dieser Kampagne gelten.
			$owner = (int) get_post_meta( $page_id, 'webinarignitionx_webinar_id', true );
			if ( $owner < 1 ) {
				$owner = (int) get_post_meta( $page_id, 'webinarignitionx_meta_box_select', true );
			}
			if ( $owner === $campaign_id ) {
				if ( '1' === (string) get_post_meta( $page_id, '_wi_high_capacity_gb_room', true ) ) {
					return true;
				}
				// Der Wert ist die Kampagnen-ID des Raums, nicht ein Häkchen.
				if ( (int) get_post_meta( $page_id, '_wi_gb_modern_room_edit_page', true ) === $campaign_id ) {
					return true;
				}
				$ty_meta = get_post_meta( $page_id, 'webinarignition_thank_you_page', true );
				if ( 'yes' === (string) $ty_meta || '1' === (string) $ty_meta || 1 === (int) $ty_meta ) {
					return true;
				}
				if ( 'yes' === (string) get_post_meta( $page_id, 'webinarignition_live_over_closed_page', true ) ) {
					return true;
				}
			}
			if ( function_exists( 'wi_live_over_is_closed_wp_page' ) && wi_live_over_is_closed_wp_page( $page_id, $campaign_id ) ) {
				return true;
			}
			return false;
		}

		if ( function_exists( 'wi_page_role' ) ) {
			$role = (string) wi_page_role( $page_id );
			if ( in_array( $role, array( 'thankyou', 'closed', 'room' ), true ) ) {
				return true;
			}
		}
		foreach ( array( '_wi_high_capacity_gb_room', '_wi_gb_modern_room_edit_page' ) as $room_key ) {
			$room_val = get_post_meta( $page_id, $room_key, true );
			if ( '' !== (string) $room_val && '0' !== (string) $room_val ) {
				return true;
			}
		}
		$ty_meta = get_post_meta( $page_id, 'webinarignition_thank_you_page', true );
		if ( 'yes' === (string) $ty_meta || '1' === (string) $ty_meta || 1 === (int) $ty_meta ) {
			return true;
		}
		if ( 'yes' === (string) get_post_meta( $page_id, 'webinarignition_live_over_closed_page', true ) ) {
			return true;
		}
		return false;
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
			|| ( function_exists( 'wi_webinar_id_placeholder_attr_regex' )
				&& 1 === preg_match( wi_webinar_id_placeholder_attr_regex(), $content ) );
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
		if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
			$shortcode = wi_normalize_shortcode_quotes( $shortcode ); // #Builder-Escape.
		}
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

if ( ! function_exists( 'wi_enqueue_wi_shortcode_editor_placeholder_script' ) ) {
	/**
	 * Load the editor-only JS that shows a WI placeholder for core/shortcode
	 * blocks in the block editor canvas.
	 *
	 * The Gutenberg canvas renders core/shortcode with its own JS UI and never
	 * calls the PHP render pipeline, so a render_block filter cannot reach it.
	 * WI shortcode blocks all read just "Shortcode" in the editor, so the host
	 * cannot tell which block is which. This script appends the same grey WI card
	 * PHP uses below each WI shortcode block, keeping the block editable.
	 *
	 * @return void
	 */
	function wi_enqueue_wi_shortcode_editor_placeholder_script() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! method_exists( $screen, 'is_block_editor' ) || ! $screen->is_block_editor() ) {
			return;
		}
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $post_id < 1 ) {
			return;
		}
		$content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		if ( false === stripos( $content, 'wi_webinar_block' ) ) {
			return;
		}
		$js_rel = 'assets/wi-shortcode-editor-placeholder.js';
		$ver = function_exists( 'wi_fingerprint_asset_version' )
			? wi_fingerprint_asset_version( $js_rel )
			: ( defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1.0' );
		wp_enqueue_script(
			'wi-shortcode-editor-placeholder',
			WEBINARIGNITION_URL . $js_rel,
			array( 'wp-hooks', 'wp-compose', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n' ),
			$ver,
			true
		);
		wp_localize_script(
			'wi-shortcode-editor-placeholder',
			'wiScPlaceholderText',
			array(
				'label' => __( 'WebinarIgnition: registration block (full layout on the live page)', 'webinar-ignition' ),
			)
		);
	}
	add_action( 'enqueue_block_editor_assets', 'wi_enqueue_wi_shortcode_editor_placeholder_script', 40 );
}

if ( ! function_exists( 'wi_clear_stale_elementor_mode_on_gutenberg_load' ) ) {
	/**
	 * Drop a stale Elementor edit mode when a WI page without an Elementor layout
	 * is opened in the Gutenberg editor.
	 *
	 * Elementor writes `_elementor_edit_mode = builder` the moment its editor is
	 * opened, even when the host builds nothing (`_elementor_data` stays empty).
	 * Its Gutenberg integration then treats the page as Elementor-built and hides
	 * the whole block canvas, so a WI page the host only looked at once in Elementor
	 * can no longer be edited in Gutenberg — the shortcodes vanish from the canvas.
	 *
	 * WI already treats that state as "no Elementor layout"
	 * ({@see webinarignition_elementor_owns_layout()}); this brings Elementor in line
	 * by removing the two stale keys. Reversible: opening Elementor again re-writes
	 * them. Runs at priority 5 so Elementor's own `enqueue_block_editor_assets`
	 * (priority 10) already sees the clean state on the very first load.
	 *
	 * @return void
	 */
	function wi_clear_stale_elementor_mode_on_gutenberg_load() {
		if ( ! function_exists( 'get_current_screen' ) || ! function_exists( 'webinarignition_elementor_owns_layout' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! method_exists( $screen, 'is_block_editor' ) || ! $screen->is_block_editor() ) {
			return;
		}
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $post_id < 1 ) {
			return;
		}
		if ( 'builder' !== (string) get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
			return;
		}
		// Only WI-owned pages: the content carries a WI builder shortcode.
		$content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		if ( false === stripos( $content, 'wi_webinar_block' ) ) {
			return;
		}
		// A real Elementor layout means Elementor owns the page — leave it alone.
		if ( webinarignition_elementor_owns_layout( $post_id ) ) {
			return;
		}
		delete_post_meta( $post_id, '_elementor_edit_mode' );
		delete_post_meta( $post_id, '_elementor_template_type' );
	}
	add_action( 'enqueue_block_editor_assets', 'wi_clear_stale_elementor_mode_on_gutenberg_load', 5 );
}

if ( ! function_exists( 'wi_restore_elementor_edit_mode_after_save' ) ) {
	/**
	 * Put `_elementor_edit_mode` back after Elementor saves a real layout.
	 *
	 * Elementor writes `_elementor_edit_mode = builder` only when its editor is
	 * opened — `Document::save()` writes the layout (`_elementor_data`) but never
	 * the flag. So if {@see wi_clear_stale_elementor_mode_on_gutenberg_load()} ran
	 * while the host had the Elementor editor open in another tab, the following
	 * Elementor save would leave a real layout behind without the flag, and the
	 * page would render the Gutenberg/shortcode path instead of the layout.
	 * Restoring the flag whenever a layout exists keeps the two in step.
	 * Scoped to WI pages so no other Elementor page is touched.
	 *
	 * @param object $document Elementor document instance.
	 * @return void
	 */
	function wi_restore_elementor_edit_mode_after_save( $document ) {
		if ( ! is_object( $document ) || ! method_exists( $document, 'get_main_id' ) || ! method_exists( $document, 'set_is_built_with_elementor' ) ) {
			return;
		}
		$post_id = (int) $document->get_main_id();
		if ( $post_id < 1 ) {
			return;
		}
		// Only WI-owned pages: the content carries a WI builder shortcode.
		$content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		if ( false === stripos( $content, 'wi_webinar_block' ) ) {
			return;
		}
		$data = get_post_meta( $post_id, '_elementor_data', true );
		$has_layout = is_array( $data )
			? ! empty( $data )
			: ( is_string( $data ) && '' !== trim( $data ) && '[]' !== trim( $data ) && 'null' !== trim( $data ) );
		if ( $has_layout ) {
			$document->set_is_built_with_elementor( true );
		}
	}
	add_action( 'elementor/document/after_save', 'wi_restore_elementor_edit_mode_after_save', 10, 1 );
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
			// OptimizePress 3 (2026-10-21, Michael): was missing, so a real OP site reported
			// "no page builder" everywhere this function is asked.
			'op-builder/op-builder.php',
		);
		foreach ( $plugins as $plugin ) {
			if ( is_plugin_active( $plugin ) ) {
				$cached = true;
				return true;
			}
		}
		// OptimizePress 3 has no fixed plugin-folder slug on every install; its bootstrap class
		// is the stable marker (same check the builder panel uses).
		if ( class_exists( 'OPBuilder\Providers\BuilderBootstrap' ) ) {
			$cached = true;
			return true;
		}
		$cached = false;
		return false;
	}
}

/**
 * Page-builder ownership — pure readers (META vs HTML), added for the general builder
 * compatibility comparison. Nothing here writes: no meta, no option, no post.
 *
 * Two independent views answer "who owns this page's layout?":
 *  - META: builder-specific post meta (`_elementor_data`, `_et_pb_use_builder`, …). Only known
 *    full-page builders write it, the keys are not standardized, so this view knows the classics
 *    and nothing else.
 *  - HTML: the content model itself — block grammar (`has_blocks()` / `<!-- wp:…`) and block
 *    namespaces (`kubio/`, `kadence/`, …). Generic and builder-independent.
 * Keeping both readable side by side lets the two views be compared per page before deciding.
 */

if ( ! function_exists( 'webinarignition_page_content_is_gutenberg' ) ) {
	/**
	 * HTML view: does the raw post content carry Gutenberg block grammar?
	 *
	 * Pure content check — no post meta involved. Empty content never counts, so a blank page is
	 * not mistaken for a block page just because the builder is installed.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function webinarignition_page_content_is_gutenberg( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return false;
		}
		$content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		if ( '' === trim( $content ) ) {
			return false;
		}
		if ( function_exists( 'has_blocks' ) && has_blocks( $content ) ) {
			return true;
		}
		return false !== strpos( $content, '<!-- wp:' );
	}
}

if ( ! function_exists( 'webinarignition_page_content_builder_namespaces' ) ) {
	/**
	 * HTML view: block namespaces found in the raw content, core excluded.
	 *
	 * Reads `<!-- wp:NAMESPACE/name … -->` comments and returns the unique namespace parts.
	 * Core blocks serialize without a namespace (`<!-- wp:paragraph -->`), so they do not match;
	 * explicit `core/…` and `wp/…` are filtered out as well. This is builder-independent: any
	 * block-based builder (Kubio, Kadence, GenerateBlocks, Spectra, Stackable, Elementor's block
	 * wrapper, …) becomes visible without a per-builder key list. WI's own namespace
	 * (`webinarignition/`) is reported too — honest signal, not a foreign builder.
	 *
	 * @param int $post_id Post ID.
	 * @return string[] Sorted, unique namespaces; empty array when none.
	 */
	function webinarignition_page_content_builder_namespaces( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return array();
		}
		$content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		if ( '' === trim( $content ) ) {
			return array();
		}
		$found = preg_match_all( '/<!--\s*wp:([a-z0-9_-]+)\//i', $content, $matches );
		if ( ! $found || empty( $matches[1] ) ) {
			return array();
		}
		$namespaces = array();
		foreach ( (array) $matches[1] as $namespace ) {
			$namespace = strtolower( (string) $namespace );
			if ( '' === $namespace || 'core' === $namespace || 'wp' === $namespace ) {
				continue;
			}
			$namespaces[ $namespace ] = true;
		}
		$namespaces = array_keys( $namespaces );
		sort( $namespaces );
		return array_values( $namespaces );
	}
}

if ( ! function_exists( 'webinarignition_page_full_page_builder_meta' ) ) {
	/**
	 * META view: which known full-page builder owns this page's layout?
	 *
	 * Builder meta is not standardized, so only the classic full-page builders are known here.
	 * Elementor is deliberately strict: `_elementor_edit_mode = builder` is written the moment
	 * the editor is opened, so it counts only when `_elementor_data` really holds a layout
	 * ({@see webinarignition_elementor_owns_layout()}). Read-only — no meta is written.
	 *
	 * @param int $post_id Post ID.
	 * @return string Builder slug, or '' when no full-page builder meta is present.
	 */
	function webinarignition_page_full_page_builder_meta( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return '';
		}
		// Elementor — only with a real layout tree.
		if ( function_exists( 'webinarignition_elementor_owns_layout' ) && webinarignition_elementor_owns_layout( $post_id ) ) {
			return 'elementor';
		}
		// Divi.
		if ( 'on' === (string) get_post_meta( $post_id, '_et_pb_use_builder', true ) ) {
			return 'divi';
		}
		// Thrive Architect: page-level flag; some TAr versions only leave content meta.
		if ( get_post_meta( $post_id, 'tcb_editor_enabled', true ) ) {
			return 'thrive';
		}
		foreach ( array( '_tve_content', 'tve_updated_post', 'tve_landing_page' ) as $tve_key ) {
			$val = get_post_meta( $post_id, $tve_key, true );
			if ( is_string( $val ) && '' !== $val ) {
				return 'thrive';
			}
		}
		// Beaver Builder.
		if ( get_post_meta( $post_id, '_fl_builder_enabled', true ) ) {
			return 'beaver';
		}
		// Oxygen — ignore empty / [] / {} placeholder meta so a bare flag never counts.
		foreach ( array( 'ct_builder_shortcodes', 'ct_builder_json', 'ct_other_template', '_oxygen_data' ) as $oxy_key ) {
			if ( function_exists( 'webinarignition_oxygen_layout_meta_has_content' ) && webinarignition_oxygen_layout_meta_has_content( get_post_meta( $post_id, $oxy_key, true ) ) ) {
				return 'oxygen';
			}
		}
		// Breakdance — own document plus the document-tree keys it shares with Oxygen 6.
		foreach ( array( '_breakdance_document', 'breakdance_document', '_breakdance_page_settings', 'breakdance_page_settings' ) as $bd_key ) {
			if ( function_exists( 'webinarignition_oxygen_layout_meta_has_content' ) && webinarignition_oxygen_layout_meta_has_content( get_post_meta( $post_id, $bd_key, true ) ) ) {
				return 'breakdance';
			}
		}
		$bd_data = get_post_meta( $post_id, '_breakdance_data', true );
		if ( ( is_string( $bd_data ) && '' !== $bd_data ) || ( is_array( $bd_data ) && ! empty( $bd_data ) ) ) {
			return 'breakdance';
		}
		// Bricks — its own API is the authoritative check.
		if ( function_exists( 'bricks_is_built_with_bricks' ) && bricks_is_built_with_bricks( $post_id ) ) {
			return 'bricks';
		}
		// WPBakery Page Builder (js_composer): status meta is 'true' only when the editor owns the page.
		$vc_status = (string) get_post_meta( $post_id, '_wpb_vc_js_status', true );
		if ( 'true' === $vc_status || '1' === $vc_status ) {
			return 'wpbakery';
		}
		// OptimizePress 3.
		if ( 'yes' === (string) get_post_meta( $post_id, 'op3_page_builder', true ) ) {
			return 'optimizepress';
		}
		if ( get_post_meta( $post_id, 'op3_is_landing_page', true ) ) {
			return 'optimizepress';
		}
		if ( function_exists( 'is_op3_page' ) && is_op3_page( $post_id ) ) {
			return 'optimizepress';
		}
		// OptimizePress 2.
		if ( 'Y' === (string) get_post_meta( $post_id, '_optimizepress', true ) ) {
			return 'optimizepress';
		}
		return '';
	}
}

/**
 * Generic site-builder classification (Tobias-Entscheidung C).
 *
 * A site-builder is a site that manages its global look site-wide through a builder that pairs a
 * theme with companion plugins and/or block-theme global styles — e.g. Astra + Spectra,
 * GeneratePress + GenerateBlocks/GP Premium, OceanWP + Ocean Extra, Kubio (theme + plugin + its own
 * `--wp--preset--color--kubio-color-*` palette). It is a third, distinct class next to full-page
 * builders (Elementor/Divi/…) and content-block builders. Everything here is additive and read-only:
 * no meta, option or post is written, no existing key is renamed.
 */

if ( ! function_exists( 'webinarignition_companion_theme_aliases' ) ) {
	/**
	 * Generic companion-plugin → parent-theme alias map.
	 *
	 * Single source of truth for companion plugins whose slug/name cannot be mechanically reduced to
	 * their theme (Method 1 slug and Method 2 name matching in the override both fail for these).
	 * No scattered special-cases: one data table, applied uniformly by {@see
	 * webinarignition_resolve_companion_theme()} and by the theme-override's companion extraction.
	 *
	 * @return array<string,string> plugin directory slug => parent theme slug.
	 */
	function webinarignition_companion_theme_aliases() {
		return apply_filters(
			'webinarignition_companion_theme_aliases',
			array(
				'spectra'        => 'astra',
				'generateblocks' => 'generatepress',
				'gp-premium'     => 'generatepress',
				'ocean-extra'    => 'oceanwp',
				'kubio'          => 'kubio',
			)
		);
	}
}

if ( ! function_exists( 'webinarignition_companion_theme_alias' ) ) {
	/**
	 * Theme slug for a companion plugin from the generic alias table, or ''.
	 *
	 * @param string $plugin_slug Plugin directory slug (dirname of the plugin file).
	 * @return string Parent theme slug, or '' when the plugin has no alias.
	 */
	function webinarignition_companion_theme_alias( $plugin_slug ) {
		$plugin_slug = strtolower( trim( (string) $plugin_slug ) );
		if ( '' === $plugin_slug ) {
			return '';
		}
		$aliases = function_exists( 'webinarignition_companion_theme_aliases' ) ? webinarignition_companion_theme_aliases() : array();
		return isset( $aliases[ $plugin_slug ] ) ? (string) $aliases[ $plugin_slug ] : '';
	}
}

if ( ! function_exists( 'webinarignition_companion_slug_exclusions' ) ) {
	/**
	 * Plugin directory slugs that must NEVER resolve to a companion theme, even when their slug
	 * reduces to an active theme slug (Befund 2).
	 *
	 * These are starter-template / demo / import plugins, not companions: `astra-sites` (Starter
	 * Templates) reduces to `astra` and would otherwise be a false companion of the Astra theme.
	 * Method 1 slug reduction also refuses any slug ending in a demo/starter/import suffix
	 * (`-sites`, `-demo`, `-starter`, `-templates`, `-importer`), which catches the whole class
	 * generically. The explicit alias table (Method 0) is unaffected — it lists real companions only.
	 *
	 * @return string[] Plugin directory slugs to exclude.
	 */
	function webinarignition_companion_slug_exclusions() {
		return apply_filters(
			'webinarignition_companion_slug_exclusions',
			array(
				'astra-sites',
				'astra-sites-showcase',
			)
		);
	}
}

if ( ! function_exists( 'webinarignition_plugin_is_starter_template' ) ) {
	/**
	 * Is this plugin directory slug a starter-template / demo / import plugin (never a companion)?
	 *
	 * Refuses the explicit exclusions ({@see webinarignition_companion_slug_exclusions}: astra-sites,
	 * astra-sites-showcase) and any slug ending in a demo/starter/import suffix (-sites, -demo,
	 * -starter, -templates, -importer). Single source of truth for the suffix guard: shared by the
	 * companion resolver here and the duplicated Method-1 path in
	 * block-editor-theme-override.php, so the guard lives in exactly one place (Restpunkt 2).
	 *
	 * @param string $plugin_slug Plugin directory slug.
	 * @return bool
	 */
	function webinarignition_plugin_is_starter_template( $plugin_slug ) {
		$plugin_slug = strtolower( trim( (string) $plugin_slug ) );
		if ( '' === $plugin_slug ) {
			return false;
		}
		$exclusions = function_exists( 'webinarignition_companion_slug_exclusions' )
			? array_map( 'strtolower', (array) webinarignition_companion_slug_exclusions() )
			: array();
		if ( in_array( $plugin_slug, $exclusions, true ) ) {
			return true;
		}
		foreach ( array( '-sites', '-demo', '-starter', '-templates', '-importer' ) as $suffix ) {
			if ( substr( $plugin_slug, -strlen( $suffix ) ) === $suffix ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'webinarignition_resolve_companion_theme' ) ) {
	/**
	 * Generic companion→theme resolver, shared by the builder classifier and the theme override.
	 *
	 * Order: alias table first (explicit, closes the measured NULL gaps), then slug reduction
	 * (blocksy-companion → blocksy), then plugin-header name matching. Theme existence is NOT
	 * enforced here — callers decide whether to require the resolved theme to be installed/active.
	 * Method 1 is NOT "any plugin with a hyphen": starter-template/demo/import plugins are excluded
	 * so `astra-sites` never counts as a companion of `astra` (Befund 2).
	 *
	 * @param string $plugin_slug Plugin directory slug.
	 * @param array  $plugin_data Optional plugin header data (Name used for Method 2).
	 * @return string Resolved parent theme slug, or ''.
	 */
	function webinarignition_resolve_companion_theme( $plugin_slug, $plugin_data = array() ) {
		$plugin_slug = strtolower( trim( (string) $plugin_slug ) );
		if ( '' === $plugin_slug ) {
			return '';
		}

		// Method 0: generic alias table.
		$alias = webinarignition_companion_theme_alias( $plugin_slug );
		if ( '' !== $alias ) {
			return $alias;
		}

		// Method 1: direct slug matching (blocksy-companion -> blocksy). A starter-template/demo
		// plugin is never a companion, even when its slug would reduce to an active theme.
		$excluded = webinarignition_plugin_is_starter_template( $plugin_slug );
		if ( ! $excluded && false !== strpos( $plugin_slug, '-' ) ) {
			$parts           = explode( '-', $plugin_slug );
			array_pop( $parts );
			$potential_theme = implode( '-', $parts );
			if ( '' !== $potential_theme ) {
				return $potential_theme;
			}
		}

		// Method 2: plugin header name detection.
		if ( is_array( $plugin_data ) && ! empty( $plugin_data['Name'] ) ) {
			$name = strtolower( (string) $plugin_data['Name'] );
			if ( preg_match( '/^(\w+)(?:\s+(?:companion|pro|premium|extensions?|addons?))/', $name, $matches ) ) {
				return strtolower( (string) $matches[1] );
			}
		}

		return '';
	}
}

if ( ! function_exists( 'webinarignition_active_companion_for_theme' ) ) {
	/**
	 * Active companion plugin whose resolved parent theme is one of the given theme slugs.
	 *
	 * @param string[] $themes Theme slugs to match against (template and/or stylesheet).
	 * @return array{plugin:string,theme:string} First match: plugin dir slug + parent theme; empty when none.
	 */
	function webinarignition_active_companion_for_theme( $themes ) {
		$themes = array_filter( array_map( 'strval', (array) $themes ) );
		if ( empty( $themes ) ) {
			return array( 'plugin' => '', 'theme' => '' );
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all_plugins    = get_plugins();
		$active_plugins = (array) get_option( 'active_plugins', array() );
		foreach ( $active_plugins as $plugin_file ) {
			if ( ! isset( $all_plugins[ $plugin_file ] ) ) {
				continue;
			}
			$plugin_slug = dirname( $plugin_file );
			$resolved    = webinarignition_resolve_companion_theme( $plugin_slug, $all_plugins[ $plugin_file ] );
			if ( '' === $resolved ) {
				continue;
			}
			foreach ( $themes as $theme ) {
				if ( $theme !== '' && $resolved === $theme ) {
					return array( 'plugin' => $plugin_slug, 'theme' => $resolved );
				}
			}
		}
		return array( 'plugin' => '', 'theme' => '' );
	}
}

if ( ! function_exists( 'webinarignition_site_builder_theme_slugs' ) ) {
	/**
	 * Theme slugs that act as site-builders (pair with a companion and manage site-wide global styles).
	 *
	 * @return string[]
	 */
	function webinarignition_site_builder_theme_slugs() {
		return apply_filters(
			'webinarignition_site_builder_theme_slugs',
			array(
				'astra',
				'generatepress',
				'oceanwp',
				'neve',
				'kadence',
				'blocksy',
				'colormag',
				'customify',
				'kubio',
				'hello-elementor',
				'storefront',
			)
		);
	}
}

if ( ! function_exists( 'webinarignition_has_site_wide_global_styles' ) ) {
	/**
	 * True when the active theme manages site-wide global styles (block theme, theme.json or palette).
	 *
	 * @return bool
	 */
	function webinarignition_has_site_wide_global_styles() {
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			return true;
		}
		if ( function_exists( 'wp_theme_has_theme_json' ) && call_user_func( 'wp_theme_has_theme_json' ) ) {
			return true;
		}
		if ( function_exists( 'wp_get_global_styles' ) ) {
			$global_styles = wp_get_global_styles();
			if ( ! empty( $global_styles['color']['palette'] ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'webinarignition_has_site_builder_palette_signature' ) ) {
	/**
	 * True when the global color palette carries a site-builder signature slug (e.g. `kubio-color-*`).
	 *
	 * @param string $token Site-builder token, e.g. 'kubio'.
	 * @return bool
	 */
	function webinarignition_has_site_builder_palette_signature( $token ) {
		$token = strtolower( trim( (string) $token ) );
		if ( '' === $token || ! function_exists( 'wp_get_global_styles' ) ) {
			return false;
		}
		$global_styles = wp_get_global_styles();
		$palette       = isset( $global_styles['color']['palette'] ) ? (array) $global_styles['color']['palette'] : array();
		foreach ( $palette as $entry ) {
			$slug = strtolower( (string) ( is_array( $entry ) ? ( isset( $entry['slug'] ) ? $entry['slug'] : '' ) : ( isset( $entry->slug ) ? $entry->slug : '' ) ) );
			if ( '' !== $slug && 0 === strpos( $slug, $token . '-color-' ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'webinarignition_plugin_dir_active' ) ) {
	/**
	 * True when a plugin directory slug has an active plugin.
	 *
	 * @param string $slug Plugin directory slug (e.g. 'kubio').
	 * @return bool
	 */
	function webinarignition_plugin_dir_active( $slug ) {
		$slug = strtolower( trim( (string) $slug ) );
		if ( '' === $slug ) {
			return false;
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active_plugins = (array) get_option( 'active_plugins', array() );
		foreach ( $active_plugins as $plugin_file ) {
			if ( strtolower( dirname( $plugin_file ) ) === $slug ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'webinarignition_page_has_builder_meta' ) ) {
	/**
	 * Does THIS page carry builder-owned per-page meta?
	 *
	 * Builder meta is not standardized, so the check is generous (Restpunkt 1: a real builder page
	 * must never fall to `native` and get stripped because it has no content namespace and no named
	 * template). Reuses {@see webinarignition_page_full_page_builder_meta} for the classic full-page
	 * builders (Elementor/Divi/Thrive/Beaver/Oxygen/Breakdance/Bricks/WPBakery/OptimizePress), then
	 * scans the remaining meta keys for the site-builder companions (Kubio, GeneratePress/GP Premium,
	 * OceanWP) and any remaining builder-prefixed keys. A false positive here only keeps a page
	 * unstripped — safer than a false negative that breaks the layout.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function webinarignition_page_has_builder_meta( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return false;
		}
		if ( function_exists( 'webinarignition_page_full_page_builder_meta' ) && '' !== webinarignition_page_full_page_builder_meta( $post_id ) ) {
			return true;
		}
		$prefixes = array(
			'_kubio_',        // Kubio page/template meta.
			'_generate_',     // GeneratePress page meta.
			'_gp_',           // GP Premium Elements.
			'_ocean_',        // OceanWP.
			'_elementor_',    // Elementor edit-mode/data (belt for the strict full-page check).
			'_et_pb_',        // Divi.
			'tve_', '_tcb_',  // Thrive.
			'_fl_builder_',   // Beaver Builder.
			'_breakdance_',   // Breakdance.
			'_wpb_', '_vc_',  // WPBakery / Visual Composer.
			'_optimizepress', // OptimizePress.
		);
		$meta = get_post_meta( $post_id );
		if ( ! is_array( $meta ) || empty( $meta ) ) {
			return false;
		}
		foreach ( array_keys( $meta ) as $key ) {
			$key = strtolower( (string) $key );
			foreach ( $prefixes as $prefix ) {
				if ( 0 === strpos( $key, $prefix ) ) {
					return true;
				}
			}
		}
		return false;
	}
}

if ( ! function_exists( 'webinarignition_page_has_site_builder_trace' ) ) {
	/**
	 * Per-page site-builder trace: does THIS page carry the builder, not just the site?
	 *
	 * Site-global signals (theme + companion + global styles) only tell that a site IS a
	 * site-builder; a single WI page must still prove it actually uses the builder, otherwise every
	 * plain Gutenberg page on such a site would wrongly stop stripping (Befund 1). Traces:
	 *   1. a foreign block namespace in post_content (Kubio, Spectra/uagb, GenerateBlocks, Kadence,
	 *      Otter, Stackable, …) — the builder owns this page in content;
	 *   2. a page template or per-page meta that names the builder/companion — the builder owns this
	 *      page outside content.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function webinarignition_page_has_site_builder_trace( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return false;
		}
		// Trace 1: any foreign block namespace in this page's content.
		$foreign = array_diff(
			function_exists( 'webinarignition_page_content_builder_namespaces' ) ? webinarignition_page_content_builder_namespaces( $post_id ) : array(),
			array( 'webinarignition', 'core', 'wp' )
		);
		if ( ! empty( $foreign ) ) {
			return true;
		}
		// Trace 2: a page template or per-page meta that names the builder/companion.
		$template = strtolower( (string) get_post_meta( $post_id, '_wp_page_template', true ) );
		if ( '' !== $template && 'default' !== $template ) {
			// Full builder/template token list: any known builder page-template counts. "Im Zweifel
			// nicht strippen" — a real builder page without a content namespace must still classify
			// as site_builder, never fall back to native and get stripped.
			$tokens = array(
				'generatepress', 'storefront', 'oceanwp', 'blocksy', 'kadence', 'astra', 'neve',
				'divi', 'thrive', 'bricks', 'oxygen', 'beaver', 'wpbakery', 'breakdance',
				'optimizepress', 'kubio', 'elementor', 'spectra', 'uagb', 'generateblocks',
				'customify', 'colormag',
			);
			foreach ( $tokens as $token ) {
				if ( false !== strpos( $template, $token ) ) {
					return true;
				}
			}
		}
		// Trace 3: builder-owned per-page meta. Catches GeneratePress+GP-Premium-Elements, Ocean
		// Extra, Astra+Spectra global styles on core-block pages, Kubio global templates — pages the
		// builder owns without a content namespace and without a named page template.
		if ( function_exists( 'webinarignition_page_has_builder_meta' ) && webinarignition_page_has_builder_meta( $post_id ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'webinarignition_detect_site_builder' ) ) {
	/**
	 * Generic site-builder detection: theme + companion + global styles, scoped to THIS page.
	 *
	 * Reads only — never writes. The site-global signals (companion→theme mapping, theme-capability
	 * probe {@see webinarignition_has_site_wide_global_styles}, Kubio plugin/palette) are only a
	 * PRECONDITION: they say whether the site IS a site-builder, never whether this page uses it.
	 * The actual decision (Befund 1) needs a per-page trace
	 * ({@see webinarignition_page_has_site_builder_trace}) — a builder namespace in content or a
	 * builder page-template/meta on THIS page. A plain Gutenberg WI page on a site-builder site
	 * therefore falls back to the previous behaviour (scope 'native' → strip), instead of stopping
	 * the strip site-wide.
	 *
	 * @param int $post_id Post id for the per-page trace probe.
	 * @return array<string,mixed>
	 */
	function webinarignition_detect_site_builder( $post_id = 0 ) {
		$post_id     = (int) $post_id;
		$template    = strtolower( sanitize_key( (string) get_option( 'template' ) ) );
		$stylesheet  = strtolower( sanitize_key( (string) get_option( 'stylesheet' ) ) );
		$theme_slugs = function_exists( 'webinarignition_site_builder_theme_slugs' ) ? webinarignition_site_builder_theme_slugs() : array();

		$theme_is_site_builder = ( in_array( $template, $theme_slugs, true ) || in_array( $stylesheet, $theme_slugs, true ) );
		$has_global_styles     = webinarignition_has_site_wide_global_styles();

		$companion = webinarignition_active_companion_for_theme( array( $template, $stylesheet ) );

		$kubio_plug = webinarignition_plugin_dir_active( 'kubio' );
		$kubio_pal  = webinarignition_has_site_builder_palette_signature( 'kubio' );

		// Site-global signals — precondition only.
		$global_evidence = array();
		if ( '' !== $companion['theme'] ) {
			$global_evidence[] = 'companion:' . $companion['plugin'] . '->' . $companion['theme'];
		}
		if ( $theme_is_site_builder ) {
			$global_evidence[] = 'theme:' . $template;
		}
		if ( $has_global_styles ) {
			$global_evidence[] = 'global-styles';
		}
		if ( $kubio_plug ) {
			$global_evidence[] = 'plugin:kubio';
		}
		if ( $kubio_pal ) {
			$global_evidence[] = 'palette:kubio-color';
		}

		$precondition = ( ! empty( $companion['theme'] ) )
			|| ( $theme_is_site_builder && $has_global_styles )
			|| $kubio_plug
			|| $kubio_pal;

		// Per-page trace — the deciding signal.
		$page_trace = $post_id > 0 && webinarignition_page_has_site_builder_trace( $post_id );

		$is_site_builder = $precondition && $page_trace;

		$evidence = $global_evidence;
		if ( $page_trace ) {
			$evidence[] = 'page-trace';
		}

		return array(
			'is_site_builder'   => (bool) $is_site_builder,
			'theme'             => $template,
			'stylesheet'        => $stylesheet,
			'companion_plugin'  => $companion['plugin'],
			'companion_theme'   => $companion['theme'],
			'has_global_styles' => (bool) $has_global_styles,
			'site_precondition' => (bool) $precondition,
			'page_trace'        => (bool) $page_trace,
			'evidence'          => $evidence,
		);
	}
}

if ( ! function_exists( 'webinarignition_page_builder_class' ) ) {
	/**
	 * Classify how a page's layout is owned: 'full_page' | 'site_builder' | 'block' | 'none'.
	 *
	 * Order matters and is preserved from existing behaviour: a real full-page builder meta wins;
	 * then a site-builder (theme + companion + global styles); then content-block ownership. Existing
	 * full-page/block decisions are unchanged — this only adds the site_builder class between them.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	function webinarignition_page_builder_class( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id > 0 && '' !== webinarignition_page_full_page_builder_meta( $post_id ) ) {
			return 'full_page';
		}
		$site_builder = webinarignition_detect_site_builder( $post_id );
		if ( ! empty( $site_builder['is_site_builder'] ) ) {
			return 'site_builder';
		}
		if ( $post_id > 0 && ( webinarignition_page_content_is_gutenberg( $post_id ) || ! empty( webinarignition_page_content_builder_namespaces( $post_id ) ) ) ) {
			return 'block';
		}
		return 'none';
	}
}

if ( ! function_exists( 'webinarignition_site_builder_warning' ) ) {
	/**
	 * Tempo-Hinweis warning text when a site-builder loads site-wide global styles / assets.
	 *
	 * Site-builder global styles must NOT be stripped (they carry the site's look), but loading them
	 * site-wide costs tempo — surfaced here as a warning line, not silently hidden.
	 *
	 * @param array $site_builder Result of webinarignition_detect_site_builder().
	 * @return string Warning line, or '' when not applicable.
	 */
	function webinarignition_site_builder_warning( $site_builder ) {
		if ( empty( $site_builder['is_site_builder'] ) || empty( $site_builder['has_global_styles'] ) ) {
			return '';
		}
		$who = '';
		if ( ! empty( $site_builder['companion_plugin'] ) ) {
			$who = $site_builder['companion_plugin'];
		} elseif ( ! empty( $site_builder['theme'] ) ) {
			$who = $site_builder['theme'];
		} else {
			$who = 'site-builder';
		}
		return sprintf(
			'Tempo-Hinweis: Site-Builder (%s) lädt site-weite Globals/Assets — globale Styles werden für WI-Pages nicht gestrippt.',
			$who
		);
	}
}

if ( ! function_exists( 'webinarignition_gb_builder_compat_report' ) ) {
	/**
	 * Read-only diagnostic: META vs HTML ownership signals for one page, side by side.
	 *
	 * Answers "did a builder take this page over?" from both views at once, so the decision is
	 * made on evidence instead of a single key. Nothing is stored — every value is derived per
	 * call from post meta and the raw post content.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string,mixed>
	 */
	function webinarignition_gb_builder_compat_report( $post_id ) {
		$post_id     = (int) $post_id;
		$raw         = ( $post_id > 0 ) ? (string) get_post_field( 'post_content', $post_id, 'raw' ) : '';
		$site_builder = function_exists( 'webinarignition_detect_site_builder' ) ? webinarignition_detect_site_builder( $post_id ) : array( 'is_site_builder' => false );
		return array(
			'post_id'                    => $post_id,
			'is_wi_funnel_page'          => (bool) ( get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) || get_post_meta( $post_id, 'webinarignition_thank_you_page', true ) ),
			'wi_template_active'         => (bool) ( function_exists( 'webinarignition_is_wi_registration_page_template_meta_value' ) && webinarignition_is_wi_registration_page_template_meta_value( get_post_meta( $post_id, '_wp_page_template', true ) ) ),
			'content_is_gutenberg'       => webinarignition_page_content_is_gutenberg( $post_id ),
			'content_builder_namespaces' => webinarignition_page_content_builder_namespaces( $post_id ),
			'full_page_builder_meta'     => webinarignition_page_full_page_builder_meta( $post_id ),
			'content_has_wi_signature'   => function_exists( 'wi_gb_content_has_wi_signature' ) ? wi_gb_content_has_wi_signature( $raw ) : null,
			'builder_class'              => function_exists( 'webinarignition_page_builder_class' ) ? webinarignition_page_builder_class( $post_id ) : 'none',
			'site_builder'               => $site_builder,
			'site_builder_warning'       => function_exists( 'webinarignition_site_builder_warning' ) ? webinarignition_site_builder_warning( $site_builder ) : '',
		);
	}
}
