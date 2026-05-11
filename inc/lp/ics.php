<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// ══════════════════════════════════════════════════════════════
// LIVE WEBINAR — ICS download
// Uses WiCalendarExport: UTC-Zulu DTSTART/DTEND (max. Outlook compat).
// Lead timezone priority: lead_timezone > lead_browser_and_os > UTC.
// ══════════════════════════════════════════════════════════════

global $wpdb;
$table_db_name = $wpdb->prefix . $pluginName;
$webinar_id    = intval( $webinar_id );

$results = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
$data    = $wpdb->get_row(
	$wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `id` = %d", $webinar_id ),
	OBJECT
);

$webinar_title = sanitize_text_field( $results->webinarURLName2 ?: __( 'Webinar Title', 'webinar-ignition' ) );
$desc          = wp_strip_all_tags( $results->webinar_desc     ?: __( 'What will be covered...', 'webinar-ignition' ) );

$lid  = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : null;
$lead = webinarignition_get_lead_info( $lid, $results, false );

if ( isset( $results->ty_webinar_url ) && 'custom' === $results->ty_webinar_url && ! empty( $results->ty_werbinar_custom_url ) ) {
	$url = esc_url_raw( $results->ty_werbinar_custom_url );
} else {
	$url = esc_url_raw( get_permalink( $data->postID ) . '?live&webinar&lid=' . $lid );
}

// Build UTC range via WiCalendarExport.
[ $start_utc, $end_utc ] = WiCalendarExport::live_range_utc( $results, $lead );

$uid = $start_utc->getTimestamp() . '@' . $webinar_id . '.wi';

// Output ICS.
header( 'Content-Type: text/calendar; charset=utf-8' );
header( 'Content-Disposition: attachment; filename=webinar-date.ics' );
header( 'Pragma: no-cache' );
header( 'Expires: 0' );

echo WiCalendarExport::ics_string( $webinar_title, $desc, $url, $start_utc, $end_utc, $uid );
exit;
