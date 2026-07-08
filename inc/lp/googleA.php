<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * @var $webinar_data
 * @var $leadId
 * @var $leadinfo
 */

$results  = $webinar_data;
$lead_row = $leadinfo;
if ( is_array( $lead_row ) ) {
	$lead_row = (object) $lead_row;
}

if ( property_exists( $webinar_data, 'lp_schedule_type' ) && 'fixed' === $webinar_data->lp_schedule_type ) {
	$range = WiCalendarExport::evergreen_fixed_range_utc( $webinar_data );
} else {
	$range = WiCalendarExport::evergreen_slot_range_utc( $webinar_data, $lead_row );
}

if ( ! $range ) {
	status_header( 404 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	echo esc_html__( 'Could not build calendar date for this event.', 'webinar-ignition' );
	exit;
}

[ $start_utc, $end_utc ] = $range;
$meta = WiCalendarExport::build_event_meta( $webinar_data, $lead_row, $start_utc, $end_utc );

$wi_gcal_tzid = WiCalendarExport::ics_tzid_for_lead( $webinar_data, $lead_row );
$_wi_gcal_url = WiCalendarExport::google_url_from_meta( $meta, $start_utc, $end_utc, $wi_gcal_tzid );
if ( 'calendar.google.com' !== wp_parse_url( $_wi_gcal_url, PHP_URL_HOST ) ) {
	status_header( 400 );
	exit;
}
add_filter(
	'allowed_redirect_hosts',
	function( $hosts ) {
		$hosts[] = 'calendar.google.com';
		return $hosts;
	}
);
wp_safe_redirect( $_wi_gcal_url, 302, 'WebinarIgnition' );
exit;
