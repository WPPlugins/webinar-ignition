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

add_action( 'admin_init', 'wi_freemius_checkout_normalize_query_params', 3 );
add_filter( 'default_currency', 'wi_freemius_default_currency_from_request', 10, 1 );

/**
 * @return bool
 */
function wi_freemius_is_pricing_admin_page() {
	if ( ! is_admin() ) {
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
 * Normalize embedded checkout deep-links: strip empty coupon, invalid currency/cycle, plan_name slug.
 */
function wi_freemius_checkout_normalize_query_params() {
	if ( ! wi_freemius_is_pricing_admin_page() || empty( $_GET['checkout'] ) ) {
		return;
	}

	$redirect_args = wp_unslash( $_GET );
	$needs_redirect = false;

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
