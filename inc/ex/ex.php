<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}


/**
 * Reine CSV-Builder-Funktion ausgelagert (FIX-RUNDE E2E 2026-09-14):
 * die Funktion webinarignition_export_leads_csv() steht jetzt in
 * inc/ex/export-leads-csv.php (ohne Top-Level-Skript-Code). Dieser Skript-Teil hier
 * benoetigt sie nur noch — die Kernel-Route wi_export_leads laedt die reine Datei
 * direkt, damit ihr `exit;` am Ende nie einen Tool-Call killt.
 */
require_once __DIR__ . '/export-leads-csv.php';

$ID   = isset( $_POST['webinarignition_webinar_id'] ) ? absint( $_POST['webinarignition_webinar_id'] ) : 0;
$type = isset( $_POST['webinarignition_leads_type'] ) ? sanitize_text_field( $_POST['webinarignition_leads_type'] ) : '';

$csv = webinarignition_export_leads_csv( $ID, $type );
if ( '' === $csv ) {
	exit;
}

$export_filename = sprintf( 'webinarignition-leads-%d-%s', $ID, gmdate( 'Y-m-d_H-i-s', current_time( 'U' ) ) );

header( 'Content-type: text/csv; charset=UTF-8' );
header( "Content-Disposition: attachment; filename={$export_filename}.csv" );
header( 'Pragma: no-cache' );
header( 'Expires: 0' );

echo $csv;
exit;
