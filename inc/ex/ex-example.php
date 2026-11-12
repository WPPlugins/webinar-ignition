<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Beispiel-CSV fuer den Import.
 *
 * Kopfzeile und Spalten sind dieselben, die der Import beim Zuordnen anbietet
 * (wi_campaign_field_labels, dieselbe Quelle wie Karte und Export). Damit passt die Zuordnung
 * ohne Handarbeit, und der Kopf steht in der Sprache der Kampagne, nicht in der des Hosts
 * (Tobias 2026-10-30). Eine Beispielzeile zeigt, wie eine Zeile aussieht; die Adresse ist
 * example.com und wird vom Import als Wegwerf-Domain abgelehnt, falls sie versehentlich
 * mit importiert wird.
 */

$ID           = isset( $_POST['webinarignition_webinar_id'] ) ? absint( $_POST['webinarignition_webinar_id'] ) : 0;
$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
$type         = isset( $_POST['webinarignition_leads_type'] ) ? sanitize_text_field( $_POST['webinarignition_leads_type'] ) : '';

if ( empty( $ID ) || empty( $type ) || ! is_object( $webinar_data ) ) {
	exit;
}

$labels = function_exists( 'wi_campaign_field_labels' ) ? wi_campaign_field_labels( $webinar_data ) : array();
$tr     = function ( $text ) use ( $webinar_data ) {
	return function_exists( 'wi_campaign_translate' ) ? wi_campaign_translate( $text, $webinar_data ) : __( $text, 'webinar-ignition' );
};

// Reihenfolge: die drei Kontaktfelder, dann die Zeitzone, dann was die Kampagne sonst fragt.
$columns = array();
$core_fallback = array(
	'optName'  => WebinarignitionManager::webinarignition_ar_field_translated_name( 'optName', isset( $webinar_data->webinar_lang ) ? (string) $webinar_data->webinar_lang : '' ),
	'optEmail' => WebinarignitionManager::webinarignition_ar_field_translated_name( 'optEmail', isset( $webinar_data->webinar_lang ) ? (string) $webinar_data->webinar_lang : '' ),
	'optPhone' => WebinarignitionManager::webinarignition_ar_field_translated_name( 'optPhone', isset( $webinar_data->webinar_lang ) ? (string) $webinar_data->webinar_lang : '' ),
);
foreach ( array( 'optName', 'optEmail', 'optPhone' ) as $core ) {
	$columns[ $core ] = isset( $labels[ $core ] ) && '' !== $labels[ $core ] ? $labels[ $core ] : $core_fallback[ $core ];
}
$columns['webinar_timezone'] = $tr( 'Timezone' );
foreach ( $labels as $slug => $label ) {
	if ( ! isset( $columns[ $slug ] ) ) {
		$columns[ $slug ] = $label;
	}
}

$tz = isset( $webinar_data->webinar_timezone ) ? (string) $webinar_data->webinar_timezone : 'UTC';

$sample = array(
	'optName'          => $tr( 'Jane Doe' ),
	'optEmail'         => 'jane.doe@example.com',
	'optPhone'         => '+1 555 0100',
	'webinar_timezone' => $tz,
);
foreach ( $columns as $slug => $label ) {
	if ( isset( $sample[ $slug ] ) ) {
		continue;
	}
	$sample[ $slug ] = 'optGDPR_PP' === $slug || 'optGDPR_TC' === $slug || 'optGDPR_ML' === $slug ? 'yes' : '';
}

$export_filename = sprintf( 'webinarignition-leads-%d-%s', $ID, gmdate( 'Y-m-d_H-i-s', current_time( 'U' ) ) );

header( 'Content-type: application/text' );
header( "Content-Disposition: attachment; filename={$export_filename}.csv" );
header( 'Pragma: no-cache' );
header( 'Expires: 0' );

$wi_cell = function ( $value ) {
	$value = esc_html( (string) $value );
	return function_exists( 'wi_csv_safe_cell' ) ? wi_csv_safe_cell( $value ) : $value;
};

$out = "\xEF\xBB\xBF";
$out .= implode( ',', array_map( $wi_cell, array_values( $columns ) ) ) . "\n";
$row = array();
foreach ( array_keys( $columns ) as $slug ) {
	$row[] = isset( $sample[ $slug ] ) ? $sample[ $slug ] : '';
}
$out .= implode( ',', array_map( $wi_cell, $row ) ) . "\n";

echo $out;
