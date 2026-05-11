<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// ══════════════════════════════════════════════════════════════
// LIVE WEBINAR — Google Calendar redirect
// Uses WiCalendarExport: UTC-Zulu dates, IANA timezone correct.
// ══════════════════════════════════════════════════════════════

global $wpdb;
$table_db_name = $wpdb->prefix . 'webinarignition';
$webinar_id    = intval( $webinar_id );

$data = $wpdb->get_row(
	$wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `id` = %d", $webinar_id ),
	OBJECT
);

$webinar_title = sanitize_text_field( $webinar_data->webinarURLName2 ?: __( 'Webinar Title', 'webinar-ignition' ) );
$desc          = wp_strip_all_tags( $webinar_data->webinar_desc     ?: __( 'What will be covered...', 'webinar-ignition' ) );

$lid = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : null;

if ( isset( $webinar_data->ty_webinar_url ) && 'custom' === $webinar_data->ty_webinar_url && ! empty( $webinar_data->ty_werbinar_custom_url ) ) {
	$url = esc_url_raw( $webinar_data->ty_werbinar_custom_url );
} else {
	$url = esc_url_raw( get_permalink( $data->postID ) . '?live&webinar&lid=' . $lid );
}

// Build UTC range — no lead object needed for Google link (uses webinar timezone).
[ $start_utc, $end_utc ] = WiCalendarExport::live_range_utc( $webinar_data, (object) [] );

$build_url = WiCalendarExport::google_url( $webinar_title, $desc, $url, $start_utc, $end_utc );

header( 'Location: ' . $build_url );
exit;
