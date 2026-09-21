<?php
/**
 * Restore original REQUEST_URI on IIS when URL Rewrite mangles Non-ASCII paths.
 *
 * Only runs when Microsoft-IIS is detected and UNENCODED_URL (or X-Original-URL)
 * is present. Apache/nginx are unchanged.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_iis_is_microsoft_iis' ) ) {
	/**
	 * @return bool
	 */
	function wi_iis_is_microsoft_iis() {
		if ( ! empty( $_SERVER['IIS_UrlRewriteModule'] ) ) {
			return true;
		}
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? (string) $_SERVER['SERVER_SOFTWARE'] : '';
		return ( false !== stripos( $software, 'Microsoft-IIS' ) || false !== stripos( $software, 'IIS/' ) );
	}
}

if ( ! function_exists( 'wi_iis_restore_unencoded_request_uri' ) ) {
	/**
	 * Copy UNENCODED_URL into REQUEST_URI when they differ (IIS Non-ASCII permalinks).
	 *
	 * @return bool True when REQUEST_URI was updated.
	 */
	function wi_iis_restore_unencoded_request_uri() {
		if ( ! wi_iis_is_microsoft_iis() ) {
			return false;
		}

		$original = '';
		if ( ! empty( $_SERVER['UNENCODED_URL'] ) && is_string( $_SERVER['UNENCODED_URL'] ) ) {
			$original = (string) $_SERVER['UNENCODED_URL'];
		} elseif ( ! empty( $_SERVER['HTTP_X_ORIGINAL_URL'] ) && is_string( $_SERVER['HTTP_X_ORIGINAL_URL'] ) ) {
			$original = (string) $_SERVER['HTTP_X_ORIGINAL_URL'];
		}

		if ( function_exists( 'wp_unslash' ) ) {
			$original = wp_unslash( $original );
		}
		if ( '' === $original ) {
			return false;
		}

		// Must be a path (optionally with query), never a scheme/host injection.
		if ( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $original ) || false !== strpos( $original, "\n" ) || false !== strpos( $original, "\r" ) ) {
			return false;
		}
		if ( isset( $original[0] ) && '/' !== $original[0] ) {
			$original = '/' . ltrim( $original, '/' );
		}

		$current = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
		if ( $current === $original ) {
			return false;
		}

		$_SERVER['REQUEST_URI'] = $original;
		return true;
	}

	// Run immediately on include (before WP::parse_request).
	wi_iis_restore_unencoded_request_uri();
}
