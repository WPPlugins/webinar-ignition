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
// Stufe B FUND 1 (2026-10-02): the ONE central host guard (preview exempt) — a host without
// preview must not export a FOREIGN participant's calendar via a raw ?lid lookup.
$lead = '';
if ( '' !== $lid ) {
	$lead = function_exists( 'wi_resolve_participant_lead' )
		? wi_resolve_participant_lead( $lid, $webinar_data, false )
		: webinarignition_get_lead_info( $lid, $webinar_data, false );
}
if ( ! is_object( $lead ) ) {
	$lead = (object) [];
}
$lid  = WiCalendarExport::resolve_request_lid( $webinar_data, $lead, $webinar_id );
if ( '' === $lid ) {
	WiCalendarExport::calendar_export_abort_without_lid();
}
$lead = function_exists( 'wi_resolve_participant_lead' )
	? wi_resolve_participant_lead( $lid, $webinar_data, false )
	: webinarignition_get_lead_info( $lid, $webinar_data, false );
$_GET['lid'] = $lid;

[ $start_utc, $end_utc ] = WiCalendarExport::live_range_utc( $webinar_data, $lead );
$join_url = WiCalendarExport::resolve_join_url( $webinar_data, $lid );
$meta     = WiCalendarExport::build_event_meta( $webinar_data, $lead, $start_utc, $end_utc, $join_url );


$wi_gcal_tzid = WiCalendarExport::ics_tzid_for_lead( $webinar_data, $lead );
$_wi_gcal_url = WiCalendarExport::google_url_from_meta( $meta, $start_utc, $end_utc, $wi_gcal_tzid );
WiCalendarExport::redirect_to_google_calendar( $_wi_gcal_url );
