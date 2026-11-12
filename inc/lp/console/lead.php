<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
?>
<!-- ON AIR AREA -->
<div id="leadTab" style="display:none;" class="consoleTabs">
	<?php 
$mapped_fields = get_post_meta( $webinar_data->id, 'webinar_import_mapped_fields', true );
// Registrant CSV download: paid licence only, trial excluded. Server gate in webinarignition_export_leads().
// Deny by default: see inc/wi-export-gate.php (Tobias 2026-11-02).
$wi_can_export_leads = wi_export_is_allowed();
$wi_export_upgrade_url = ( function_exists( 'wi_license_export_upgrade_url' ) ? wi_license_export_upgrade_url() : '' );
// Zeitzone nachtragen: dieselbe Berechtigung, die auch den CSV-Import öffnet
// (Administrator oder zugelassener Live-Host). Ohne sie bleibt die Zeitzone
// reine Anzeige und es wird kein Bearbeiten-Element gerendert.
$wi_lead_tz_can_edit = function_exists( 'webinarignition_reh_wi_current_user_can_import_csv' ) && webinarignition_reh_wi_current_user_can_import_csv( $webinar_data );
// Ereignis-Zeitzone der Kampagne als IANA-Name. Sie ist die Vorbelegung für
// manuell angelegte Registranten und für den CSV-Import; leer nur, wenn die
// Zeitzonen-Klasse in diesem Build fehlt.
$wi_lead_event_tz_iana = '';
if ( class_exists( 'WiEventSchedule' ) ) {
    $wi_lead_event_tz_iana = WiEventSchedule::normalize_tz( WiEventSchedule::webinar_display_tz( $webinar_data )->getName() );
} elseif ( isset( $webinar_data->webinar_timezone ) ) {
    $wi_lead_event_tz_iana = trim( (string) $webinar_data->webinar_timezone );
}
// Ereignis-Zeitzone als lesbares Etikett. Sie steht einmal im Kopf des Blocks,
// weil sie fuer alle Teilnehmer gleich ist; in den Zeilen steht die Zone des
// Teilnehmers (Tobias 2026-10-30).
$wi_console_event_tz_label = '';
if ( !webinarignition_is_auto( $webinar_data ) && '' !== $wi_lead_event_tz_iana && function_exists( 'wi_participant_timezone_display_label' ) ) {
    $wi_console_event_tz_label = wi_participant_timezone_display_label( $wi_lead_event_tz_iana );
}
?>
		<div class="container">
			<?php 
include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php';
?>
		</div>
		<?php 
?>
</div>

