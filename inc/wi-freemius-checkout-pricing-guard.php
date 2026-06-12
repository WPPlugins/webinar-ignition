<?php
/**
 * Freemius in-dashboard checkout: use ?licenses= (hosted-checkout model), not ?pricing_id=.
 * Fixes "Invalid pricing id" when pricing_id is stale or mismatched (e.g. tier4a VIP plan 34906).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', 'wi_freemius_maybe_sync_plans_on_pricing_page', 4 );
add_action( 'admin_init', 'wi_freemius_checkout_normalize_to_licenses_param', 5 );

/**
 * Refresh Freemius plan pricing cache after dashboard plan edits (throttled).
 */
function wi_freemius_maybe_sync_plans_on_pricing_page() {
	if ( ! is_admin() ) {
		return;
	}

	$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
	if ( 'webinarignition-dashboard-pricing' !== $page ) {
		return;
	}

	if ( get_transient( 'wi_fs_plans_synced' ) ) {
		return;
	}

	if ( function_exists( 'webinarignition_fs' ) ) {
		$fs = webinarignition_fs();
		if (
			is_object( $fs )
			&& method_exists( $fs, '_sync_plans' )
			&& method_exists( $fs, 'is_registered' )
			&& $fs->is_registered()
		) {
			$fs->_sync_plans();
			set_transient( 'wi_fs_plans_synced', 1, HOUR_IN_SECONDS );
		}
	}
}

/**
 * Redirect checkout deep-links from pricing_id to licenses (matches checkout.freemius.com/.../licenses/N/).
 */
function wi_freemius_checkout_normalize_to_licenses_param() {
	if ( ! is_admin() || empty( $_GET['checkout'] ) || empty( $_GET['pricing_id'] ) ) {
		return;
	}

	$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
	if ( 'webinarignition-dashboard-pricing' !== $page ) {
		return;
	}

	$pricing_id = absint( $_GET['pricing_id'] );
	if ( $pricing_id < 1 ) {
		return;
	}

	$licenses = 0;
	if ( isset( $_GET['licenses'] ) && '' !== (string) wp_unslash( $_GET['licenses'] ) ) {
		$licenses = absint( $_GET['licenses'] );
	}
	if ( $licenses < 1 ) {
		$from_cache = wi_freemius_pricing_licenses_from_cache( $pricing_id );
		$licenses   = ( null !== $from_cache && $from_cache > 0 ) ? $from_cache : 1;
	}

	$redirect_args = wp_unslash( $_GET );
	unset( $redirect_args['pricing_id'] );
	$redirect_args['licenses'] = (string) $licenses;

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
 * @param int $pricing_id Freemius pricing row id.
 * @return int|null License count for that pricing row, or null if unknown.
 */
function wi_freemius_pricing_licenses_from_cache( $pricing_id ) {
	static $map = null;

	$pricing_id = absint( $pricing_id );
	if ( $pricing_id < 1 ) {
		return null;
	}

	if ( null === $map ) {
		$map   = array();
		$cache = get_option( 'fs_api_cache' );
		if ( ! empty( $cache ) ) {
			wi_freemius_walk_pricing_cache( $cache, $map );
		}
	}

	return isset( $map[ $pricing_id ] ) ? (int) $map[ $pricing_id ] : null;
}

/**
 * @param mixed $data fs_api_cache subtree.
 * @param array $map  pricing_id => licenses (by reference).
 */
function wi_freemius_walk_pricing_cache( $data, array &$map ) {
	if ( is_object( $data ) ) {
		if ( ! empty( $data->pricing ) && is_array( $data->pricing ) ) {
			foreach ( $data->pricing as $pricing ) {
				$pricing = (object) $pricing;
				if ( ! empty( $pricing->id ) && isset( $pricing->licenses ) ) {
					$map[ (int) $pricing->id ] = (int) $pricing->licenses;
				}
			}
		}
		foreach ( get_object_vars( $data ) as $child ) {
			wi_freemius_walk_pricing_cache( $child, $map );
		}
		return;
	}

	if ( is_array( $data ) ) {
		foreach ( $data as $child ) {
			wi_freemius_walk_pricing_cache( $child, $map );
		}
	}
}
