<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

$wi_ty_locale_switched = false;
if ( ! empty( $webinar_data->webinar_lang ) && function_exists( 'switch_to_locale' ) ) {
	$wi_ty_locale_switched = switch_to_locale( $webinar_data->webinar_lang );
	if ( $wi_ty_locale_switched ) {
		unload_textdomain( 'webinar-ignition' );
		$wi_ty_mo = WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $webinar_data->webinar_lang . '.mo';
		if ( is_readable( $wi_ty_mo ) ) {
			load_textdomain( 'webinar-ignition', $wi_ty_mo );
		}
	}
}

/**
 * @var $webinar_data
 * @var $data
 * @var $leadId
 * @var $instantTest
 * @var $autoDate_format
 * @var $autoTime
 * @var $liveEventMonth
 * @var $liveEventDateDigit
 */

$date            = '';
$webinarTime     = '';
$lead_timezone   = isset( $webinar_data->webinar_timezone ) && class_exists( 'WiEventSchedule' )
	? WiEventSchedule::normalize_tz( (string) $webinar_data->webinar_timezone )
	: ( isset( $webinar_data->webinar_timezone ) ? (string) $webinar_data->webinar_timezone : '' );

$webinar_type = ( webinarignition_is_auto( $webinar_data ) ) ? 'evergreen' : 'live';

$webinar_duration = function_exists( 'wi_participant_campaign_duration_minutes' ) ? wi_participant_campaign_duration_minutes( $webinar_data ) : ( isset( $webinar_data->webinar_start_duration ) ? max( 1, (int) $webinar_data->webinar_start_duration ) : 60 );

if ( class_exists( 'WiEventSchedule' ) && ! empty( $lead ) && is_object( $lead ) ) {
	if ( 'live' === $webinar_type ) {
		$dt = WiEventSchedule::from_campaign_live( $webinar_data );
		if ( $dt ) {
			$lead_tz_raw = class_exists( 'WiCalendarExport' )
				? WiCalendarExport::resolve_lead_tz( $lead )
				: ( ! empty( $lead->lead_timezone ) ? (string) $lead->lead_timezone : ( ! empty( $lead->lead_browser_and_os ) ? (string) $lead->lead_browser_and_os : (string) $webinar_data->webinar_timezone ) );
			$iana        = WiEventSchedule::normalize_tz( $lead_tz_raw );
			$lead_dtz    = new DateTimeZone( $iana );

			$date_format = WiEventSchedule::wi_resolve_display_format( $webinar_data, 'date' );
			$time_format = ! empty( $webinar_data->time_format ) ? $webinar_data->time_format : get_option( 'time_format', 'H:i' );
			if ( in_array( $time_format, array( '12hour', '24hour' ), true ) ) {
				$time_format = get_option( 'time_format', 'H:i' );
			}

			$ts            = $dt->getTimestamp();
			$date          = WiEventSchedule::format_for_display( $ts, $date_format, $lead_dtz );
			$webinarTime   = WiEventSchedule::format_for_display( $ts, $time_format, $lead_dtz );
			$lead_timezone = $iana;
		}
	} elseif ( isset( $webinar_data->lp_schedule_type ) && 'fixed' === $webinar_data->lp_schedule_type ) {
		$dt_fixed = WiEventSchedule::parse_fixed_evergreen_submit( $webinar_data );
		if ( $dt_fixed ) {
			$tz_pick = '';
			if ( ! empty( $lead->lead_timezone ) ) {
				$tz_pick = (string) $lead->lead_timezone;
			} elseif ( ! empty( $webinar_data->auto_timezone_fixed ) ) {
				$tz_pick = (string) $webinar_data->auto_timezone_fixed;
			} elseif ( ! empty( $webinar_data->webinar_timezone ) ) {
				$tz_pick = (string) $webinar_data->webinar_timezone;
			} else {
				$tz_pick = 'UTC';
			}
			$iana     = WiEventSchedule::normalize_tz( $tz_pick );
			$lead_dtz = WiEventSchedule::make_dtz( $iana );

			$date_format = WiEventSchedule::wi_resolve_display_format( $webinar_data, 'date' );
			$time_format = ! empty( $webinar_data->time_format ) ? $webinar_data->time_format : get_option( 'time_format', 'H:i' );
			$date_format = WiEventSchedule::wi_resolve_display_format( $webinar_data, 'date' );
			$time_format = WiEventSchedule::wi_resolve_display_format( $webinar_data, 'time' );

			$ts              = $dt_fixed->getTimestamp();
			$date            = WiEventSchedule::format_for_display( $ts, $date_format, $lead_dtz );
			$webinarTime     = WiEventSchedule::format_for_display( $ts, $time_format, $lead_dtz );
			$lead_timezone   = $iana;
		}
	} else {
		$date_format = WiEventSchedule::wi_resolve_display_format( $webinar_data, 'date' );
		$date        = WiEventSchedule::get_evergreen_slot_formatted( $webinar_data, $lead, $date_format );
		$webinarTime = WiEventSchedule::get_evergreen_time_formatted( $webinar_data, $lead, null, false );
		if ( ! empty( $lead->lead_timezone ) ) {
			$lead_timezone = WiEventSchedule::normalize_tz( (string) $lead->lead_timezone );
		}
	}
}

$wi_ty_data_lead_tz = '';
if ( ! empty( $lead ) && is_object( $lead ) && ! empty( $lead->lead_timezone ) ) {
	$wi_ty_data_lead_tz = class_exists( 'WiEventSchedule' )
		? WiEventSchedule::normalize_tz( (string) $lead->lead_timezone )
		: trim( (string) $lead->lead_timezone );
}

?>

<div class="eventDate ticketSectionNew ts" <?php echo esc_attr( $instantTest ); ?>>
	<div class="dateIcon">
		<img class="wi-ty-date-icon-img" src="<?php echo esc_url( $assets . 'images/datebgnew.png' ); ?>" alt="" decoding="async" />
		<div class="dateMonth">
		<?php // echo esc_html( webinarignition_get_localized_week_day( $webinar_data, $lead ) ); ?> 
		</div>
		<div class="dateDay">
			<?php
				// echo esc_html( webinarignition_get_live_date_day( $webinar_data, $lead ) );
				// echo ( substr( get_locale(), 0, 2 ) === 'en' ) ? '' : '.';
			?>
		</div>
		
		<div class="dateDayWeek">
			<?php // echo esc_html( webinarignition_get_locale_month( $webinar_data, $lead ) ); ?>
		</div>        
        
	</div>

	<div class="dateInfo">
		<div class="dateHeadline">
			<b>
				<?php echo esc_html( $date ); ?>
        	</b>
		</div>
		<div class="dateSubHeadline">
<?php
$sub = ! empty( $webinar_data->lp_webinar_subheadline )
	? (string) $webinar_data->lp_webinar_subheadline
	: trim( $webinarTime . '' );
echo esc_html( $sub );
?>
			·
			<?php if ( $webinar_duration > 0 ) { ?>
				<?php echo esc_html( webinarignition_format_participant_duration_display( $webinar_duration ) ); ?>
			<?php } ?>
		</div>
		<?php if ( '' !== $wi_ty_data_lead_tz ) : ?>
		<div class="wi-registrant-tz-line" style="display:none" aria-live="polite" data-lead-tz="<?php echo esc_attr( $wi_ty_data_lead_tz ); ?>">
			<span class="wi-registrant-tz-label" aria-label="<?php echo esc_attr__( 'Timezone', 'webinar-ignition' ); ?>"><span class="wi-registrant-tz-name"></span></span>
		</div>
		<?php endif; ?>
		
	</div>
</div>
<?php
if ( ! empty( $wi_ty_locale_switched ) ) {
	restore_previous_locale();
}
?>
