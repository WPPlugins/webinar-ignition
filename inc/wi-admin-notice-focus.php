<?php
/**
 * Admin notice focus mode — hide other plugins' notices on WebinarIgnition screens.
 *
 * Keeps only notices coming from WebinarIgnition, WP2LEADS and Freemius/Premium,
 * plus WordPress core safety/health warnings (recovery mode, paused plugins,
 * weak admin password, …). Default is on; the host can switch it off in
 * Settings → General. Only the four notice hooks are filtered; nothing else is
 * affected.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the notice focus mode is active.
 *
 * Default on: an option that was never saved counts as 'on'; saving the unchecked
 * checkbox stores '' and turns it off.
 *
 * @return bool
 */
function wi_admin_focus_enabled() {
	$enabled = ( 'on' === get_option( 'wi_admin_focus_mode', 'on' ) );
	return (bool) apply_filters( 'wi_admin_focus_mode_enabled', $enabled );
}

/**
 * Whether the current request is a WebinarIgnition admin screen.
 *
 * Matches every WI page via the `page` query var (webinarignition, …-dashboard,
 * …-settings, …-grid_settings) with the current screen id as fallback.
 *
 * @return bool
 */
function wi_admin_focus_is_wi_screen() {
	if ( ! is_admin() || wp_doing_ajax() ) {
		return false;
	}

	$is_wi = false;

	if ( isset( $_GET['page'] ) && is_string( $_GET['page'] ) ) {
		$page  = sanitize_key( wp_unslash( $_GET['page'] ) );
		$is_wi = ( 0 === strpos( $page, 'webinarignition' ) );
	}

	if ( ! $is_wi && function_exists( 'get_current_screen' ) ) {
		$screen = get_current_screen();
		if ( $screen && ! empty( $screen->id ) ) {
			$is_wi = ( false !== strpos( strtolower( (string) $screen->id ), 'webinarignition' ) );
		}
	}

	return (bool) apply_filters( 'wi_admin_focus_is_wi_screen', $is_wi );
}

/**
 * WordPress core safety/health notice callbacks that are always kept.
 *
 * Focus mode hides other plugins' nags, never the warnings that tell the host
 * something is wrong with the site: recovery mode, plugins/themes paused after a
 * fatal error, an unfinished update, deactivated plugins, a weak admin password
 * or a pending admin email change. These are core notices that do not come from
 * an allowed origin, so they are matched by callback name instead.
 *
 * @return string[] Function or method names that are always allowed.
 */
function wi_admin_focus_core_keep_names() {
	return (array) apply_filters(
		'wi_admin_focus_core_keep_names',
		array(
			'wp_recovery_mode_nag',
			'paused_plugins_notice',
			'paused_themes_notice',
			'maintenance_nag',
			'deactivated_plugins_notice',
			'default_password_nag',
			'new_user_email_admin_notice',
		)
	);
}

/**
 * Whether a single notice callback is kept on WebinarIgnition screens.
 *
 * WordPress core safety/health warnings listed in wi_admin_focus_core_keep_names()
 * are always kept, whatever file they live in. All other callbacks must come from
 * an allowed origin: resolve the callback to its file via Reflection (names,
 * Class::method, arrays, closures, __invoke). Unknown or unresolvable callbacks
 * are NOT allowed and get removed. String callbacks whose file cannot be resolved
 * are recognised by their WP2LEADS function prefix as a last resort.
 *
 * @param callable|mixed $callback Registered notice callback.
 * @return bool
 */
function wi_admin_focus_notice_is_allowed( $callback ) {
	$keep_names = wi_admin_focus_core_keep_names();

	// Core safety/health warnings win before any origin check. Pull the plain
	// function/method name out of the callback: string, Class::method or array.
	$callback_name = '';
	if ( is_string( $callback ) ) {
		$callback_name = ( false !== strpos( $callback, '::' ) )
			? substr( $callback, strrpos( $callback, '::' ) + 2 )
			: $callback;
	} elseif ( is_array( $callback ) && 2 === count( $callback ) && is_string( $callback[1] ) ) {
		$callback_name = $callback[1];
	}

	if ( '' !== $callback_name && in_array( $callback_name, $keep_names, true ) ) {
		return true;
	}

	$function = is_string( $callback ) ? $callback : '';
	$file     = '';

	try {
		$reflection = null;

		if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
			$parts = explode( '::', $callback, 2 );
			if ( class_exists( $parts[0] ) && method_exists( $parts[0], $parts[1] ) ) {
				$reflection = new ReflectionMethod( $parts[0], $parts[1] );
			}
		} elseif ( is_string( $callback ) && function_exists( $callback ) ) {
			$reflection = new ReflectionFunction( $callback );
		} elseif ( $callback instanceof Closure ) {
			$reflection = new ReflectionFunction( $callback );
		} elseif ( is_array( $callback ) && 2 === count( $callback ) && is_callable( $callback ) ) {
			$reflection = new ReflectionMethod( $callback[0], $callback[1] );
		} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
			$reflection = new ReflectionMethod( $callback, '__invoke' );
		}

		if ( $reflection ) {
			$resolved = $reflection->getFileName();
			if ( is_string( $resolved ) && '' !== $resolved ) {
				$file = wp_normalize_path( $resolved );
			}
		}
	} catch ( Throwable $e ) {
		return false;
	}

	$origins = apply_filters(
		'wi_admin_focus_allowed_origins',
		array(
			'/webinarignition-premium/',
			'/webinar-ignition/',
			'/wp2leads',
			'/wp2l-',
			'/freemius/',
		)
	);

	if ( '' !== $file ) {
		foreach ( (array) $origins as $origin ) {
			$origin = (string) $origin;
			if ( '' !== $origin && false !== strpos( $file, $origin ) ) {
				return true;
			}
		}
	}

	if ( '' !== $function ) {
		$names = array( $function );
		if ( false !== strpos( $function, '::' ) ) {
			$names[] = substr( $function, strrpos( $function, '::' ) + 2 );
		}
		foreach ( $names as $name ) {
			foreach ( array( 'wp2leads_', 'wp2l_' ) as $prefix ) {
				if ( 0 === strpos( $name, $prefix ) ) {
					return true;
				}
			}
		}
	}

	return false;
}

/**
 * Remove non-allowed callbacks from the four notice hooks on WI screens.
 *
 * Runs twice (admin_init 999 and in_admin_header 0) so notices registered late,
 * e.g. on current_screen, are caught too. No CSS fallback on purpose — that would
 * also hide the allowed notices.
 *
 * @return void
 */
function wi_admin_focus_filter_notices() {
	if ( ! wi_admin_focus_enabled() || ! wi_admin_focus_is_wi_screen() ) {
		return;
	}

	$hooks = array( 'admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices' );

	foreach ( $hooks as $hook ) {
		if ( empty( $GLOBALS['wp_filter'][ $hook ] ) || ! ( $GLOBALS['wp_filter'][ $hook ] instanceof WP_Hook ) ) {
			continue;
		}

		foreach ( $GLOBALS['wp_filter'][ $hook ]->callbacks as $priority => $callbacks ) {
			if ( ! is_array( $callbacks ) ) {
				continue;
			}
			foreach ( $callbacks as $callback ) {
				if ( ! isset( $callback['function'] ) ) {
					continue;
				}
				if ( ! wi_admin_focus_notice_is_allowed( $callback['function'] ) ) {
					remove_action( $hook, $callback['function'], $priority );
				}
			}
		}
	}
}
add_action( 'admin_init', 'wi_admin_focus_filter_notices', 999 );
add_action( 'in_admin_header', 'wi_admin_focus_filter_notices', 0 );
