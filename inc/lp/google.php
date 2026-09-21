<?php
if ( ! defined( 'ABSPATH' ) ) exit;

global $wpdb;
$table_db_name = $wpdb->prefix . 'webinarignition';
$webinar_id    = intval( $webinar_id );

$wpdb->get_row(
	$wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `id` = %d", $webinar_id ),
	OBJECT
);

$lid  = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '';
$lead = $lid ? webinarignition_get_lead_info( $lid, $webinar_data, false ) : (object) [];
$lid  = WiCalendarExport::resolve_request_lid( $webinar_data, $lead, $webinar_id );
if ( '' === $lid ) {
	WiCalendarExport::calendar_export_abort_without_lid();
}
$lead = webinarignition_get_lead_info( $lid, $webinar_data, false );
$_GET['lid'] = $lid;

[ $start_utc, $end_utc ] = WiCalendarExport::live_range_utc( $webinar_data, $lead );
$join_url = WiCalendarExport::resolve_join_url( $webinar_data, $lid );
$meta     = WiCalendarExport::build_event_meta( $webinar_data, $lead, $start_utc, $end_utc, $join_url );


$wi_gcal_tzid = WiCalendarExport::ics_tzid_for_lead( $webinar_data, $lead );
$_wi_gcal_url = WiCalendarExport::google_url_from_meta( $meta, $start_utc, $end_utc, $wi_gcal_tzid );
WiCalendarExport::redirect_to_google_calendar( $_wi_gcal_url );
