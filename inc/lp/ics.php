<?php
if ( ! defined( 'ABSPATH' ) ) exit;

global $wpdb;
$table_db_name = $wpdb->prefix . $pluginName;
$webinar_id    = intval( $webinar_id );

$results = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
$lid     = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '';
// Stufe B FUND 1 (2026-10-02): resolve through the ONE central host guard instead of the raw
// lookup — otherwise a logged-in host without preview could export a FOREIGN participant's
// calendar even though the caller (wi_calendar_export_maybe_redirect) already blocked it.
// The guard exempts host preview internally; icsA/googleA already get the guarded $leadinfo.
$lead = '';
if ( '' !== $lid ) {
	$lead = function_exists( 'wi_resolve_participant_lead' )
		? wi_resolve_participant_lead( $lid, $results, false )
		: webinarignition_get_lead_info( $lid, $results, false );
}
if ( ! is_object( $lead ) ) {
	$lead = (object) [];
}
$lid     = WiCalendarExport::resolve_request_lid( $results, $lead, $webinar_id );
if ( '' === $lid ) {
	WiCalendarExport::calendar_export_abort_without_lid();
}
$lead = function_exists( 'wi_resolve_participant_lead' )
	? wi_resolve_participant_lead( $lid, $results, false )
	: webinarignition_get_lead_info( $lid, $results, false );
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
