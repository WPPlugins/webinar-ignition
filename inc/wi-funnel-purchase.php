<?php
/**
 * P102 Funnel (P1c): purchase pixel + last-touch attribution.
 *
 * A cookieless, nonce-free 1x1 GIF beacon records purchases from any checkout/thank-you
 * page (even off-site) via `?wi_ev=o&s={hmac}[&wid={id}][&lid={lead}]`. Attribution order:
 * lid param -> same-site wi_vl_* cookie -> vhash last-touch -> purchased_unattributed.
 *
 * Also auto-tracks when a visitor lands on a campaign's configured purchase_thankyou_page,
 * and supports the legacy top-level `?trkorder=` link without requiring JS.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Short HMAC used to sign purchase-pixel URLs (12 hex chars).
 *
 * @param string|int $key Campaign id (as string) or 'site' for the shared pixel.
 * @return string 12-char hex signature.
 */
function wi_funnel_purchase_hmac( $key ) {
	return substr( hash_hmac( 'sha256', (string) $key, wp_salt( 'auth' ) ), 0, 12 );
}

/**
 * Build the purchase-pixel URL for a campaign (or the shared site pixel when id = 0).
 *
 * @param int $webinar_id Campaign ID, or 0 for the site-wide shared pixel.
 * @return string Fully-qualified pixel URL.
 */
function wi_funnel_purchase_pixel_url( $webinar_id = 0 ) {
	$webinar_id = absint( $webinar_id );
	$key        = $webinar_id > 0 ? (string) $webinar_id : 'site';

	$args = array(
		'wi_ev' => 'o',
		's'     => wi_funnel_purchase_hmac( $key ),
	);
	if ( $webinar_id > 0 ) {
		$args['wid'] = $webinar_id;
	}

	return add_query_arg( $args, home_url( '/' ) );
}

/**
 * Signature for a legacy order-tracking link (?trkorder=…&id=…).
 *
 * B2 (2026-11-24): the legacy link carried no proof at all. Anyone could send
 * `?trkorder=<id or hash>&id=<campaign>` and mark a lead as purchased (trk2 = Yes) or bump the
 * purchased statistic. The value itself is not secret — the campaign id stands on the page — so
 * the link now needs a signature only the site can produce.
 *
 * @param string|int $trkorder   Value of the trkorder parameter, as it travels in the URL.
 * @param int        $webinar_id Campaign id the link belongs to.
 * @return string 12 hex characters.
 */
function wi_funnel_purchase_order_hmac( $trkorder, $webinar_id = 0 ) {
	return substr( hash_hmac( 'sha256', 'trkorder|' . absint( $webinar_id ) . '|' . (string) $trkorder, wp_salt( 'auth' ) ), 0, 12 );
}

/**
 * Query args of a signed legacy order-tracking link.
 *
 * @param string|int $trkorder   Order-tracking value (campaign id in the console link).
 * @param int        $webinar_id Campaign id the link belongs to.
 * @return array<string,string|int>
 */
function wi_funnel_purchase_signed_order_args( $trkorder, $webinar_id = 0 ) {
	$trkorder   = (string) $trkorder;
	$webinar_id = absint( $webinar_id );
	return array(
		'trkorder' => $trkorder,
		'id'       => $webinar_id,
		's'        => wi_funnel_purchase_order_hmac( $trkorder, $webinar_id ),
	);
}

/**
 * Resolve the leads table for a campaign (evergreen vs live), or '' if the campaign is gone.
 *
 * @param int $webinar_id Campaign ID.
 * @return string Table name, or '' when the campaign cannot be loaded.
 */
function wi_funnel_purchase_leads_table( $webinar_id ) {
	global $wpdb;

	$webinar_id = absint( $webinar_id );
	if ( ! $webinar_id || ! class_exists( 'WebinarignitionManager' ) ) {
		return '';
	}

	$webinar = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	if ( ! $webinar ) {
		return '';
	}

	return ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar ) )
		? $wpdb->prefix . 'webinarignition_leads_evergreen'
		: $wpdb->prefix . 'webinarignition_leads';
}

/**
 * Map an explicit lid (numeric id or hash_ID) to a real lead in a campaign.
 *
 * @param string $lid        Lead id or hash_ID.
 * @param int    $webinar_id Campaign ID.
 * @return array{lead_id:int,webinar_id:int}|null Match or null.
 */
function wi_funnel_purchase_resolve_lead( $lid, $webinar_id ) {
	global $wpdb;

	$webinar_id = absint( $webinar_id );
	$lid        = (string) $lid;
	$table      = wi_funnel_purchase_leads_table( $webinar_id );
	if ( ! $webinar_id || '' === $lid || '' === $table ) {
		return null;
	}

	if ( ctype_digit( $lid ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$by_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$table}` WHERE id = %d AND app_id = %d", (int) $lid, $webinar_id ) );
		if ( $by_id ) {
			return array( 'lead_id' => $by_id, 'webinar_id' => $webinar_id );
		}
	}

	$hash = preg_replace( '/[^a-zA-Z0-9]/', '', $lid );
	if ( '' !== $hash ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$by_hash = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$table}` WHERE hash_ID = %s AND app_id = %d", $hash, $webinar_id ) );
		if ( $by_hash ) {
			return array( 'lead_id' => $by_hash, 'webinar_id' => $webinar_id );
		}
	}

	return null;
}

/**
 * Recover a lead from a same-site wi_vl_{id} cookie (last lead linked on this campaign).
 *
 * @param int $webinar_id Campaign ID, or 0 to scan any campaign cookie.
 * @return array{lead_id:int,webinar_id:int}|null Match or null.
 */
function wi_funnel_purchase_lead_from_cookie( $webinar_id ) {
	$webinar_id = absint( $webinar_id );

	if ( $webinar_id ) {
		$name = 'wi_vl_' . $webinar_id;
		$lead = isset( $_COOKIE[ $name ] ) ? absint( wp_unslash( $_COOKIE[ $name ] ) ) : 0;
		return $lead ? array( 'lead_id' => $lead, 'webinar_id' => $webinar_id ) : null;
	}

	// Shared pixel: prefer consolidated last-touch cookie wi_vl = "{wid}.{lead}.{ts}".
	if ( ! empty( $_COOKIE['wi_vl'] ) ) {
		$parts = explode( '.', sanitize_text_field( wp_unslash( $_COOKIE['wi_vl'] ) ) );
		$wid   = isset( $parts[0] ) ? absint( $parts[0] ) : 0;
		$lead  = isset( $parts[1] ) ? absint( $parts[1] ) : 0;
		if ( $wid && $lead ) {
			return array( 'lead_id' => $lead, 'webinar_id' => $wid );
		}
		if ( $wid ) {
			$name = 'wi_vl_' . $wid;
			$lead = isset( $_COOKIE[ $name ] ) ? absint( wp_unslash( $_COOKIE[ $name ] ) ) : 0;
			if ( $lead ) {
				return array( 'lead_id' => $lead, 'webinar_id' => $wid );
			}
		}
	}

	return null;
}

/**
 * Recover a lead from the visitor-touch table (per-campaign vhash, or site-wide last-touch).
 *
 * @param int $webinar_id Campaign ID, or 0 for the shared site pixel.
 * @return array{lead_id:int,webinar_id:int}|null Match or null.
 */
function wi_funnel_purchase_lead_from_touch( $webinar_id ) {
	global $wpdb;

	$webinar_id = absint( $webinar_id );
	$table      = wi_funnel_touch_table();

	if ( $webinar_id ) {
		$vhash = wi_funnel_vhash( $webinar_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$lead = (int) $wpdb->get_var( $wpdb->prepare( "SELECT lead_id FROM `{$table}` WHERE vhash = %s AND webinar_id = %d AND lead_id IS NOT NULL", $vhash, $webinar_id ) );
		return $lead ? array( 'lead_id' => $lead, 'webinar_id' => $webinar_id ) : null;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$row = $wpdb->get_row( "SELECT lead_id, webinar_id FROM `{$table}` WHERE lead_id IS NOT NULL ORDER BY last_seen DESC LIMIT 1" );
	if ( $row && (int) $row->lead_id ) {
		return array( 'lead_id' => (int) $row->lead_id, 'webinar_id' => (int) $row->webinar_id );
	}

	return null;
}

/**
 * Mark a lead purchased once. Only fires webinarignition_lead_purchased and bumps the
 * funnel 'purchased' step when the trk2 flag actually flips (idempotent on repeat pixels).
 *
 * @param int $lead_id    Lead ID.
 * @param int $webinar_id Campaign ID.
 * @return bool True when the lead exists (already-purchased counts as success).
 */
function wi_funnel_purchase_mark_lead( $lead_id, $webinar_id ) {
	global $wpdb;

	$lead_id    = absint( $lead_id );
	$webinar_id = absint( $webinar_id );
	$table      = wi_funnel_purchase_leads_table( $webinar_id );
	if ( ! $lead_id || ! $webinar_id || '' === $table ) {
		return false;
	}

	// Read the whole row, not just trk2: the column is NULL for every lead that never bought
	// (schema default), and $wpdb->get_var() answers NULL both for "row's value is NULL" and
	// for "no such row". The old single-column read therefore turned the NORMAL case — an
	// unpaid lead — into "Lead does not belong to this campaign" and returned false, so a real
	// purchase was never marked (FUND Tor-1, 2026-09-28, measured on demo: record_sale stored
	// the money, answered counted:true, and lead_marked stayed false while trk2 stayed NULL).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, trk2 FROM `{$table}` WHERE id = %d AND app_id = %d", $lead_id, $webinar_id ), ARRAY_A );
	if ( ! is_array( $row ) ) {
		return false; // Lead does not belong to this campaign.
	}
	if ( 'yes' === strtolower( (string) $row['trk2'] ) ) {
		return true; // Already purchased — do not double-count.
	}

	$updated = $wpdb->update(
		$table,
		array( 'trk2' => 'Yes' ),
		array( 'id' => $lead_id, 'app_id' => $webinar_id ),
		array( '%s' ),
		array( '%d', '%d' )
	);

	if ( $updated ) {
		do_action( 'webinarignition_lead_purchased', $lead_id, $webinar_id );
		wi_funnel_bump( $webinar_id, 'purchased' );
		return true;
	}

	return false;
}

/**
 * Record the last purchase-tracking outcome for the UI status badge.
 *
 * @param int    $webinar_id Campaign ID (0 = site-wide).
 * @param string $mode       'attributed' or 'unattributed'.
 * @return void
 */
function wi_funnel_purchase_set_status( $webinar_id, $mode ) {
	$key    = absint( $webinar_id ) ? absint( $webinar_id ) : 'site';
	$status = get_option( 'wi_order_trk_status', array() );
	if ( ! is_array( $status ) ) {
		$status = array();
	}
	if ( empty( $status[ $key ] ) || ! is_array( $status[ $key ] ) ) {
		$status[ $key ] = array( 'total' => 0 );
	}

	$status[ $key ]['last']  = time();
	$status[ $key ]['mode']  = ( 'attributed' === $mode ) ? 'attributed' : 'unattributed';
	$status[ $key ]['total'] = (int) ( $status[ $key ]['total'] ?? 0 ) + 1;

	update_option( 'wi_order_trk_status', $status, false );
}

/**
 * Attribute and record a purchase.
 *
 * @param int    $webinar_id Campaign ID (0 = shared site pixel).
 * @param string $lid        Optional explicit lead id/hash.
 * @return bool True when a real lead was matched.
 */
function wi_funnel_purchase_record( $webinar_id = 0, $lid = '' ) {
	$webinar_id = absint( $webinar_id );

	$match = null;
	if ( '' !== (string) $lid && $webinar_id ) {
		$match = wi_funnel_purchase_resolve_lead( $lid, $webinar_id );
	}
	if ( ! $match ) {
		$match = wi_funnel_purchase_lead_from_cookie( $webinar_id );
	}
	if ( ! $match ) {
		$match = wi_funnel_purchase_lead_from_touch( $webinar_id );
	}

	if ( $match && wi_funnel_purchase_mark_lead( $match['lead_id'], $match['webinar_id'] ) ) {
		wi_funnel_purchase_set_status( $match['webinar_id'], 'attributed' );
		return true;
	}

	if ( $webinar_id ) {
		wi_funnel_bump( $webinar_id, 'purchased_unattributed' );
	}
	wi_funnel_purchase_set_status( $webinar_id, 'unattributed' );
	return false;
}

/**
 * Emit a 1x1 transparent GIF with no-store headers and terminate. Never sets a cookie.
 *
 * @return void
 */
function wi_funnel_purchase_serve_gif() {
	if ( ! headers_sent() ) {
		header( 'Content-Type: image/gif' );
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Pragma: no-cache' );
		header( 'X-Content-Type-Options: nosniff' );
	}
	// 43-byte transparent 1x1 GIF.
	echo base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit;
}

/**
 * Front-end router: purchase pixel, legacy ?trkorder=, and thank-you-page auto-track.
 *
 * @return void
 */
function wi_funnel_purchase_router() {
	if ( is_admin() ) {
		return;
	}

	// GIF pixel endpoint: verify HMAC, attribute, then always serve the pixel.
	if ( isset( $_GET['wi_ev'] ) && 'o' === $_GET['wi_ev'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$wid = isset( $_GET['wid'] ) ? absint( $_GET['wid'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sig = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$key = $wid > 0 ? (string) $wid : 'site';

		if ( hash_equals( wi_funnel_purchase_hmac( $key ), $sig ) && ! wi_funnel_purchase_rate_limited( $wid ) ) {
			$lid = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			// Hash-gate: the pixel's own lid is a 40-hex hash. A swapped-in numeric ?lid must not
			// let a caller attribute a purchase to a stranger's lead id.
			if ( function_exists( 'wi_external_lid_lookup_is_denied' ) && wi_external_lid_lookup_is_denied( $lid ) ) {
				$lid = '';
			}
			wi_funnel_purchase_record( $wid, $lid );
		}

		wi_funnel_purchase_serve_gif();
	}

	// Legacy top-level ?trkorder={lead}[&id={campaign}] — server-side, no JS/nonce. Signed since
	// 4.28.14: without the s= value the link writes nothing, so a forged or reprinted old link
	// can no longer set trk2 on a lead row or inflate the purchased statistic.
	if ( isset( $_GET['trkorder'] ) && '' !== $_GET['trkorder'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$lid = sanitize_text_field( wp_unslash( $_GET['trkorder'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$wid = 0;
		if ( isset( $_GET['id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$wid = absint( $_GET['id'] );
		} elseif ( isset( $_GET['wid'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$wid = absint( $_GET['wid'] );
		}
		$trk_sig = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$trk_ok  = ( '' !== $trk_sig ) && hash_equals( wi_funnel_purchase_order_hmac( $lid, $wid ), $trk_sig );
		if ( ! wi_funnel_purchase_rate_limited( $wid ) ) {
			// A snippet a host pasted before 4.28.17 carries no signature. It must not touch a
			// lead row, but the purchase itself still happened, so an unsigned call counts as
			// unattributed instead of vanishing from the numbers (measured decision 2026-11-24).
			wi_funnel_purchase_record( $wid, $trk_ok ? $lid : '' );
		}
	}

	// Auto-track: visitor viewing a configured purchase thank-you page (shared page OK → last-touch).
	if ( is_page() ) {
		$map = get_option( 'wi_funnel_purchase_ty_pages', array() );
		if ( is_array( $map ) && $map ) {
			$page_id = (int) get_queried_object_id();
			if ( $page_id && isset( $map[ $page_id ] ) && ! wi_funnel_purchase_rate_limited( 0 ) ) {
				$mapped = $map[ $page_id ];
				// One campaign mapped → direct; several sharing this page → last-touch (wid=0).
				if ( is_array( $mapped ) ) {
					wi_funnel_purchase_record( count( $mapped ) === 1 ? absint( reset( $mapped ) ) : 0, '' );
				} else {
					wi_funnel_purchase_record( absint( $mapped ), '' );
				}
			}
		}
	}
}
add_action( 'template_redirect', 'wi_funnel_purchase_router' );

/**
 * Light per-IP+campaign rate limit (1 hit / 5s) to keep counts honest under retries.
 *
 * @param int $webinar_id Campaign ID (0 = site).
 * @return bool True when the caller should be skipped.
 */
function wi_funnel_purchase_rate_limited( $webinar_id ) {
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key = 'wi_op_' . md5( $ip . '|' . absint( $webinar_id ) );
	if ( get_transient( $key ) ) {
		return true;
	}
	set_transient( $key, 1, 5 );
	return false;
}

/**
 * Keep the page_id -> webinar_id map (used by thank-you auto-track) in sync on campaign save.
 *
 * @param object $webinar_data     Saved campaign object.
 * @param object $old_webinar_data Prior campaign object (unused).
 * @return void
 */
function wi_funnel_purchase_sync_ty_map( $webinar_data, $old_webinar_data ) {
	$wid = ( is_object( $webinar_data ) && isset( $webinar_data->id ) ) ? (int) $webinar_data->id : 0;
	if ( ! $wid && is_object( $webinar_data ) && isset( $webinar_data->ID ) ) {
		$wid = (int) $webinar_data->ID;
	}
	if ( ! $wid ) {
		return;
	}

	$fresh    = WebinarignitionManager::webinarignition_get_webinar_data( $wid );
	$page_id  = ( $fresh && isset( $fresh->purchase_thankyou_page ) ) ? absint( $fresh->purchase_thankyou_page ) : 0;

	$map = get_option( 'wi_funnel_purchase_ty_pages', array() );
	if ( ! is_array( $map ) ) {
		$map = array();
	}
	// Drop any stale page that used to point at this campaign.
	foreach ( $map as $pid => $mapped_wid ) {
		if ( is_array( $mapped_wid ) ) {
			$filtered = array_values( array_filter( array_map( 'absint', $mapped_wid ), function( $w ) use ( $wid ) {
				return $w !== $wid;
			} ) );
			if ( $filtered ) {
				$map[ $pid ] = $filtered;
			} else {
				unset( $map[ $pid ] );
			}
		} elseif ( (int) $mapped_wid === $wid ) {
			unset( $map[ $pid ] );
		}
	}
	if ( $page_id > 0 ) {
		$existing = isset( $map[ $page_id ] ) ? $map[ $page_id ] : array();
		if ( ! is_array( $existing ) ) {
			$existing = $existing ? array( absint( $existing ) ) : array();
		}
		$existing[]      = $wid;
		$map[ $page_id ] = array_values( array_unique( array_map( 'absint', $existing ) ) );
	}

	update_option( 'wi_funnel_purchase_ty_pages', $map );
}
add_action( 'webinar_saved', 'wi_funnel_purchase_sync_ty_map', 20, 2 );

/**
 * Shortcode: shared site purchase pixel. Outputs the site-wide 1x1 funnel purchase pixel so any
 * WordPress thank-you page can record a purchase without a campaign-specific snippet.
 *
 * @return string
 */
function wi_funnel_purchase_pixel_shortcode() {
	$url = wi_funnel_purchase_pixel_url( 0 );
	if ( '' === (string) $url ) {
		return '';
	}
	return '<img src="' . esc_url( $url ) . '" width="1" height="1" alt="" style="display:none" />';
}
add_shortcode( 'wi_purchase_pixel', 'wi_funnel_purchase_pixel_shortcode' );
