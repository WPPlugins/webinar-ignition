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
add_action( 'admin_init', 'wi_freemius_repair_partial_optin_return', 103 );
add_action( 'webinarignition_fs_loaded', 'wi_freemius_register_agent_checkout_hooks' );
add_filter( 'default_currency', 'wi_freemius_default_currency_from_request', 10, 1 );
// §6: delivered CTA content (shipped example offer, stored CTAs, template JSON) builds WI's own
// checkout URL by hand — the site context can only be added while it is delivered. Registered
// here as well as at the one render point (inc/callback.php, webinarignition_cta_replace_placeholders)
// so the page-render path stays covered even if that single call is ever reverted; the rewrite is
// idempotent, so both firing is a no-op.
add_filter( 'webinarignition_additional_cta_content', 'wi_freemius_cta_attach_install_data', 20, 1 );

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
 * Site/user context for the hosted checkout — the SDK's own `install_data` parameter.
 *
 * Der Checkout kann ohne diesen Block die Installation dieser Seite nicht anlegen und
 * antwortet dann mit `pending_activation`: der Kunde bekommt den Lizenzschlüssel per
 * Mail und muss ihn selbst eintippen (Befund §6, Bild 4). Das SDK schickt genau diesen
 * Block in seinen eigenen Weiterleitungen mit — siehe
 * `vendor/freemius/templates/checkout/redirect.php:54-69` („… the context information of
 * the user will be shared with Freemius in order to complete the purchase workflow and
 * activate the license for the right user"). Wir bauen die Checkout-URL von Hand und
 * hatten ihn nie dabei.
 *
 * Nur SDK-öffentliche Aufrufe, Vendor bleibt unberührt.
 *
 * @param Freemius $fs        Freemius instance.
 * @param int      $plugin_id Freemius plugin ID.
 * @return string JSON (leer, wenn das SDK die Felder nicht hergibt).
 */
function wi_freemius_checkout_install_data_json( $fs, $plugin_id ) {
	if ( ! is_object( $fs ) || ! method_exists( $fs, 'get_opt_in_params' ) ) {
		return '';
	}

	$activation_url = null;
	if ( method_exists( $fs, '_get_admin_page_url' ) && method_exists( $fs, 'get_unique_affix' ) ) {
		$activation_url = $fs->_get_admin_page_url(
			'',
			array(
				'fs_action' => $fs->get_unique_affix() . '_activate_new',
				'plugin_id' => absint( $plugin_id ),
			)
		);
	} elseif ( method_exists( $fs, 'get_account_url' ) ) {
		$activation_url = $fs->get_account_url();
	}

	$install_data = $fs->get_opt_in_params();
	if ( ! is_array( $install_data ) ) {
		return '';
	}

	// get_unique_affix() is used for the nonce action on both sides — the branch above needs it
	// to BUILD the URL, the fallback below (get_account_url) does not. Without this check the
	// fallback branch would call it unchecked (prüfer note 2026-09-29: `:437` outside the guard).
	if ( is_string( $activation_url ) && '' !== $activation_url && function_exists( 'fs_nonce_url' ) && method_exists( $fs, 'get_unique_affix' ) ) {
		$install_data['activation_url'] = fs_nonce_url( $activation_url, $fs->get_unique_affix() . '_activate_new' );
	}

	$json = wp_json_encode( $install_data );

	return is_string( $json ) ? $json : '';
}

/**
 * Whether THIS request may buy FOR this install — the site-owner context (§6, 2026-09-29).
 *
 * `install_data` is not a prefill: it binds a purchase to exactly one install. Measured in the
 * checkout bundle 2026-09-29 (`https://checkout.freemius.com/assets/js/checkout.min.js`):
 *
 *   receiveInstall(e){ e(this.context.sdkInstallData) }
 *   forwardInstall(e){ … "install" … }
 *   r = function(e,t){ const n = new URL(this.context.returnUrl);
 *                      n.searchParams.set("_fs_checkout_action", e);
 *                      n.searchParams.set("_fs_checkout_data", JSON.stringify(t));
 *                      window.location.href = n.toString(); }
 *
 * The purchase leg therefore posts the install context back as `_fs_checkout_action=install`
 * (with the site's own `activation_url` in it). Server-side the same data decides
 * `install` vs. `pending_activation`.
 *
 * A delivered CTA (WI's shipped example offer) is shown to the HOST'S AUDIENCE — people who do
 * not own this site and would install the plugin on their own site afterwards. Sending THIS
 * site's context there would hand their licence to the host's install. So only the site owner
 * gets it, exactly the SDK's own criterion for its install flow (`can_install`,
 * `wi_freemius_build_sdk_standalone_checkout_url():468-471`). Everyone else keeps today's
 * behaviour — `pending_activation` + key by e-mail — which IS the correct Freemius flow for a
 * buyer whose own site is not this one.
 *
 * @return bool
 */
function wi_freemius_cta_install_data_is_for_this_site() {
	if ( ! function_exists( 'is_user_logged_in' ) || ! function_exists( 'current_user_can' ) ) {
		return false;
	}
	if ( ! is_user_logged_in() ) {
		return false;
	}
	return current_user_can( 'install_plugins' ) || current_user_can( 'install_themes' );
}

/**
 * The raw SDK context JSON for this request — '' when unavailable. Memoised: the room polls
 * this on every CTA request, the block must be built at most once per request.
 *
 * @return string
 */
function wi_freemius_cta_install_data_json() {
	static $json = null;
	if ( null !== $json ) {
		return $json;
	}
	$json = '';
	if ( ! wi_freemius_cta_install_data_is_for_this_site() || ! function_exists( 'webinarignition_fs' ) ) {
		return $json;
	}
	$fs = webinarignition_fs();
	if ( ! is_object( $fs ) || ! method_exists( $fs, 'get_id' ) ) {
		return $json;
	}
	$context = wi_freemius_checkout_install_data_json( $fs, $fs->get_id() );
	if ( is_string( $context ) ) {
		$json = $context;
	}
	return $json;
}

/**
 * `install_data=<urlencoded JSON>` for this request — '' when unavailable.
 *
 * @return string
 */
function wi_freemius_cta_install_data_query_fragment() {
	$json = wi_freemius_cta_install_data_json();
	return '' === $json ? '' : 'install_data=' . rawurlencode( $json );
}

/**
 * Separator/escaping style used by the URL as it sits in the delivered content.
 *
 * @param string $url Matched checkout URL (as it appears in the HTML/shortcode).
 * @return string '&amp;', '&#038;' or '&'.
 */
function wi_freemius_cta_url_entity_style( $url ) {
	if ( false !== strpos( $url, '&amp;' ) ) {
		return '&amp;';
	}
	if ( false !== strpos( $url, '&#038;' ) || false !== strpos( $url, '&#38;' ) ) {
		return '&#038;';
	}
	return '&';
}

/**
 * The SDK's own context for a dashboard-independent standalone checkout — the three parameters
 * that make the CTA purchase work like the pricing-page purchase (Tobias' choice A, 2026-10-05).
 *
 * Measured before building (rohdaten/13-cta-kasse-mode-dashboard-befund.txt):
 * - `mode=dashboard` is what makes the hosted checkout READ the URL's `install_data` at all —
 *   without it `context.sdkInstallData` stays `null` and the purchase would still end in
 *   `pending_activation` (licence key by e-mail).
 * - the post-purchase leg posts the install context back to `return_url`
 *   (`checkout.min.js`: `… const n = new URL(this.context.returnUrl); n.searchParams.set(
 *   "_fs_checkout_action", e); window.location.href = n.toString()`). With an empty `return_url`
 *   that throws — the buyer would be stuck right after paying. So `return_url` is mandatory here.
 *
 * Nothing invented: `mode=dashboard` is the SDK's own checkout mode
 * (`vendor/freemius/includes/managers/class-fs-checkout-manager.php:84`), `return_url` its own
 * return leg (`vendor/freemius/templates/checkout/redirect.php:36`), `cancel_url` its own pricing
 * URL (`…/redirect.php:40-43`) and `_fs_dashboard_independent` is set by both. Only SDK-public
 * calls, `vendor/**` untouched.
 *
 * @param array<string,string> $existing Already present query params of the CTA URL.
 * @return array<string,string>
 */
function wi_freemius_cta_checkout_context_params( array $existing = array() ) {
	$params = array(
		'mode'                     => 'dashboard',
		'_fs_dashboard_independent' => '1',
	);

	if ( ! function_exists( 'webinarignition_fs' ) ) {
		return $params;
	}
	$fs = webinarignition_fs();
	if ( ! is_object( $fs ) ) {
		return $params;
	}

	if ( method_exists( $fs, 'get_id' ) ) {
		$params['plugin_id'] = (string) $fs->get_id();
	}
	if ( method_exists( $fs, 'get_public_key' ) ) {
		$params['public_key'] = (string) $fs->get_public_key();
	}
	if ( method_exists( $fs, 'get_plugin_version' ) ) {
		$params['plugin_version'] = (string) $fs->get_plugin_version();
	}

	if ( method_exists( $fs, 'checkout_url' ) && method_exists( $fs, 'get_unique_affix' ) && function_exists( 'fs_nonce_url' ) ) {
		// The SDK's own return leg, built with a STABLE context: `get_checkout_redirect_return_url()`
		// takes `billing_cycle`/`trial` from the CURRENT request — inside the room's AJAX poll that
		// would yield an empty `billing_cycle` and an admin-ajax `_wp_http_referer`, so we pass the
		// CTA's own cycle. The nonce action mirrors FS_Checkout_Manager::get_checkout_redirect_nonce_action()
		// (vendor/freemius/includes/managers/class-fs-checkout-manager.php:282-284, private — hence
		// mirrored here); only public SDK methods are called.
		// `_wp_http_referer` is deliberately omitted: vendor/freemius/templates/checkout/process-redirect.php
		// never reads it — it verifies the nonce and redirects to `_get_sync_license_url()`.
		$cycle = isset( $existing['billing_cycle'] ) && '' !== (string) $existing['billing_cycle']
			? (string) $existing['billing_cycle']
			: 'monthly';
		$return_base = $fs->checkout_url( $cycle, false, array( 'process_redirect' => 'true' ) );
		if ( is_string( $return_base ) && '' !== $return_base ) {
			$params['return_url'] = fs_nonce_url( $return_base, $fs->get_unique_affix() . '_checkout_redirect' );
		}
	} elseif ( class_exists( 'FS_Checkout_Manager' ) ) {
		$checkout = FS_Checkout_Manager::instance();
		if ( is_object( $checkout ) && method_exists( $checkout, 'get_checkout_redirect_return_url' ) ) {
			$return_url = $checkout->get_checkout_redirect_return_url( $fs );
			if ( is_string( $return_url ) && '' !== $return_url ) {
				$params['return_url'] = $return_url;
			}
		}
	}

	if ( method_exists( $fs, 'pricing_url' ) ) {
		$cycle = isset( $existing['billing_cycle'] ) ? (string) $existing['billing_cycle'] : 'monthly';
		$cancel_url = $fs->pricing_url( $cycle, false );
		if ( is_string( $cancel_url ) && '' !== $cancel_url ) {
			$params['cancel_url'] = $cancel_url;
		}
	}

	return $params;
}

/**
 * Attach the site context to WebinarIgnition's OWN hand-built checkout URLs inside delivered
 * CTA content — at delivery time, because the context is session-bound.
 *
 * Why here and not in the stored default: `wi_webinarignition_default_live_ctas_for_new_campaign()`
 * (inc/callback2.php:412), the evergreen twin (`:393`), `webinarignition_create_callback()` (`:1927`)
 * and the two shipped template JSONs (`wi-base-template.json` → `live_ctas/1/response`,
 * `wi-base-template-evergreen.json` → `auto_action_copy`) are STATIC strings stored in the
 * campaign. `install_data`/`return_url` carry nonces that expire, so a value baked in at create
 * time would be stale — and a site context baked into a shipped JSON would be wrong for every
 * other site. Hence: never bake it, always resolve it on the way out.
 *
 * The addressee's own params (`billing_cycle`, `hide_coupon`, `trial=paid`, `currency=auto`,
 * `locale=auto`, `affiliate_user_id`, `user_email={EMAIL}` …) are kept byte for byte; only the
 * SDK's context is merged in. Existing `install_data` is left as-is (idempotent), so the filter
 * and the render-point call cannot double-append.
 *
 * @param string $content CTA HTML / URL string after placeholder replacement.
 * @return string
 */
function wi_freemius_cta_attach_install_data( $content ) {
	if ( ! is_string( $content ) || '' === $content ) {
		return $content;
	}
	if ( ! wi_freemius_cta_install_data_is_for_this_site() ) {
		return $content;
	}
	// Cheap pre-check before any regex work (every poll, every CTA).
	if ( false === strpos( $content, 'checkout.freemius.com/plugin/7606' ) ) {
		return $content;
	}
	$install_data = wi_freemius_cta_install_data_json();
	if ( '' === $install_data ) {
		return $content;
	}

	$rewritten = preg_replace_callback(
		'~https://checkout\.freemius\.com/[^\s"\'\]<>&]+(?:(?:&(?:amp;|#0*38;|#x0*26;)?)[^\s"\'\]<>&]+)*(?:&(?:amp;|#0*38;|#x0*26;)?)?~',
		static function ( $matches ) use ( $install_data ) {
			$raw = (string) $matches[0];
			// Decode the entity separators first, then work on a real URL.
			$plain = str_replace(
				array( '&amp;', '&#038;', '&#38;', '&#x26;' ),
				'&',
				$raw
			);
			$parts = wp_parse_url( $plain );
			if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
				return $raw;
			}

			$query = array();
			if ( ! empty( $parts['query'] ) ) {
				parse_str( $parts['query'], $query );
			}
			if ( isset( $query['install_data'] ) ) {
				return $raw; // already done
			}

			$query = array_merge( wi_freemius_cta_checkout_context_params( $query ), $query );
			if ( ! isset( $query['install_data'] ) || '' === (string) $query['install_data'] ) {
				$query['install_data'] = $install_data;
			}

			$url = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['path'] ) ? $parts['path'] : '' );
			$url .= '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );

			// http_build_query() percent-encodes every value, so a raw `&` is only the separator.
			return str_replace( '&', wi_freemius_cta_url_entity_style( $raw ), $url );
		},
		$content
	);

	return is_string( $rewritten ) ? $rewritten : $content;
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
	// Site/user context — must be there BEFORE the checkout is opened, otherwise Freemius
	// cannot create this site's install and answers `pending_activation` (license key by
	// e-mail, typed by the customer).
	$install_data = wi_freemius_checkout_install_data_json( $fs, $plugin_id );
	if ( '' !== $install_data ) {
		$query_params['install_data'] = $install_data;
	}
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
 * Local valid-license check (same evidence the pending banner is gated on in
 * inc/wi-optin-pending-ui.php).
 *
 * @param object $fs Freemius instance.
 * @return bool
 */
function wi_freemius_local_license_is_valid( $fs ) {
	if ( ! is_object( $fs ) ) {
		return false;
	}
	// is_paying() is the precise "purchase landed" signal (registered, paid, non-trial).
	// has_active_valid_license() alone also matches trials — fall back only when needed.
	if ( method_exists( $fs, 'is_paying' ) ) {
		return (bool) $fs->is_paying();
	}
	if ( method_exists( $fs, 'has_active_valid_license' ) ) {
		return (bool) $fs->has_active_valid_license();
	}
	return false;
}

/**
 * Stable fingerprint of the current license/site so the repair runs once per state, not per load.
 *
 * @param object $fs Freemius instance.
 * @return string Empty when neither license nor site id is known.
 */
function wi_freemius_partial_optin_fingerprint( $fs ) {
	if ( ! is_object( $fs ) ) {
		return '';
	}
	$license_id = 0;
	if ( method_exists( $fs, '_get_license' ) ) {
		$license = $fs->_get_license();
		if ( is_object( $license ) && ! empty( $license->id ) ) {
			$license_id = (int) $license->id;
		}
	}
	$site_id = 0;
	if ( method_exists( $fs, 'get_site' ) ) {
		$site = $fs->get_site();
		if ( is_object( $site ) && ! empty( $site->id ) ) {
			$site_id = (int) $site->id;
		}
	}
	if ( 0 === $license_id && 0 === $site_id ) {
		return '';
	}
	return 'l' . $license_id . '-s' . $site_id;
}

/**
 * Repair a half-finished checkout return instead of waiting for the confirmation e-mail.
 *
 * The second checkout step (Freemius opt-in) can die mid-flight — measured 2026-10-05: the Breeze
 * object-cache drop-in hit the 256M limit and the request ended in a PHP fatal before the licenses
 * were stored, leaving `is_pending_activation` stuck while the purchase itself had landed.
 *
 * When the local record already carries a valid license but the pending flag is still set, that
 * flag is demonstrably stale. Instead of asking the host to click a mail link again, re-enter the
 * SDK's own license-sync path once (the same `*_sync_license` action the Account page uses) so the
 * install/plan state is reconciled from Freemius. The sync runs exactly once per license — a
 * fingerprint option stops a stalled flag from turning into a redirect loop.
 *
 * @return void
 */
function wi_freemius_repair_partial_optin_return() {
	if ( ! is_admin() || wp_doing_ajax() || is_network_admin() || ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	// Never step in while Freemius is still processing its own return leg.
	if ( wi_freemius_is_checkout_return_leg() ) {
		return;
	}
	// Never swallow a form submission / settings save (admin-post.php, self-posting screens).
	if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' !== strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) ) {
		return;
	}
	$fs = function_exists( 'webinarignition_fs' ) ? webinarignition_fs() : null;
	if ( ! is_object( $fs ) || ! method_exists( $fs, 'is_pending_activation' ) || ! method_exists( $fs, '_get_sync_license_url' ) ) {
		return;
	}
	if ( ! $fs->is_pending_activation() ) {
		return;
	}
	// Only a valid paid license makes the leftover pending flag demonstrably stale.
	if ( ! wi_freemius_local_license_is_valid( $fs ) ) {
		return;
	}
	// Already inside the sync request the SDK itself triggered? Let it finish.
	if ( function_exists( 'fs_request_is_action' ) && method_exists( $fs, 'get_unique_affix' )
		&& fs_request_is_action( $fs->get_unique_affix() . '_sync_license' ) ) {
		return;
	}
	$fingerprint = wi_freemius_partial_optin_fingerprint( $fs );
	if ( '' === $fingerprint || get_option( 'wi_freemius_optin_repair_done', '' ) === $fingerprint ) {
		return;
	}
	// Belt and suspenders against a redirect loop: a short-lived lock on top of the persistent
	// fingerprint, so even a failing option store can never bounce the admin on every load.
	$lock_key = 'wi_freemius_optin_repair_lock_' . get_current_user_id();
	if ( get_transient( $lock_key ) ) {
		return;
	}
	$sync_url = $fs->_get_sync_license_url();
	if ( ! is_string( $sync_url ) || '' === $sync_url ) {
		return;
	}
	set_transient( $lock_key, 1, HOUR_IN_SECONDS );
	update_option( 'wi_freemius_optin_repair_done', $fingerprint, false );
	// Only leave the page when the claim really persisted; a failed write must not loop.
	if ( get_option( 'wi_freemius_optin_repair_done', '' ) !== $fingerprint ) {
		return;
	}
	wp_safe_redirect( $sync_url );
	exit;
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
	$install_data = wi_freemius_checkout_install_data_json( $fs, $fs->get_id() );
	if ( '' !== $install_data ) {
		$params['install_data'] = $install_data;
	}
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
