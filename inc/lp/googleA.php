<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * @var $webinar_data
 * @var $leadID
 * @var $leadId
 * @var $leadinfo
 */

// ══════════════════════════════════════════════════════════════
// EVERGREEN WEBINAR — Google Calendar redirect
// Uses WiCalendarExport: correct duration from webinar_start_duration,
// slot uses lead_timezone; fixed uses host wall-clock (host_wall).
// ══════════════════════════════════════════════════════════════

$results  = $webinar_data;
$lead_row = $leadinfo;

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
	if ( is_array( $lead_row ) ) {
		$lead_row = (object) $lead_row;
	}
	$range = WiCalendarExport::evergreen_slot_range_utc( $webinar_data, $lead_row );
}

if ( ! $range ) {
	status_header( 404 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	echo esc_html__( 'Could not build calendar date for this event.', 'webinar-ignition' );
	exit;
}

[ $start_utc, $end_utc ] = $range;

$build_url = WiCalendarExport::google_url( $webinar_title, $desc, $url, $start_utc, $end_utc );

header( 'Location: ' . $build_url );
exit;
