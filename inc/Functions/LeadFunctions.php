<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

function webinarignition_live_get_lead_by_email( $webinarId, $email, $is_protected = false ) {
	global $wpdb;
	$table = $wpdb->prefix . 'webinarignition_leads';

	if ( $is_protected ) {
		return $wpdb->get_row($wpdb->prepare( "SELECT hash_ID AS ID FROM {$table} WHERE email = %s AND app_id = %d", $email, $webinarId ), OBJECT );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	} else {
		return $wpdb->get_row( $wpdb->prepare( "SELECT ID FROM {$table} WHERE email = %s AND app_id = %d", $email, $webinarId ), OBJECT );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}

function webinarignition_get_lead( $webinarId, $leadId, $isAuto, $is_protected = false ) {

	global $wpdb;
	$leadTable = $wpdb->prefix . ( $isAuto ? 'webinarignition_leads_evergreen' : 'webinarignition_leads' );

	if ( $is_protected ) {
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$leadTable} WHERE hash_ID = %s AND app_id = %d", $leadId, $webinarId ), OBJECT );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	} else {
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$leadTable} WHERE id = %s AND app_id = %d", $leadId, $webinarId ), OBJECT );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

}

if ( ! function_exists( 'wi_lead_lookup_canonical' ) ) {
	/**
	 * Single-source-of-truth lid-to-lead-row lookup.
	 *
	 * Rules:
	 *   - 40-hex lid  -> hash_ID only (alias-table first, then direct, then SHA1 legacy). NEVER OR ID.
	 *   - numeric id  -> ID only. NEVER hash_ID.
	 *   - anything else -> null (no guess).
	 *
	 * This eliminates the absint(40-hex)-collision bug where e.g.
	 * absint('503c25d0...') = 503 wrongly matched a different lead's numeric ID.
	 *
	 * @param string|int  $lid_or_id    40-hex lid or numeric lead ID.
	 * @param object      $webinar_data Webinar campaign.
	 * @param bool        $allow_alias  Whether to try the hash-alias table first (default true).
	 * @return object|null Lead row or null.
	 */
	function wi_lead_lookup_canonical( $lid_or_id, $webinar_data, $allow_alias = true ) {
		if ( empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			return null;
		}
		global $wpdb;
		$webinar_id   = absint( $webinar_data->id );
		$is_evergreen = class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_is_auto_webinar( $webinar_data );
		$table        = $wpdb->prefix . ( $is_evergreen ? 'webinarignition_leads_evergreen' : 'webinarignition_leads' );
		$raw          = trim( (string) $lid_or_id );
		if ( '' === $raw || $webinar_id < 1 ) {
			return null;
		}

		// Branch 1: 40-hex lid — hash_ID only, NEVER OR ID.
		if ( 40 === strlen( $raw ) && preg_match( '/^[a-f0-9]{40}$/i', $raw ) ) {
			if ( $allow_alias && function_exists( 'wi_lead_hash_alias_lookup_lead_row' ) ) {
				$row = wi_lead_hash_alias_lookup_lead_row( $raw, $webinar_id, $is_evergreen );
				if ( is_object( $row ) ) {
					return function_exists( 'wi_hydrate_lead_row_for_display' ) ? wi_hydrate_lead_row_for_display( $row, $webinar_data ) : $row;
				}
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WI lead table from fixed prefix slug.
			$row = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM `' . $table . '` WHERE app_id = %d AND hash_ID = %s LIMIT 1',
					$webinar_id,
					$raw
				),
				OBJECT
			);
			if ( is_object( $row ) ) {
				return function_exists( 'wi_hydrate_lead_row_for_display' ) ? wi_hydrate_lead_row_for_display( $row, $webinar_data ) : $row;
			}
			// SHA1 legacy fallback (old registration path).
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WI lead table from fixed prefix slug.
			$row = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM `' . $table . '` WHERE app_id = %d AND SHA1(CONCAT(app_id, email)) = %s LIMIT 1',
					$webinar_id,
					$raw
				),
				OBJECT
			);
			return is_object( $row ) ? ( function_exists( 'wi_hydrate_lead_row_for_display' ) ? wi_hydrate_lead_row_for_display( $row, $webinar_data ) : $row ) : null;
		}

		// Branch 2: numeric lead ID — ID only, NEVER hash_ID.
		if ( ctype_digit( $raw ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WI lead table from fixed prefix slug.
			$row = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM `' . $table . '` WHERE app_id = %d AND ID = %d LIMIT 1',
					$webinar_id,
					(int) $raw
				),
				OBJECT
			);
			return is_object( $row ) ? ( function_exists( 'wi_hydrate_lead_row_for_display' ) ? wi_hydrate_lead_row_for_display( $row, $webinar_data ) : $row ) : null;
		}

		// Branch 3: unrecognised format — no guess.
		return null;
	}
}

function webinarignition_get_lead_info( $leadId, $webinar_data, $protected = true ) {
	if ( ! $webinar_data ) {
		return null;
	}
	return wi_lead_lookup_canonical( $leadId, $webinar_data, true );
}

if ( ! function_exists( 'wi_get_preview_fallback_lead_hash_for_campaign' ) ) {
	/**
	 * Latest lead hash for preview redirects when lid is missing or still the email placeholder.
	 *
	 * @param int      $webinar_id   Campaign id.
	 * @param object   $webinar_data Webinar object.
	 * @return string  hash_ID or empty.
	 */
	function wi_get_preview_fallback_lead_hash_for_campaign( $webinar_id, $webinar_data ) {
		$webinar_id = absint( $webinar_id );
		if ( $webinar_id < 1 || empty( $webinar_data ) || ! class_exists( 'WebinarignitionManager' ) ) {
			return '';
		}
		global $wpdb;
		$is_auto = WebinarignitionManager::webinarignition_is_auto_webinar( $webinar_data );
		$table   = $wpdb->prefix . ( $is_auto ? 'webinarignition_leads_evergreen' : 'webinarignition_leads' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT hash_ID FROM `{$table}` WHERE app_id = %d AND hash_ID IS NOT NULL AND hash_ID != '' ORDER BY ID DESC LIMIT 1",
				$webinar_id
			),
			OBJECT
		);
		return ( $row && ! empty( $row->hash_ID ) ) ? (string) $row->hash_ID : '';
	}
}
