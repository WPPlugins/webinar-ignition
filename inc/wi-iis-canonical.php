<?php
/**
 * Safety-net for redirect_canonical on IIS Non-ASCII pretty permalinks.
 *
 * If WordPress wants to redirect a working ?page_id= request to a Non-ASCII
 * pretty URL that the host cannot resolve, keep the page_id URL instead.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_iis_canonical_redirect_safety_net' ) ) {
	/**
	 * @param string|false $redirect_url Proposed canonical URL.
	 * @param string       $requested_url Current request URL.
	 * @return string|false
	 */
	function wi_iis_canonical_redirect_safety_net( $redirect_url, $requested_url ) {
		if ( false === $redirect_url || '' === (string) $redirect_url ) {
			return $redirect_url;
		}
		if ( ! function_exists( 'wi_iis_is_microsoft_iis' ) || ! wi_iis_is_microsoft_iis() ) {
			return $redirect_url;
		}

		$requested = (string) $requested_url;
		$target    = (string) $redirect_url;

		// Only intervenes when the current request is an explicit page_id/p lookup.
		$has_id_query = ( false !== strpos( $requested, 'page_id=' ) || false !== strpos( $requested, '?p=' ) || false !== strpos( $requested, '&p=' ) );
		if ( ! $has_id_query ) {
			return $redirect_url;
		}

		$path = (string) wp_parse_url( $target, PHP_URL_PATH );
		if ( '' === $path || '/' === $path ) {
			return $redirect_url;
		}

		// Non-ASCII path segment → risk of IIS soft-fail to home.
		if ( ! preg_match( '/[^\x00-\x7F]/', rawurldecode( $path ) ) ) {
			return $redirect_url;
		}

		return false;
	}
	add_filter( 'redirect_canonical', 'wi_iis_canonical_redirect_safety_net', 10, 2 );
}
