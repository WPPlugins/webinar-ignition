<?php
/**
 * Participant timezone trust line (registration + grid).
 *
 * @package WebinarIgnition
 */

if ( ! defined( "ABSPATH" ) ) {
	exit;
}

if ( ! isset( $_wi_tz_duration_text ) ) {
	$_wi_tz_duration_text = '';
	if ( ! empty( $webinar_data ) && is_object( $webinar_data ) && function_exists( 'wi_participant_campaign_duration_minutes' ) && function_exists( 'webinarignition_format_participant_duration_display' ) ) {
		$_wi_tz_duration_m = wi_participant_campaign_duration_minutes( $webinar_data );
		if ( $_wi_tz_duration_m > 0 ) {
			$_wi_tz_duration_text = webinarignition_format_participant_duration_display( $_wi_tz_duration_m );
		}
	}
}
$_wi_tz_live_reg_layout = ! empty( $_wi_tz_live_reg_layout );
$_wi_participant_lang   = ( ! empty( $webinar_data ) && is_object( $webinar_data ) && ! empty( $webinar_data->webinar_lang ) && class_exists( 'WebinarignitionManager' ) )
	? WebinarignitionManager::webinarignition_resolve_participant_locale( (string) $webinar_data->webinar_lang )
	: ( ! empty( $webinar_data ) && is_object( $webinar_data ) && ! empty( $webinar_data->webinar_lang ) ? (string) $webinar_data->webinar_lang : '' );
// Webinar timezone + event moment so the script can drop the timezone hint when the visitor
// sits on the same UTC offset — same name or not, the clock time is identical then.
$_wi_tz_webinar_iana = ( ! empty( $webinar_data ) && is_object( $webinar_data ) && class_exists( 'WiEventSchedule' ) )
	? WiEventSchedule::webinar_display_tz( $webinar_data )->getName()
	: '';
$_wi_tz_event_ts     = ( '' !== $_wi_tz_webinar_iana ) ? (int) WiEventSchedule::participant_event_ts( $webinar_data ) : 0;
?>
<div class="wi-registrant-tz-line<?php echo $_wi_tz_live_reg_layout ? ' wi-registrant-tz-line--live-reg' : ''; ?>" style="display:none" aria-live="polite"<?php if ( ! empty( $webinar_data ) && is_object( $webinar_data ) ) : ?> data-wi-webinar-id="<?php echo esc_attr( (string) $webinar_data->id ); ?>" data-wi-webinar-lang="<?php echo esc_attr( $_wi_participant_lang ); ?>"<?php endif; ?><?php if ( '' !== $_wi_tz_webinar_iana ) : ?> data-wi-webinar-tz="<?php echo esc_attr( $_wi_tz_webinar_iana ); ?>" data-wi-event-ts="<?php echo esc_attr( (string) $_wi_tz_event_ts ); ?>"<?php endif; ?>>
	<?php if ( ! $_wi_tz_live_reg_layout && '' !== $_wi_tz_duration_text ) : ?>
	<span class="wi-registrant-duration"><?php echo esc_html( $_wi_tz_duration_text ); ?></span>
	<span class="wi-registrant-tz-sep" aria-hidden="true"> · </span>
	<?php endif; ?>
	<span class="wi-registrant-tz-label" aria-label="<?php echo esc_attr__( 'Timezone', 'webinar-ignition' ); ?>"><span class="wi-registrant-tz-name"></span></span>
	<a href="#" class="wi-registrant-tz-correct"><?php echo esc_html__( "Not correct?", "webinar-ignition" ); ?></a>
	<div class="wi-registrant-tz-picker" hidden style="display:none">
		<select class="wi-tz-picker-select wiFormControl" aria-label="<?php echo esc_attr__( "Select your timezone", "webinar-ignition" ); ?>"></select>
	</div>
</div>
<input type="hidden" name="wi_registrant_timezone" class="wi-registrant-timezone-input" value="" />
<input type="hidden" name="webinar_timezone" class="wi-registrant-timezone-legacy" value="" />
