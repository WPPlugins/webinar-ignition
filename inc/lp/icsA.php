<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * @var $webinar_data
 * @var $leadID
 * @var $leadId
 * @var $leadinfo
 */

// ══════════════════════════════════════════════════════════════
// EVERGREEN WEBINAR — ICS download
// Uses WiCalendarExport: UTC-Zulu DTSTART/DTEND (max. Outlook compat).
// Slot: lead_timezone; Fixed: host wall-clock in auto_timezone_fixed.
// ══════════════════════════════════════════════════════════════

$results  = $webinar_data;
$lead_row = $leadinfo;
if ( is_array( $lead_row ) ) {
	$lead_row = (object) $lead_row;
}

$webinar_id    = isset( $webinar_id ) ? intval( $webinar_id ) : 0;
$webinar_title = sanitize_text_field( $results->webinarURLName2 ?: __( 'Webinar Title', 'webinar-ignition' ) );
$desc          = wp_strip_all_tags( $results->webinar_desc     ?: __( 'What will be covered...', 'webinar-ignition' ) );

if ( isset( $results->ty_webinar_url ) && 'custom' === $results->ty_webinar_url && ! empty( $results->ty_werbinar_custom_url ) ) {
	$url = esc_url_raw( $results->ty_werbinar_custom_url );
} else {
	$live_base = '';
	if ( class_exists( 'WebinarignitionManager' ) && is_object( $results ) ) {
		$live_base = WebinarignitionManager::webinarignition_get_permalink( $results, 'webinar' );
	}
	if ( empty( $live_base ) && isset( $results->webinar_permalink ) ) {
		$live_base = $results->webinar_permalink;
	}
	$url = ! empty( $live_base )
		? esc_url_raw( $live_base . '?live&webinar&lid=' . $leadId )
		: '#';
}

// Determine range depending on schedule type.
if ( property_exists( $webinar_data, 'lp_schedule_type' ) && 'fixed' === $webinar_data->lp_schedule_type ) {
	$range = WiCalendarExport::evergreen_fixed_range_utc( $webinar_data );
} else {
	if ( empty( $lead_row->date_picked_and_live ) ) {
		status_header( 404 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html__( 'Lead or schedule not found.', 'webinar-ignition' );
		exit;
	}
	$range = WiCalendarExport::evergreen_slot_range_utc( $webinar_data, $lead_row );
}

if ( ! $range ) {
	status_header( 500 );
	nocache_headers();
	header( 'Content-Type: text/plain; charset=utf-8' );
	echo esc_html__( 'Could not build calendar date for this event.', 'webinar-ignition' );
	exit;
}

[ $start_utc, $end_utc ] = $range;
$uid = $start_utc->getTimestamp() . '@' . $webinar_id . '.wi';

header( 'Content-Type: text/calendar; charset=utf-8' );
header( 'Content-Disposition: attachment; filename=webinar-date.ics' );
header( 'Pragma: no-cache' );
header( 'Expires: 0' );

echo WiCalendarExport::ics_string( $webinar_title, $desc, $url, $start_utc, $end_utc, $uid );
exit;
