<?php
/**
 * Freemius embedded checkout deep-links: strip empty coupon, sanitize currency/billing_cycle,
 * and honor the URL currency (Freemius pricing.php otherwise defaults to 'usd').
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', 'wi_freemius_intercept_agent_checkout_download_latest', 5 );
add_action( 'admin_init', 'wi_freemius_repair_stale_license_pricing_id', 98 );
add_action( 'admin_init', 'wi_freemius_pricing_normalize_trial_param', 99 );
add_action( 'admin_init', 'wi_freemius_persist_agent_checkout_context', 99 );
add_action( 'admin_init', 'wi_freemius_checkout_normalize_query_params', 100 );
add_action( 'admin_init', 'wi_freemius_redirect_standalone_checkout', 101 );
add_action( 'admin_init', 'wi_freemius_maybe_finish_agent_checkout_on_account', 102 );
add_action( 'webinarignition_fs_loaded', 'wi_freemius_register_agent_checkout_hooks' );
add_filter( 'default_currency', 'wi_freemius_default_currency_from_request', 10, 1 );

/**
 * Transient key for KI-Agent return after Freemius checkout (user-scoped).
 *
 * @param int $user_id User ID.
 * @return string
 */
function wi_freemius_agent_checkout_return_transient_key( $user_id = 0 ) {
	$user_id = $user_id ? absint( $user_id ) : get_current_user_id();
	return 'wi_agent_checkout_return_' . $user_id;
}

/**
 * KI-Agent URL after Freemius checkout (wizard draft preserved client-side).
 *
 * @return string
 */
function wi_freemius_agent_return_admin_url() {
	return admin_url( 'admin.php?page=webinarignition_agent&wi_agent_return=1' );
}

/**
 * @return string
 */
function wi_freemius_premium_plugin_basename() {
	return 'webinarignition-premium/webinarignition.php';
}

/**
 * @return string
 */
function wi_freemius_free_plugin_basename() {
	return 'webinar-ignition/webinarignition.php';
}

/**
 * Premium ship-set on disk / active state (Free vs Premium folder).
 *
 * @return string active|installed_inactive|missing
 */
function wi_freemius_premium_code_state() {
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$premium = wi_freemius_premium_plugin_basename();
	if ( is_plugin_active( $premium ) ) {
		return 'active';
	}
	if ( file_exists( WP_PLUGIN_DIR . '/' . $premium ) ) {
		return 'installed_inactive';
	}
	return 'missing';
}

/**
 * @param array<string,mixed> $extra Optional context fields.
 */
function wi_freemius_set_agent_checkout_context( array $extra = array() ) {
	if ( ! is_user_logged_in() ) {
		return;
	}
	$payload = array_merge(
		array(
			'v'       => 1,
			'started' => time(),
			'from'    => 'agent',
		),
		$extra
	);
	set_transient( wi_freemius_agent_checkout_return_transient_key(), wp_json_encode( $payload ), 2 * HOUR_IN_SECONDS );
}

/**
 * @return array<string,mixed>|null
 */
function wi_freemius_get_agent_checkout_context() {
	if ( ! is_user_logged_in() ) {
		return null;
	}
	$raw = get_transient( wi_freemius_agent_checkout_return_transient_key() );
	if ( false === $raw || null === $raw || '' === $raw ) {
		return null;
	}
	if ( '1' === $raw ) {
		return array( 'v' => 1 );
	}
	$decoded = json_decode( (string) $raw, true );
	return is_array( $decoded ) ? $decoded : null;
}

/**
 * @return bool
 */
function wi_freemius_has_agent_checkout_context() {
	if ( wi_freemius_get_agent_checkout_context() ) {
		return true;
	}
	if ( ! empty( $_GET['wi_agent_return'] ) || ! empty( $_GET['wi_agent_ctx'] ) ) {
		return true;
	}
	return false;
}

function wi_freemius_clear_agent_checkout_context() {
	delete_transient( wi_freemius_agent_checkout_return_transient_key() );
}

/**
 * Plus / VIP / trial — agent checkout success license gate.
 *
 * @return bool
 */
function wi_freemius_agent_checkout_license_ready() {
	if ( function_exists( 'wi_ai_plan_tier' ) && wi_ai_plan_tier() >= 3 ) {
		return true;
	}
	if ( function_exists( 'webinarignition_fs' ) ) {
		$fs = webinarignition_fs();
		if ( is_object( $fs ) && method_exists( $fs, 'is_trial' ) && $fs->is_trial() ) {
			return true;
		}
	}
	return false;
}

/**
 * Append wi_agent_return to Freemius return/sync URLs when checkout started from agent.
 *
 * @param string $url Checkout return or sync URL.
 * @return string
 */
function wi_freemius_append_agent_return_to_url( $url ) {
	if ( ! wi_freemius_has_agent_checkout_context() ) {
		return $url;
	}
	return add_query_arg( 'wi_agent_return', '1', $url );
}

/**
 * Freemius checkout Back / cancel target.
 *
 * @param Freemius $fs            Freemius instance.
 * @param string   $billing_cycle Billing cycle slug.
 * @param bool     $trial         Trial flag.
 * @return string
 */
function wi_freemius_agent_checkout_cancel_url( $fs, $billing_cycle, $trial ) {
	if ( wi_freemius_has_agent_checkout_context() ) {
		return wi_freemius_agent_return_admin_url();
	}
	if ( is_object( $fs ) && method_exists( $fs, 'pricing_url' ) ) {
		return $fs->pricing_url( $billing_cycle, $trial );
	}
	return admin_url( 'admin.php?page=webinarignition-dashboard-pricing' );
}

/**
 * Activate premium folder when present (Free-only active install).
 *
 * @return bool True when premium code is active after call.
 */
function wi_freemius_maybe_activate_premium_plugin_for_agent() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return 'active' === wi_freemius_premium_code_state();
	}
	if ( ! function_exists( 'activate_plugin' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$state = wi_freemius_premium_code_state();
	if ( 'active' === $state ) {
		return true;
	}
	if ( 'installed_inactive' !== $state ) {
		return false;
	}
	$premium = wi_freemius_premium_plugin_basename();
	$free    = wi_freemius_free_plugin_basename();
	$result  = activate_plugin( $premium );
	if ( is_wp_error( $result ) ) {
		return false;
	}
	$keep_free_active = function_exists( 'wi_free_copy_supports_dual_activation' ) && wi_free_copy_supports_dual_activation();
	if ( is_plugin_active( $free ) && ! $keep_free_active ) {
		deactivate_plugins( $free );
	}
	return is_plugin_active( $premium );
}

/**
 * Remember agent upgrade context on pricing landing (Freemius SPA drops wi_agent_return on checkout=true).
 */
function wi_freemius_persist_agent_checkout_context() {
	if ( ! is_admin() || wp_doing_ajax() || ! is_user_logged_in() ) {
		return;
	}
	global $pagenow;
	if ( empty( $pagenow ) || 'admin.php' !== $pagenow ) {
		return;
	}
	$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
	$agent_pages = array( 'webinarignition-dashboard-pricing', 'webinarignition_agent', 'webinarignition-dashboard-account' );
	if ( ! in_array( $page, $agent_pages, true ) ) {
		return;
	}
	if ( empty( $_GET['wi_agent_return'] ) && empty( $_GET['wi_agent_ctx'] ) ) {
		return;
	}
	wi_freemius_set_agent_checkout_context();
}

/**
 * Account page after sync — redirect to KI-Agent when checkout started from wizard.
 */
function wi_freemius_maybe_finish_agent_checkout_on_account() {
	if ( wi_freemius_is_checkout_return_leg() || wp_doing_ajax() || ! is_user_logged_in() ) {
		return;
	}
	if ( ! wi_freemius_is_account_admin_page() ) {
		return;
	}
	wi_freemius_redirect_agent_if_checkout_pending();
}

/**
 * Skip manual download when premium already present; prefer auto_install when missing.
 */
function wi_freemius_intercept_agent_checkout_download_latest() {
	if ( ! is_admin() || wp_doing_ajax() || ! is_user_logged_in() ) {
		return;
	}
	if ( ! wi_freemius_get_agent_checkout_context() ) {
		return;
	}
	$action = isset( $_GET['fs_action'] ) ? sanitize_text_field( wp_unslash( $_GET['fs_action'] ) ) : '';
	if ( 'download_latest' !== $action ) {
		return;
	}
	$state = wi_freemius_premium_code_state();
	if ( 'active' === $state || 'installed_inactive' === $state ) {
		wi_freemius_redirect_agent_if_checkout_pending();
	}
	if ( 'missing' === $state && function_exists( 'webinarignition_fs' ) ) {
		$fs = webinarignition_fs();
		if ( is_object( $fs ) && method_exists( $fs, 'get_account_url' ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'auto_install'     => 'true',
						'wi_agent_return'  => '1',
					),
					$fs->get_account_url()
				)
			);
			exit;
		}
	}
}

/**
 * @return bool
 */
function wi_freemius_is_account_admin_page() {
	if ( ! is_admin() || wp_doing_ajax() ) {
		return false;
	}
	global $pagenow;
	if ( empty( $pagenow ) || 'admin.php' !== $pagenow ) {
		return false;
	}
	$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
	return 'webinarignition-dashboard-account' === $page;
}

/**
 * @return string
 */
function wi_freemius_get_checkout_base_url() {
	return defined( 'FS_CHECKOUT__ADDRESS' ) ? FS_CHECKOUT__ADDRESS : 'https://checkout.freemius.com';
}

/**
 * Whether checkout target URL uses the configured Freemius checkout host.
 *
 * @param string $target Full checkout URL.
 * @return bool
 */
function wi_freemius_is_valid_checkout_target_url( $target ) {
	$base = wi_freemius_get_checkout_base_url();
	return is_string( $target ) && 0 === strpos( $target, trailingslashit( $base ) );
}

/**
 * Path-style checkout URL with RFC3986 query encoding (return_url/cancel_url keep inner ?& intact).
 *
 * @param string               $path_base    Checkout path ending with /.
 * @param array<string,string> $query_params Query parameters.
 * @return string
 */
function wi_freemius_build_path_style_checkout_query_url( $path_base, array $query_params ) {
	$filtered = array();
	foreach ( $query_params as $key => $value ) {
		if ( is_array( $value ) || null === $value || '' === $value ) {
			continue;
		}
		$filtered[ (string) $key ] = (string) $value;
	}
	if ( empty( $filtered ) ) {
		return $path_base;
	}
	return $path_base . '?' . http_build_query( $filtered, '', '&', PHP_QUERY_RFC3986 );
}

/**
 * Register Freemius hooks for post-checkout agent redirect.
 */
function wi_freemius_register_agent_checkout_hooks() {
	if ( ! function_exists( 'webinarignition_fs' ) ) {
		return;
	}
	$fs = webinarignition_fs();
	if ( ! is_object( $fs ) || ! method_exists( $fs, 'add_action' ) ) {
		return;
	}
	$fs->add_action( 'after_license_change', 'wi_freemius_maybe_redirect_agent_after_checkout', 10, 2 );
	$fs->add_action( 'after_account_plan_sync', 'wi_freemius_maybe_redirect_agent_after_checkout_sync', 10, 1 );
}

/**
 * @param string $plan_change Plan change type from Freemius.
 * @param mixed  $plan        Plan object.
 */
function wi_freemius_maybe_redirect_agent_after_checkout( $plan_change, $plan ) {
	wi_freemius_redirect_agent_if_checkout_pending();
}

/**
 * @param string $plan_name Plan name after sync.
 */
function wi_freemius_maybe_redirect_agent_after_checkout_sync( $plan_name ) {
	wi_freemius_redirect_agent_if_checkout_pending();
}

/**
 * Redirect to KI-Agent when checkout was started from agent context and Plus/trial is active.
 */
function wi_freemius_redirect_agent_if_checkout_pending() {
	if ( ! is_admin() || wp_doing_ajax() || ! is_user_logged_in() ) {
		return;
	}
	if ( ! wi_freemius_get_agent_checkout_context() ) {
		return;
	}
	if ( ! wi_freemius_agent_checkout_license_ready() ) {
		return;
	}
	$state = wi_freemius_premium_code_state();
	if ( 'installed_inactive' === $state ) {
		if ( ! wi_freemius_maybe_activate_premium_plugin_for_agent() ) {
			return;
		}
		$state = wi_freemius_premium_code_state();
	}
	if ( 'missing' === $state ) {
		return;
	}
	if ( 'active' !== $state ) {
		return;
	}
	wi_freemius_clear_agent_checkout_context();
	wp_safe_redirect( wi_freemius_agent_return_admin_url() );
	exit;
}

/**
 * Build SDK-canonical standalone checkout URL (redirect mode + license sync).
 *
 * @param Freemius $fs            Freemius instance.
 * @param int      $plan_id       Plan ID.
 * @param string   $billing_cycle Billing cycle slug.
 * @param bool     $trial         Include trial in checkout context.
 * @return string|null
 */
function wi_freemius_build_sdk_standalone_checkout_url( $fs, $plan_id, $billing_cycle, $trial ) {
	if ( ! class_exists( 'FS_Checkout_Manager' ) ) {
		return null;
	}
	$checkout = FS_Checkout_Manager::instance();
	if ( ! is_object( $checkout ) || ! method_exists( $checkout, 'get_checkout_redirect_return_url' ) ) {
		return null;
	}
	$plugin_id = absint( $fs->get_id() );
	$plan_id   = absint( $plan_id );
	$currency  = ! empty( $_GET['currency'] ) ? wi_freemius_sanitize_checkout_currency( wp_unslash( $_GET['currency'] ) ) : 'usd';
	if ( null === $currency ) {
		$currency = 'usd';
	}
	$can_install = (
		( $fs->is_plugin() && current_user_can( 'install_plugins' ) ) ||
		( $fs->is_theme() && current_user_can( 'install_themes' ) )
	);
	$query_params = array(
		'plugin_id'      => (string) $plugin_id,
		'public_key'     => $fs->get_public_key(),
		'plugin_version' => $fs->get_plugin_version(),
		'mode'           => 'dashboard',
		'trial'          => $trial ? 'true' : 'false',
		'billing_cycle'  => $billing_cycle,
		'currency'       => $currency,
		'sdk_version'    => defined( 'WP_FS__SDK_VERSION' ) ? WP_FS__SDK_VERSION : '',
		'is_premium'     => $fs->is_premium() ? 'true' : 'false',
		'can_install'    => $can_install ? 'true' : 'false',
	);
	$query_params = array_merge( $query_params, wi_freemius_standalone_checkout_user_params() );
	if ( ! empty( $_GET['coupon'] ) ) {
		$coupon = sanitize_text_field( wp_unslash( $_GET['coupon'] ) );
		if ( '' !== trim( $coupon ) ) {
			$query_params['coupon'] = $coupon;
		}
	}
	$query_params['return_url'] = wi_freemius_append_agent_return_to_url( $checkout->get_checkout_redirect_return_url( $fs ) );
	$query_params['cancel_url'] = wi_freemius_agent_checkout_cancel_url( $fs, $billing_cycle, $trial );
	if ( function_exists( 'has_site_icon' ) && has_site_icon() ) {
		$query_params['cancel_icon'] = get_site_icon_url();
	}
	$query_params['_fs_dashboard_independent'] = true;
	$path_base = trailingslashit( wi_freemius_get_checkout_base_url() ) . 'plugin/' . $plugin_id . '/plan/' . $plan_id . '/';
	return wi_freemius_build_path_style_checkout_query_url( $path_base, $query_params );
}

/**
 * Post-purchase return leg from Freemius (process_redirect / checkout data) — do not rewrite or re-redirect.
 *
 * @return bool
 */
function wi_freemius_is_checkout_return_leg() {
	if ( ! is_admin() || wp_doing_ajax() ) {
		return false;
	}
	if ( function_exists( 'fs_request_get_bool' ) && fs_request_get_bool( 'process_redirect' ) ) {
		return true;
	}
	if ( function_exists( 'fs_request_get' ) && fs_request_get( '_fs_checkout_action' ) ) {
		return true;
	}
	if ( ! empty( $_GET['process_redirect'] ) ) {
		return true;
	}
	if ( ! empty( $_GET['_fs_checkout_action'] ) ) {
		return true;
	}
	return false;
}

/**
 * Path-style fallback when FS_Checkout_Manager API is unavailable.
 *
 * @param Freemius $fs            Freemius instance.
 * @param int      $plan_id       Plan ID.
 * @param string   $billing_cycle Billing cycle slug.
 * @param string   $currency      Currency code.
 * @param bool     $trial         Trial flag.
 * @return string
 */
function wi_freemius_build_path_style_checkout_fallback_url( $fs, $plan_id, $billing_cycle, $currency, $trial ) {
	$checkout_base = wi_freemius_get_checkout_base_url();
	$target        = trailingslashit( $checkout_base ) . 'plugin/' . absint( $fs->get_id() ) . '/plan/' . absint( $plan_id ) . '/';
	$params        = array(
		'billing_cycle' => $billing_cycle,
		'currency'      => $currency,
	);
	$params        = array_merge( $params, wi_freemius_standalone_checkout_user_params() );
	if ( ! empty( $_GET['coupon'] ) ) {
		$coupon = sanitize_text_field( wp_unslash( $_GET['coupon'] ) );
		if ( '' !== trim( $coupon ) ) {
			$params['coupon'] = $coupon;
		}
	}
	if ( class_exists( 'FS_Checkout_Manager' ) ) {
		$checkout = FS_Checkout_Manager::instance();
		if ( is_object( $checkout ) && method_exists( $checkout, 'get_checkout_redirect_return_url' ) ) {
			$params['return_url'] = wi_freemius_append_agent_return_to_url( $checkout->get_checkout_redirect_return_url( $fs ) );
		}
	}
	if ( empty( $params['return_url'] ) && method_exists( $fs, '_get_sync_license_url' ) ) {
		$params['return_url'] = wi_freemius_append_agent_return_to_url( $fs->_get_sync_license_url( $fs->get_id() ) );
	} elseif ( empty( $params['return_url'] ) && method_exists( $fs, 'get_account_url' ) ) {
		$params['return_url'] = wi_freemius_append_agent_return_to_url( $fs->get_account_url() );
	}
	$params['cancel_url'] = wi_freemius_agent_checkout_cancel_url( $fs, $billing_cycle, $trial );
	if ( $trial ) {
		$params['trial'] = 'true';
	}
	$params['mode']                        = 'dashboard';
	$params['_fs_dashboard_independent'] = true;
	return wi_freemius_build_path_style_checkout_query_url( $target, $params );
}

/**
 * Full admin.php pricing screen — never admin-ajax or other admin endpoints.
 *
 * @return bool
 */
function wi_freemius_is_pricing_admin_page() {
	if ( ! is_admin() || wp_doing_ajax() ) {
		return false;
	}
	global $pagenow;
	if ( empty( $pagenow ) || 'admin.php' !== $pagenow ) {
		return false;
	}
	$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
	return 'webinarignition-dashboard-pricing' === $page;
}

/**
 * Currency codes are validated/priced by Freemius itself (checkout.freemius.com); we only
 * need to pass through a clean lowercase code, not maintain our own currency whitelist.
 *
 * @param string $currency Currency code.
 * @return string|null
 */
function wi_freemius_sanitize_checkout_currency( $currency ) {
	$currency = strtolower( sanitize_text_field( (string) $currency ) );
	// Freemius checkout accepts geo "auto" (see checkout.freemius.com …&currency=auto).
	if ( 'auto' === $currency ) {
		return 'auto';
	}
	return ( '' !== $currency && preg_match( '/^[a-z]{3}$/', $currency ) ) ? $currency : null;
}

/**
 * @param string $billing_cycle Billing cycle slug.
 * @return string|null
 */
function wi_freemius_sanitize_checkout_billing_cycle( $billing_cycle ) {
	$allowed = array( 'monthly', 'annual', 'lifetime' );
	$billing_cycle = strtolower( sanitize_text_field( (string) $billing_cycle ) );
	return in_array( $billing_cycle, $allowed, true ) ? $billing_cycle : null;
}

/**
 * Freemius pricing.php overwrites $_GET currency with default_currency filter — honor deep-link currency.
 *
 * @param string $currency Default currency from Freemius.
 * @return string
 */
function wi_freemius_default_currency_from_request( $currency ) {
	if ( ! wi_freemius_is_pricing_admin_page() || empty( $_GET['currency'] ) ) {
		return $currency;
	}
	$from_request = wi_freemius_sanitize_checkout_currency( wp_unslash( $_GET['currency'] ) );
	return null !== $from_request ? $from_request : $currency;
}

/**
 * Strip trial=true from pricing URLs when the site cannot start another trial (paid upgrade path).
 */
function wi_freemius_pricing_normalize_trial_param() {
	if ( wi_freemius_is_checkout_return_leg() ) {
		return;
	}
	if ( ! wi_freemius_is_pricing_admin_page() || empty( $_GET['trial'] ) ) {
		return;
	}
	if ( ! function_exists( 'wi_freemius_pricing_url_should_include_trial' ) ) {
		return;
	}
	if ( wi_freemius_pricing_url_should_include_trial() ) {
		return;
	}

	// pricing.php merges $_GET into Freemius JS config — strip before render even if redirect fails.
	unset( $_GET['trial'] );
	unset( $_REQUEST['trial'] );

	$redirect_args = wp_unslash( $_GET );

	$clean = array();
	foreach ( $redirect_args as $key => $value ) {
		if ( is_array( $value ) ) {
			continue;
		}
		$clean[ $key ] = sanitize_text_field( (string) $value );
	}

	$redirect_to = add_query_arg( $clean, admin_url( 'admin.php' ) );
	wp_safe_redirect( $redirect_to );
	exit;
}

/**
 * Freemius pricing JS passes the install license into checkout; stale pricing_id breaks embedded checkout.
 */
function wi_freemius_repair_stale_license_pricing_id() {
	if ( ! wi_freemius_is_pricing_admin_page() || ! function_exists( 'wi_freemius_get_plan_by_id' ) ) {
		return;
	}
	$fs = function_exists( 'wi_freemius_get_fs_instance' ) ? wi_freemius_get_fs_instance() : null;
	if ( ! is_object( $fs ) || ! method_exists( $fs, '_get_license' ) || ! method_exists( $fs, 'has_active_valid_license' ) || ! $fs->has_active_valid_license() ) {
		return;
	}
	$license = $fs->_get_license();
	if ( ! is_object( $license ) || empty( $license->plan_id ) || empty( $license->pricing_id ) ) {
		return;
	}
	$plan = wi_freemius_get_plan_by_id( $license->plan_id );
	if ( ! is_object( $plan ) || wi_freemius_is_valid_pricing_id_for_plan( $plan, $license->pricing_id ) ) {
		return;
	}
	$cycle    = ! empty( $_GET['billing_cycle'] ) ? sanitize_text_field( wp_unslash( $_GET['billing_cycle'] ) ) : 'annual';
	$currency = ! empty( $_GET['currency'] ) ? sanitize_text_field( wp_unslash( $_GET['currency'] ) ) : 'usd';
	$resolved = wi_freemius_resolve_pricing_id( $plan, $cycle, 1, $currency );
	if ( null === $resolved ) {
		return;
	}
	$stale_pricing_id    = (string) $license->pricing_id;
	$license->pricing_id = $resolved;
}

/**
 * Normalize embedded checkout deep-links: strip empty coupon, invalid currency/cycle, plan_name slug.
 */
function wi_freemius_checkout_normalize_query_params() {
	if ( wi_freemius_is_checkout_return_leg() ) {
		return;
	}
	if ( ! wi_freemius_is_pricing_admin_page() || empty( $_GET['checkout'] ) ) {
		return;
	}

	$redirect_args = wp_unslash( $_GET );
	$needs_redirect = false;

	if ( ! empty( $redirect_args['trial'] ) && function_exists( 'wi_freemius_pricing_url_should_include_trial' ) && ! wi_freemius_pricing_url_should_include_trial() ) {
		unset( $redirect_args['trial'] );
		unset( $_GET['trial'] );
		unset( $_REQUEST['trial'] );
		$needs_redirect = true;
	}

	// Checkout iframe needs a live pricing_id; replace missing/stale IDs instead of stripping.
	if ( ! empty( $redirect_args['checkout'] ) && ! empty( $redirect_args['plan_id'] ) && function_exists( 'wi_freemius_get_plan_by_id' ) ) {
		$plan = wi_freemius_get_plan_by_id( absint( $redirect_args['plan_id'] ) );
		if ( is_object( $plan ) ) {
			$cycle    = ! empty( $redirect_args['billing_cycle'] ) ? $redirect_args['billing_cycle'] : 'annual';
			$currency = ! empty( $redirect_args['currency'] ) ? $redirect_args['currency'] : 'usd';
			$current  = ! empty( $redirect_args['pricing_id'] ) ? (string) absint( $redirect_args['pricing_id'] ) : '';
			$resolved = wi_freemius_resolve_pricing_id( $plan, $cycle, 1, $currency );
			if ( null !== $resolved && ( '' === $current || ! wi_freemius_is_valid_pricing_id_for_plan( $plan, $current ) ) ) {
				if ( $current !== $resolved ) {
					$redirect_args['pricing_id'] = $resolved;
					$_GET['pricing_id']          = $resolved;
					$_REQUEST['pricing_id']      = $resolved;
					$needs_redirect              = true;
				}
			}
		}
	}

	if ( isset( $redirect_args['plan_name'] ) ) {
		unset( $redirect_args['plan_name'] );
		$needs_redirect = true;
	}

	if ( isset( $redirect_args['coupon'] ) && '' === trim( (string) $redirect_args['coupon'] ) ) {
		unset( $redirect_args['coupon'] );
		$needs_redirect = true;
	} elseif ( ! empty( $redirect_args['coupon'] ) ) {
		$redirect_args['coupon'] = sanitize_text_field( (string) $redirect_args['coupon'] );
	}

	if ( ! empty( $redirect_args['currency'] ) ) {
		$currency = wi_freemius_sanitize_checkout_currency( $redirect_args['currency'] );
		if ( null === $currency ) {
			unset( $redirect_args['currency'] );
			$needs_redirect = true;
		} else {
			$redirect_args['currency'] = $currency;
		}
	}

	if ( ! empty( $redirect_args['billing_cycle'] ) ) {
		$billing_cycle = wi_freemius_sanitize_checkout_billing_cycle( $redirect_args['billing_cycle'] );
		if ( null === $billing_cycle ) {
			unset( $redirect_args['billing_cycle'] );
			$needs_redirect = true;
		} else {
			$redirect_args['billing_cycle'] = $billing_cycle;
		}
	}

	if ( ! empty( $redirect_args['pricing_id'] ) && empty( $redirect_args['checkout'] ) && function_exists( 'wi_freemius_get_plan_by_id' ) ) {
		$plan       = false;
		$plan_id_raw = isset( $redirect_args['plan_id'] ) ? absint( $redirect_args['plan_id'] ) : 0;
		if ( $plan_id_raw ) {
			$plan = wi_freemius_get_plan_by_id( $plan_id_raw );
		}
		$pricing_id = (string) absint( $redirect_args['pricing_id'] );
		if ( is_object( $plan ) ) {
			if ( ! wi_freemius_is_valid_pricing_id_for_plan( $plan, $pricing_id ) ) {
				$cycle    = ! empty( $redirect_args['billing_cycle'] ) ? $redirect_args['billing_cycle'] : 'annual';
				$currency = ! empty( $redirect_args['currency'] ) ? $redirect_args['currency'] : 'auto';
				$resolved = wi_freemius_resolve_pricing_id( $plan, $cycle, 1, $currency );
				if ( null !== $resolved ) {
					$redirect_args['pricing_id'] = $resolved;
				} else {
					unset( $redirect_args['pricing_id'] );
					unset( $redirect_args['checkout'] );
				}
				$needs_redirect = true;
			}
		} else {
			unset( $redirect_args['pricing_id'] );
			unset( $redirect_args['checkout'] );
			$needs_redirect = true;
		}
	}

	if ( ! $needs_redirect ) {
		return;
	}

	$clean = array();
	foreach ( $redirect_args as $key => $value ) {
		if ( is_array( $value ) ) {
			continue;
		}
		$clean[ $key ] = sanitize_text_field( (string) $value );
	}

	wp_safe_redirect( add_query_arg( $clean, admin_url( 'admin.php' ) ) );
	exit;
}

/**
 * Prefill params for standalone checkout.freemius.com (logged-in wp-admin user).
 *
 * @return array<string,string>
 */
function wi_freemius_standalone_checkout_user_params() {
	$params = array();
	$user   = wp_get_current_user();
	if ( ! ( $user instanceof WP_User ) || ! $user->exists() ) {
		return $params;
	}
	if ( is_email( $user->user_email ) ) {
		$params['user_email'] = sanitize_email( $user->user_email );
	}
	$first = trim( (string) $user->user_firstname );
	if ( '' === $first ) {
		$first = trim( (string) $user->display_name );
	}
	if ( '' !== $first ) {
		$params['user_firstname'] = sanitize_text_field( $first );
	}
	$last = trim( (string) $user->user_lastname );
	if ( '' !== $last ) {
		$params['user_lastname'] = sanitize_text_field( $last );
	}
	return $params;
}

/**
 * Standalone checkout: path-style Freemius URL + mode=dashboard + SDK process_redirect return_url.
 * Root get_full_checkout_url() with pricing_id/s_ctx_* breaks checkout for this product.
 */
function wi_freemius_redirect_standalone_checkout() {
	if ( wi_freemius_is_checkout_return_leg() ) {
		return;
	}
	if ( ! wi_freemius_is_pricing_admin_page() || empty( $_GET['checkout'] ) ) {
		return;
	}
	$plan_id = isset( $_GET['plan_id'] ) ? absint( $_GET['plan_id'] ) : 0;
	if ( ! $plan_id || ! function_exists( 'wi_freemius_get_plan_by_id' ) ) {
		return;
	}
	$plan = wi_freemius_get_plan_by_id( $plan_id );
	if ( ! is_object( $plan ) ) {
		return;
	}
	$fs = function_exists( 'wi_freemius_get_fs_instance' ) ? wi_freemius_get_fs_instance() : null;
	if ( ! is_object( $fs ) || ! method_exists( $fs, 'get_id' ) ) {
		return;
	}

	$billing_cycle = ! empty( $_GET['billing_cycle'] ) ? wi_freemius_sanitize_checkout_billing_cycle( wp_unslash( $_GET['billing_cycle'] ) ) : 'annual';
	if ( null === $billing_cycle || '' === $billing_cycle ) {
		$billing_cycle = 'annual';
	}
	$currency = ! empty( $_GET['currency'] ) ? wi_freemius_sanitize_checkout_currency( wp_unslash( $_GET['currency'] ) ) : 'usd';
	if ( null === $currency ) {
		$currency = 'usd';
	}
	$trial = ! empty( $_GET['trial'] ) && function_exists( 'wi_freemius_pricing_url_should_include_trial' ) && wi_freemius_pricing_url_should_include_trial();

	$target = wi_freemius_build_sdk_standalone_checkout_url( $fs, $plan_id, $billing_cycle, $trial );
	if ( ! is_string( $target ) || ! wi_freemius_is_valid_checkout_target_url( $target ) ) {
		$target = wi_freemius_build_path_style_checkout_fallback_url( $fs, $plan_id, $billing_cycle, $currency, $trial );
	}
	if ( ! wi_freemius_is_valid_checkout_target_url( $target ) ) {
		return;
	}

	// External Freemius host — wp_safe_redirect blocks off-site URLs.
	wp_redirect( $target );
	exit;
}
