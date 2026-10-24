<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

$wi_ty_locale_switched    = false;
$wi_ty_core_locale_pushed = false;
if ( ! empty( $webinar_data->webinar_lang ) ) {
	if ( function_exists( 'switch_to_locale' ) ) {
		$wi_ty_locale_switched = switch_to_locale( $webinar_data->webinar_lang );
	}
	// A false return means a determine_locale filter already reports this language, not that
	// the catalogs are loaded. Load our own strings either way, and the core catalog behind
	// the month and weekday names when WordPress skipped it.
	WebinarignitionManager::webinarignition_load_participant_textdomain( $webinar_data->webinar_lang );
	if ( ! $wi_ty_locale_switched ) {
		$wi_ty_core_locale_pushed = WebinarignitionManager::webinarignition_push_core_locale(
			WebinarignitionManager::webinarignition_resolve_participant_locale( (string) $webinar_data->webinar_lang )
		);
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
$wi_ty_context_time = false;
$wi_ty_tz_differs   = false;
$wi_ty_is_preview   = class_exists( 'WiEventSchedule' ) && method_exists( 'WiEventSchedule', 'is_preview_display_context' )
	? WiEventSchedule::is_preview_display_context()
	: ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() );
$wi_ty_is_admin     = is_user_logged_in() && current_user_can( 'manage_options' );

$webinar_type = ( webinarignition_is_auto( $webinar_data ) ) ? 'evergreen' : 'live';

$webinar_duration = function_exists( 'wi_participant_campaign_duration_minutes' ) ? wi_participant_campaign_duration_minutes( $webinar_data ) : ( isset( $webinar_data->webinar_start_duration ) ? max( 1, (int) $webinar_data->webinar_start_duration ) : 60 );

if ( ! $wi_ty_is_preview && ( empty( $lead ) || ! is_object( $lead ) || ( isset( $lead->ID ) && '11111' === (string) $lead->ID ) ) && ! empty( $leadinfo ) && is_object( $leadinfo ) ) {
	$lead = $leadinfo;
}

if ( ! $wi_ty_is_preview && ( empty( $lead ) || ! is_object( $lead ) || ( isset( $lead->ID ) && '11111' === (string) $lead->ID ) ) && function_exists( 'webinarignition_get_lead_info' ) && ! empty( $_GET['lid'] ) ) {
	$wi_ty_req_lid = trim( rawurldecode( sanitize_text_field( wp_unslash( $_GET['lid'] ) ) ) );
	if ( '' !== $wi_ty_req_lid && 0 !== strcasecmp( $wi_ty_req_lid, '[lead_id]' ) ) {
		// Hash-gate: resolve through the ONE guarded resolver so a numeric ?lid never renders a
		// stranger's date/identity on the ticket (host preview exempt).
		$wi_ty_req_lead = function_exists( 'wi_resolve_participant_lead' )
			? wi_resolve_participant_lead( $wi_ty_req_lid, $webinar_data, false )
			: webinarignition_get_lead_info( $wi_ty_req_lid, $webinar_data );
		if ( is_object( $wi_ty_req_lead ) ) {
			$lead = $wi_ty_req_lead;
		}
	}
}

if ( class_exists( 'WiEventSchedule' ) && method_exists( 'WiEventSchedule', 'event_display_context' ) ) {
	$wi_participant_time = WiEventSchedule::event_display_context( $webinar_data, $lead, $wi_ty_is_preview );
	if ( ! empty( $wi_participant_time['date'] ) || ! empty( $wi_participant_time['time'] ) ) {
		$date               = isset( $wi_participant_time['date'] ) ? (string) $wi_participant_time['date'] : '';
		$webinarTime        = isset( $wi_participant_time['time'] ) ? (string) $wi_participant_time['time'] : '';
		$lead_timezone      = isset( $wi_participant_time['iana'] ) ? (string) $wi_participant_time['iana'] : $lead_timezone;
		$wi_ty_context_time = true;
		$wi_ty_tz_differs   = ! empty( $wi_participant_time['tz_differs'] );
	}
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
$sub = $wi_ty_context_time && '' !== trim( $webinarTime )
	? trim( $webinarTime )
	: ( ! empty( $webinar_data->lp_webinar_subheadline )
		? (string) $webinar_data->lp_webinar_subheadline
		: trim( $webinarTime . '' ) );
echo esc_html( $sub );
?>
			·
			<?php if ( $webinar_duration > 0 ) { ?>
				<?php echo esc_html( webinarignition_format_participant_duration_display( $webinar_duration ) ); ?>
			<?php } ?>
		</div>
		<?php
		if ( $wi_ty_is_admin && $wi_ty_tz_differs && '' !== trim( (string) $lead_timezone ) ) :
			$wi_ty_admin_tz_label = trim( (string) $lead_timezone );
			try {
				$wi_ty_tz_obj  = new DateTimeZone( $wi_ty_admin_tz_label );
				$wi_ty_off_sec = $wi_ty_tz_obj->getOffset( new DateTime( 'now', $wi_ty_tz_obj ) );
				$wi_ty_off_h   = intdiv( abs( $wi_ty_off_sec ), 3600 );
				$wi_ty_off_m   = intdiv( abs( $wi_ty_off_sec ) % 3600, 60 );
				$wi_ty_off_str = 'UTC' . ( $wi_ty_off_sec < 0 ? '-' : '+' ) . $wi_ty_off_h . ( $wi_ty_off_m ? sprintf( ':%02d', $wi_ty_off_m ) : '' );
				$wi_ty_admin_tz_label = trim( (string) $lead_timezone ) . ' (' . $wi_ty_off_str . ')';
			} catch ( Exception $wi_ty_tz_e ) {
				$wi_ty_admin_tz_label = trim( (string) $lead_timezone );
			}
		?>
		<div class="wi-ty-admin-tz-note" style="margin-top:8px;padding:6px 10px;border:1px dashed #c9a227;border-radius:4px;background:#fffbe6;color:#7a5c00;font-size:13px;line-height:1.4">
			<strong><?php echo esc_html__( 'Admin preview', 'webinar-ignition' ); ?>:</strong>
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: timezone label, e.g. America/Panama (UTC-5) */
					__( 'shown in %s. Participants see their own local time.', 'webinar-ignition' ),
					$wi_ty_admin_tz_label
				)
			);
			?>
		</div>
		<?php endif; ?>
		
	</div>
</div>
<?php
if ( ! empty( $wi_ty_locale_switched ) ) {
	restore_previous_locale();
}
if ( ! empty( $wi_ty_core_locale_pushed ) ) {
	WebinarignitionManager::webinarignition_pop_core_locale();
}
?>
