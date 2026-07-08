<?php
/**
 * Engine-Group helper — thin read-only layer on top of wi_campaign_type_{id}.
 *
 * Loaded very early (plugins_loaded prio 1 via webinarignition.php) so every
 * subsequent file can call wi_is_hc() / wi_is_gb() without a load-order
 * dependency on wi-router.php or wi-theme-capability.php.
 *
 * Groups: 'hc' (HardCoded, legacy seit 2013) | 'gb' (Gutenberg)
 * Modes under 'hc': legacy, hc_sc_custom
 * Modes under 'gb': gutenberg, gb_sc_custom, gb_high_capacity
 *
 * Admin settings scope (P22): use wi_is_hc() / wi_is_gb() for which settings
 * groups render and save. wi_get_page_mode() is page render routing only — do
 * not use it to re-enable HC registration accordions on GB campaigns.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_get_engine_group' ) ) {
	/**
	 * Return the engine group for a campaign.
	 *
	 * Reads the persisted `wi_campaign_type_{id}` option (set by the
	 * wi-campaign-type-migration.php classifier). Falls back to 'none' for
	 * invalid IDs or campaigns not yet classified.
	 *
	 * @param int $campaign_id Campaign / webinar ID.
	 * @return string 'hc' | 'gb' | 'none'
	 */
	function wi_get_engine_group( $campaign_id ) {
		static $cache = array();
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return 'none';
		}
		if ( isset( $cache[ $campaign_id ] ) ) {
			return $cache[ $campaign_id ];
		}
		$stored = (string) get_option( 'wi_campaign_type_' . $campaign_id, '' );
		if ( 'hc' === $stored || 'gb' === $stored ) {
			$cache[ $campaign_id ] = $stored;
			return $stored;
		}
		// Not yet classified — attempt live classification if the full classifier is available.
		if ( function_exists( 'wi_get_campaign_type' ) ) {
			$type = wi_get_campaign_type( $campaign_id );
			if ( 'hc' === $type || 'gb' === $type ) {
				$cache[ $campaign_id ] = $type;
				return $type;
			}
		}
		$cache[ $campaign_id ] = 'none';
		return 'none';
	}
}

if ( ! function_exists( 'wi_is_hc' ) ) {
	/**
	 * True when the campaign uses the HardCoded (legacy) engine.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return bool
	 */
	function wi_is_hc( $campaign_id ) {
		return 'hc' === wi_get_engine_group( (int) $campaign_id );
	}
}

if ( ! function_exists( 'wi_is_gb' ) ) {
	/**
	 * True when the campaign uses the Gutenberg engine.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return bool
	 */
	function wi_is_gb( $campaign_id ) {
		return 'gb' === wi_get_engine_group( (int) $campaign_id );
	}
}

if ( ! function_exists( 'wi_engine_modes' ) ) {
	/**
	 * Canonical page-mode values that belong to a given engine group.
	 *
	 * @param string $group 'hc' or 'gb'.
	 * @return string[]
	 */
	function wi_engine_modes( $group ) {
		if ( 'hc' === $group ) {
			return array( 'legacy', 'hc_sc_custom' );
		}
		if ( 'gb' === $group ) {
			return array( 'gutenberg', 'gb_sc_custom', 'gb_high_capacity' );
		}
		return array();
	}
}
