<?php
/**
 * Console routing — one address, one router.
 *
 * The host console used to hang on ?console appended to whatever page the visitor
 * happened to be on, and had to guess the campaign from that page's URL. Four
 * separate entry points did that guessing (plugins_loaded/wp_loaded, init 99,
 * template_redirect 1, template_redirect 10 + template_include), each with its own
 * logic, and every one of them bailed silently when the guess failed. WordPress
 * then rendered the normal page, which to the host looks like "the console opens
 * the start page" — the exact symptom reported for the live-room C button, whose
 * URL is origin + pathname and therefore drops wi_id/page_id entirely.
 *
 * The console now has its own address that names the campaign:
 *
 *     /wi-console/22/            → console for campaign 22
 *     /wi-console/22/questions/  → questions tab
 *
 * ?console keeps working for good. Old bookmarks, host notification mails and
 * support-token links from the field must not break, and it is the guaranteed
 * floor whenever the rewrite rule is not available (flush failed, plain
 * permalinks, a server that rejects unknown paths before WordPress sees them).
 *
 * Three layers protect against a missing rewrite rule on the 10k+ installs that
 * have never had one from this plugin:
 *   1. flush on activation AND on version change (wi_console_maybe_flush_rewrite)
 *   2. self-test before handing out the pretty address (wi_console_rewrite_is_live)
 *   3. the request router also recognises the path directly, so /wi-console/22/
 *      still serves the console even if WordPress never stored the rule
 *
 * @package WebinarIgnition
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'wi_console_rewrite_base' ) ) {
	/**
	 * Path segment the console lives under.
	 *
	 * Changing this via the filter triggers a rewrite flush, because the stored
	 * version string below includes the base.
	 *
	 * @return string
	 */
	function wi_console_rewrite_base() {
		$base = apply_filters( 'wi_console_rewrite_base', 'wi-console' );
		$base = trim( (string) $base, '/' );

		return '' !== $base ? $base : 'wi-console';
	}
}

if ( ! function_exists( 'wi_console_rewrite_regex' ) ) {
	/**
	 * Rewrite pattern: /wi-console/<campaign>/[<view>]/
	 *
	 * @return string
	 */
	function wi_console_rewrite_regex() {
		return '^' . wi_console_rewrite_base() . '/([0-9]+)(?:/([a-z0-9-]+))?/?$';
	}
}

if ( ! function_exists( 'wi_console_register_rewrite' ) ) {
	/**
	 * Register the console address and its query vars.
	 *
	 * @return void
	 */
	function wi_console_register_rewrite() {
		add_rewrite_rule(
			wi_console_rewrite_regex(),
			'index.php?wi_console=1&wi_console_id=$matches[1]&wi_console_view=$matches[2]',
			'top'
		);
	}
	add_action( 'init', 'wi_console_register_rewrite', 5 );
}

if ( ! function_exists( 'wi_console_register_query_vars' ) ) {
	/**
	 * @param array $vars Public query vars.
	 * @return array
	 */
	function wi_console_register_query_vars( $vars ) {
		$vars[] = 'wi_console';
		$vars[] = 'wi_console_id';
		$vars[] = 'wi_console_view';

		return $vars;
	}
	add_filter( 'query_vars', 'wi_console_register_query_vars' );
}

if ( ! function_exists( 'wi_console_maybe_flush_rewrite' ) ) {
	/**
	 * Write the rule into WordPress' stored rules once per plugin version.
	 *
	 * Existing installs get it on their next update without re-activating the
	 * plugin. Soft flush (no .htaccess rewrite) is enough — the rule is a
	 * WordPress-level rule, and managed hosts often keep .htaccess read-only.
	 *
	 * Runs on wp_loaded, not init: a flush regenerates and stores EVERY rule on
	 * the site, so it must happen after all plugins and the theme have registered
	 * theirs. Flushing mid-init would drop other plugins' permalinks.
	 *
	 * The option is written first, so a fatal or timeout inside the flush cannot
	 * turn this into a flush on every single request.
	 *
	 * @return void
	 */
	function wi_console_maybe_flush_rewrite() {
		$expected = ( defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '0' ) . '|' . wi_console_rewrite_base();
		if ( get_option( 'wi_console_rewrite_version' ) === $expected ) {
			return;
		}
		update_option( 'wi_console_rewrite_version', $expected, false );
		flush_rewrite_rules( false );
	}
	add_action( 'wp_loaded', 'wi_console_maybe_flush_rewrite', 99 );
}

if ( ! function_exists( 'wi_console_rewrite_is_live' ) ) {
	/**
	 * Is the pretty address actually served on this site?
	 *
	 * Checked before handing the address out, so a failed flush or plain
	 * permalinks degrade to ?console instead of producing a 404 for the host.
	 *
	 * @return bool
	 */
	function wi_console_rewrite_is_live() {
		static $is_live = null;
		if ( null !== $is_live ) {
			return $is_live;
		}
		$is_live = false;
		if ( '' === (string) get_option( 'permalink_structure', '' ) ) {
			return $is_live;
		}
		$rules = get_option( 'rewrite_rules' );
		if ( ! is_array( $rules ) || empty( $rules ) ) {
			return $is_live;
		}
		$needle = wi_console_rewrite_regex();
		foreach ( array_keys( $rules ) as $pattern ) {
			if ( (string) $pattern === $needle ) {
				$is_live = true;
				break;
			}
		}

		return $is_live;
	}
}

if ( ! function_exists( 'wi_console_campaign_id_from_path' ) ) {
	/**
	 * Campaign id from the request path itself.
	 *
	 * Works before query vars exist (init-time token sign-in) and even when the
	 * rewrite rule was never stored — as long as the request reaches WordPress.
	 *
	 * @return int
	 */
	function wi_console_campaign_id_from_path() {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return 0;
		}
		$path = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );
		$path = trim( $path, '/' );
		if ( '' === $path ) {
			return 0;
		}
		$matches = array();
		if ( ! preg_match( '#(?:^|/)' . preg_quote( wi_console_rewrite_base(), '#' ) . '/([0-9]+)(?:/([a-z0-9-]+))?/?$#', $path, $matches ) ) {
			return 0;
		}

		return absint( $matches[1] );
	}
}

if ( ! function_exists( 'wi_console_view_from_path' ) ) {
	/**
	 * View segment from the request path (questions, dashboard, …).
	 *
	 * @return string
	 */
	function wi_console_view_from_path() {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}
		$path    = trim( (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ), '/' );
		$matches = array();
		if ( '' === $path || ! preg_match( '#(?:^|/)' . preg_quote( wi_console_rewrite_base(), '#' ) . '/([0-9]+)(?:/([a-z0-9-]+))?/?$#', $path, $matches ) ) {
			return '';
		}

		return isset( $matches[2] ) ? sanitize_key( $matches[2] ) : '';
	}
}

if ( ! function_exists( 'wi_console_is_request' ) ) {
	/**
	 * Is this request asking for the console?
	 *
	 * @return bool
	 */
	function wi_console_is_request() {
		if ( is_admin() ) {
			return false;
		}
		if ( isset( $_GET['console'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
		if ( did_action( 'parse_query' ) && absint( get_query_var( 'wi_console' ) ) > 0 ) {
			return true;
		}

		return wi_console_campaign_id_from_path() > 0;
	}
}

if ( ! function_exists( 'wi_console_requested_view' ) ) {
	/**
	 * Which console tab was requested.
	 *
	 * @return string
	 */
	function wi_console_requested_view() {
		if ( did_action( 'parse_query' ) ) {
			$view = sanitize_key( (string) get_query_var( 'wi_console_view' ) );
			if ( '' !== $view ) {
				return $view;
			}
		}

		return wi_console_view_from_path();
	}
}

if ( ! function_exists( 'wi_console_resolve_post_id' ) ) {
	/**
	 * Page the console request sits on, for legacy ?console addresses.
	 *
	 * @return int
	 */
	function wi_console_resolve_post_id() {
		if ( isset( $_GET['page_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$post_id = absint( $_GET['page_id'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $post_id > 0 ) {
				return $post_id;
			}
		}
		if ( did_action( 'parse_query' ) && is_singular() ) {
			$post_id = (int) get_queried_object_id();
			if ( $post_id > 0 ) {
				return $post_id;
			}
		}
		$path = isset( $_SERVER['REQUEST_URI'] )
			? trim( (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ), '/' )
			: '';
		if ( '' === $path ) {
			// Site root: a static front page can itself be the campaign page.
			return (int) get_option( 'page_on_front' );
		}
		$page = get_page_by_path( $path );
		if ( $page && isset( $page->ID ) ) {
			return (int) $page->ID;
		}
		$slug = basename( $path );
		if ( '' === $slug ) {
			return 0;
		}
		$page = get_page_by_path( $slug );

		return ( $page && isset( $page->ID ) ) ? (int) $page->ID : 0;
	}
}

if ( ! function_exists( 'wi_console_resolve_request' ) ) {
	/**
	 * The one resolver: which campaign does this console request mean?
	 *
	 * Explicit identifiers first — those make an address self-resolving no matter
	 * which page it lands on. Only then the page-based guessing the old routers
	 * relied on exclusively.
	 *
	 * @return int Campaign id, 0 when nothing could be resolved.
	 */
	function wi_console_resolve_request() {
		if ( did_action( 'parse_query' ) ) {
			$webinar_id = absint( get_query_var( 'wi_console_id' ) );
			if ( $webinar_id > 0 ) {
				return $webinar_id;
			}
		}
		$webinar_id = wi_console_campaign_id_from_path();
		if ( $webinar_id > 0 ) {
			return $webinar_id;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		// wi_id is what modern room URLs carry — no old resolver ever read it.
		foreach ( array( 'webinar', 'wi_webinar_id', 'wi_id' ) as $wi_key ) {
			if ( isset( $_GET[ $wi_key ] ) && '' !== (string) $_GET[ $wi_key ] ) {
				$webinar_id = absint( $_GET[ $wi_key ] );
				if ( $webinar_id > 0 ) {
					return $webinar_id;
				}
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$post_id = wi_console_resolve_post_id();
		if ( $post_id < 1 ) {
			return 0;
		}

		return function_exists( 'wi_resolve_webinar_id_from_post_id' ) ? (int) wi_resolve_webinar_id_from_post_id( $post_id ) : 0;
	}
}

if ( ! function_exists( 'wi_console_legacy_url' ) ) {
	/**
	 * The guaranteed floor: campaign permalink + ?console=1&webinar=<id>.
	 *
	 * @param object|null $webinar_data Campaign row.
	 * @param int         $campaign_id  Campaign id.
	 * @param array       $extra_args   Extra query args.
	 * @return string
	 */
	function wi_console_legacy_url( $webinar_data, $campaign_id, $extra_args = array() ) {
		$base_url = '';
		if ( is_object( $webinar_data ) && ! empty( $webinar_data->webinar_permalink ) ) {
			$base_url = (string) $webinar_data->webinar_permalink;
		}
		if ( '' === $base_url && is_object( $webinar_data ) && ! empty( $webinar_data->postID ) && function_exists( 'webinarignition_fixPerma' ) ) {
			// webinarignition_fixPerma() appends ? or & itself and degrades to a
			// bare "?" without a global $post (admin context) — that is what
			// produced the broken "?/?console" links in tab1/tab2.
			$candidate = rtrim( (string) webinarignition_fixPerma( $webinar_data->postID ), '?&' );
			if ( '' !== $candidate && false !== strpos( $candidate, '://' ) ) {
				$base_url = $candidate;
			}
		}
		if ( '' === $base_url ) {
			$base_url = home_url( '/' );
		}
		if ( class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'wi_ensure_absolute_email_url' ) ) {
			$base_url = (string) WebinarignitionManager::wi_ensure_absolute_email_url( $base_url );
		}
		if ( is_ssl() ) {
			$base_url = str_replace( 'http://', 'https://', $base_url );
		}
		$args = array( 'console' => '1' );
		if ( $campaign_id > 0 ) {
			$args['webinar'] = $campaign_id;
		}

		return add_query_arg( array_merge( $args, (array) $extra_args ), $base_url );
	}
}

if ( ! function_exists( 'wi_get_console_url' ) ) {
	/**
	 * The one source for console addresses.
	 *
	 * Always names the campaign, so the address resolves itself wherever it is
	 * opened — that is what stops "the console opens the start page" coming back
	 * through some other surface later.
	 *
	 * @param object|int $webinar_data Campaign row or campaign id.
	 * @param string     $view         Console tab (questions, dashboard, …).
	 * @param array      $extra_args   Extra query args (support tokens).
	 * @return string
	 */
	function wi_get_console_url( $webinar_data, $view = '', $extra_args = array() ) {
		if ( ! is_object( $webinar_data ) && is_numeric( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( absint( $webinar_data ) );
		}
		$campaign_id = ( is_object( $webinar_data ) && ! empty( $webinar_data->id ) ) ? absint( $webinar_data->id ) : 0;
		$view        = sanitize_key( (string) $view );
		$extra_args  = is_array( $extra_args ) ? $extra_args : array();
		// Only name a tab when one was actually asked for. A bare console link must
		// keep reopening on the tab the host last used (localStorage in the console).
		$fragment    = '' !== $view ? '#/' . $view : '';

		if ( $campaign_id > 0 && wi_console_rewrite_is_live() ) {
			$path = wi_console_rewrite_base() . '/' . $campaign_id . '/';
			if ( '' !== $view ) {
				$path .= $view . '/';
			}
			$url = home_url( '/' . $path );
			if ( ! empty( $extra_args ) ) {
				$url = add_query_arg( $extra_args, $url );
			}

			return $url . $fragment;
		}

		return wi_console_legacy_url( $webinar_data, $campaign_id, $extra_args ) . $fragment;
	}
}

if ( ! function_exists( 'wi_console_request_has_access_token' ) ) {
	/**
	 * Support/host token flows carry their own address — never rewrite those.
	 *
	 * @return bool
	 */
	function wi_console_request_has_access_token() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		foreach ( array( '_wi_support_token', '_wi_host_token', '_support_stuff_token', '_host_presenters_token' ) as $wi_token ) {
			if ( isset( $_GET[ $wi_token ] ) ) {
				return true;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return false;
	}
}

if ( ! function_exists( 'wi_console_render_not_found' ) ) {
	/**
	 * Say what is missing instead of quietly rendering the start page.
	 *
	 * Only for signed-in users: a stray visitor on /?console should keep seeing
	 * the normal page, not a plugin message.
	 *
	 * @return void
	 */
	function wi_console_render_not_found() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$message = '<p>' . esc_html__( 'Console: no webinar detected for this address.', 'webinar-ignition' ) . '</p>';
		if ( current_user_can( 'edit_posts' ) ) {
			$message .= '<p><a href="' . esc_url( admin_url( 'admin.php?page=webinarignition' ) ) . '">'
				. esc_html__( 'Open your webinars and start the console from there', 'webinar-ignition' )
				. '</a></p>';
		}
		wp_die(
			wp_kses_post( $message ),
			esc_html__( 'Console', 'webinar-ignition' ),
			array(
				'response'  => 404,
				'back_link' => true,
			)
		);
	}
}

if ( ! function_exists( 'wi_console_route' ) ) {
	/**
	 * The one router.
	 *
	 * Runs before every other WI template_redirect handler so no room/editor
	 * guard can redirect a console request away (the GB room editor guard used to
	 * share priority 1 and won by include order).
	 *
	 * @return void
	 */
	function wi_console_route() {
		if ( is_admin() || ! wi_console_is_request() ) {
			return;
		}
		if ( ! function_exists( 'webinarignition_display_console_page' ) || ! class_exists( 'WebinarignitionManager' ) ) {
			return;
		}
		$webinar_id = wi_console_resolve_request();
		if ( $webinar_id < 1 ) {
			wi_console_render_not_found();
			return;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( empty( $webinar_data ) ) {
			wi_console_render_not_found();
			return;
		}
		// Old ?console address → the canonical one, so history and bookmarks converge.
		if ( isset( $_GET['console'] ) && wi_console_rewrite_is_live() && ! wi_console_request_has_access_token() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$canonical = wi_get_console_url( $webinar_data, wi_console_requested_view() );
			if ( '' !== $canonical ) {
				wp_safe_redirect( $canonical, 302 );
				exit;
			}
		}
		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		// class-frontend-scripts.php reads these to emit WEBINARIGNITION.webinar.
		set_query_var( 'webinar_id', $webinar_id );
		set_query_var( 'wi_webinar_id', $webinar_id );
		set_query_var( 'webinar_data', $webinar_data );
		set_query_var( 'webinarignition_page', 'console' );
		if ( is_user_logged_in() && function_exists( 'wi_user_can_access_live_console' ) && ! wi_user_can_access_live_console( $webinar_data ) ) {
			exit( esc_html__( 'You need to have the correct privileges to access this page.', 'webinar-ignition' ) );
		}
		webinarignition_display_console_page( $webinar_data, $webinar_id );
		exit;
	}
	add_action( 'template_redirect', 'wi_console_route', 0 );
}
