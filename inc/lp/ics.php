<?php
if ( ! defined( 'ABSPATH' ) ) exit;

global $wpdb;
$table_db_name = $wpdb->prefix . $pluginName;
$webinar_id    = intval( $webinar_id );

$results = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
$lid     = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '';
$lead    = $lid ? webinarignition_get_lead_info( $lid, $results, false ) : (object) [];
$lid     = WiCalendarExport::resolve_request_lid( $results, $lead, $webinar_id );
if ( '' === $lid ) {
	WiCalendarExport::calendar_export_abort_without_lid();
}
$lead = webinarignition_get_lead_info( $lid, $results, false );
$_GET['lid'] = $lid;

[ $start_utc, $end_utc ] = WiCalendarExport::live_range_utc( $results, $lead );
$join_url = WiCalendarExport::resolve_join_url( $results, $lid );
$meta     = WiCalendarExport::build_event_meta( $results, $lead, $start_utc, $end_utc, $join_url );

header( 'Content-Type: text/calendar; charset=utf-8' );
header( 'Content-Disposition: attachment; filename=webinar-date.ics' );
header( 'Pragma: no-cache' );
header( 'Expires: 0' );

$wi_ics_tzid = WiCalendarExport::ics_tzid_for_lead( $results, $lead );
echo WiCalendarExport::ics_string_from_meta( $meta, $start_utc, $end_utc, $wi_ics_tzid ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
exit;
