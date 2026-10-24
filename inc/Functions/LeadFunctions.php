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

if ( ! function_exists( 'wi_lid_is_external_request_value' ) ) {
	/**
	 * Is $lid exactly a lid value supplied by THIS request (GET ?lid / ?lead_id, POST lead/lid/lead_id)?
	 *
	 * Used by the raw-lookup hash gate so an internal caller that hands over a DB-derived id
	 * (cron, import, mail, an email-derived numeric id) is never mistaken for an external link.
	 *
	 * @param string $lid Value about to be looked up.
	 * @return bool
	 */
	function wi_lid_is_external_request_value( $lid ) {
		$lid = trim( (string) $lid );
		if ( '' === $lid ) {
			return false;
		}
		$candidates = array();
		foreach ( array( 'lid', 'lead_id' ) as $key ) {
			if ( isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ) {
				$candidates[] = (string) $_GET[ $key ];
			}
		}
		foreach ( array( 'lead', 'lid', 'lead_id' ) as $key ) {
			if ( isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ) {
				$candidates[] = (string) $_POST[ $key ];
			}
		}
		foreach ( $candidates as $raw ) {
			$raw = trim( rawurldecode( (string) $raw ) );
			if ( '' !== $raw && $raw === $lid ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_lid_request_context_allows_numeric' ) ) {
	/**
	 * Contexts in which a NON-hash request lid may legitimately resolve (host preview).
	 *
	 * @return bool
	 */
	function wi_lid_request_context_allows_numeric() {
		if ( function_exists( 'wi_is_host_preview_request' ) && wi_is_host_preview_request() ) {
			return true;
		}
		if ( function_exists( 'wi_participant_request_is_host_preview' ) && wi_participant_request_is_host_preview() ) {
			return true;
		}
		if ( function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active() ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_lid_matches_current_participant_cookie' ) ) {
	/**
	 * Is $lid the numeric lead id of THIS visitor's OWN signed campaign cookie?
	 *
	 * Reads the cookie payload directly (no lead lookup) so the hash gate cannot recurse.
	 *
	 * @param string $lid Numeric lead id.
	 * @return bool
	 */
	function wi_lid_matches_current_participant_cookie( $lid ) {
		if ( ! ctype_digit( (string) $lid ) || ! defined( 'WI_WEBINAR_COOKIE_NAME' ) || ! function_exists( 'wi_webinar_cookie_unpack' ) ) {
			return false;
		}
		foreach ( (array) $_COOKIE as $name => $value ) {
			if ( 0 !== strpos( (string) $name, WI_WEBINAR_COOKIE_NAME . '_' ) ) {
				continue;
			}
			$payload = wi_webinar_cookie_unpack( (string) $value );
			if ( is_array( $payload ) && ! empty( $payload['lead_id'] ) && (string) absint( $payload['lead_id'] ) === (string) $lid ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_external_lid_lookup_is_denied' ) ) {
	/**
	 * Hash gate for the RAW lookup path (FUND C follow-up, 2026-10-02).
	 *
	 * A personal participant link ALWAYS carries a 40-hex hash; a bare numeric/other lead id
	 * arriving as a request value (?lid=, POST lead=, ?lead_id=) is NEVER proof of identity.
	 * Many raw readers passed the request lid straight into webinarignition_get_lead_info(), so
	 * the gate lives here ONCE and denies exactly that case — a stranger's name/e-mail can no
	 * longer be resolved from a guessed numeric id.
	 *
	 * Allowed, by design:
	 *   - a 40-hex hash (identity) and the merge placeholder [lead_id],
	 *   - host preview (wi_is_host_preview_request / wi_participant_request_is_host_preview /
	 *     wi_live_room_host_preview_identity_active),
	 *   - the participant's OWN numeric id echoed from their own signed wi_wcx cookie.
	 *
	 * Internal callers hand over a DB-derived id, so wi_lid_is_external_request_value() is false
	 * and they are untouched (e.g. the DOI/email TY path resolves a numeric id it just looked up).
	 *
	 * @param string $lid Value about to be looked up.
	 * @return bool True when the raw lookup must be denied.
	 */
	function wi_external_lid_lookup_is_denied( $lid ) {
		$lid = trim( (string) $lid );
		if ( '' === $lid || 0 === strcasecmp( $lid, '[lead_id]' ) ) {
			return false;
		}
		if ( 40 === strlen( $lid ) && preg_match( '/^[a-f0-9]{40}$/i', $lid ) ) {
			return false;
		}
		if ( ! wi_lid_is_external_request_value( $lid ) ) {
			return false;
		}
		if ( wi_lid_request_context_allows_numeric() ) {
			return false;
		}
		if ( wi_lid_matches_current_participant_cookie( $lid ) ) {
			return false;
		}
		return true;
	}
}

function webinarignition_get_lead_info( $leadId, $webinar_data, $protected = true ) {
	if ( ! $webinar_data ) {
		return null;
	}
	if ( function_exists( 'wi_external_lid_lookup_is_denied' ) && wi_external_lid_lookup_is_denied( $leadId ) ) {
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
