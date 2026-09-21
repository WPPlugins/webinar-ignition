<?php
/**
 * @var $webinar_data
 * @var $uid
 * @var $liveEventMonth
 * @var $liveEventDateDigit
 * @var $autoDate_format
 * @var $autoTime
 * @var $is_compact
 * @var $webinarignition_shortcode_params;
 */

 if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
 global $webinarignition_shortcode_params;
if ( function_exists( 'wi_get_shortcode_background_color_style' ) ) {
    $wi_shortcode_background_color = wi_get_shortcode_background_color_style( $webinarignition_shortcode_params, $webinar_data->id );
}

if ( function_exists( 'wi_get_shortcode_contrast_color_style' ) ) {
    $wi_shortcode_contrast_color = wi_get_shortcode_contrast_color_style( $webinarignition_shortcode_params, $webinar_data->id );	
    $wi_shortcode_contrast_color_only = wi_get_shortcode_contrast_color_style( $webinarignition_shortcode_params, $webinar_data->id, true );	
}
?>
 
<?php
$_wi_live_dates_lang = ( ! empty( $webinar_data->webinar_lang ) && class_exists( 'WebinarignitionManager' ) )
	? WebinarignitionManager::webinarignition_resolve_participant_locale( (string) $webinar_data->webinar_lang )
	: (string) $webinar_data->webinar_lang;
?>
<div class="eventDate <?php echo esc_attr( $uid ); ?> wi-live-dates-wrap<?php echo ! empty( $is_compact ) ? ' wi-live-dates-wrap--compact' : ''; ?>" data-wi-type="live" data-wi-webinar-id="<?php echo esc_attr( (string) $webinar_data->id ); ?>" data-wi-webinar-lang="<?php echo esc_attr( $_wi_live_dates_lang ); ?>"

<?php 
		if ( ! empty( $wi_shortcode_background_color ) ) {
			echo 'style="' . esc_attr( $wi_shortcode_background_color ) . '; border-top: 1px solid ' . esc_attr( $wi_shortcode_contrast_color_only ) . '; border-bottom: 1px solid ' . esc_attr( $wi_shortcode_contrast_color_only ) . ';"';
		}

	?>
	
	><div class="dateIcon">
		<div class="dateMonth">
			<?php // echo esc_html( $localized_month ); ?>
		</div>
		<div class="dateDay">
			<?php
			// echo esc_html( $webinarDateObject->format( 'd' ) );
			// echo ( 'en' === substr( get_locale(), 0, 2 ) ) ? '' : '.';
			?>
		</div>

			<div class="dateDayWeek">
				<?php // echo esc_html( $localized_week_day ); ?>
			</div>
	</div>

		<div class="dateInfo wi_date_time_wrap">
			<div class="dateHeadline"
				<?php if ( !empty( $wi_shortcode_contrast_color ) ) : ?>
				style="<?php echo esc_attr( $wi_shortcode_contrast_color ); ?>"
			<?php endif; ?>
			><?php  echo esc_html( $localized_date ); ?></div>
			
			<div class="dateSubHeadline"
				<?php if ( !empty( $wi_shortcode_contrast_color ) ) : ?>
				style="<?php echo esc_attr( $wi_shortcode_contrast_color ); ?>"
			<?php endif; ?>
			>
				<?php
				if ( $webinar_data ) {
					// Kernel-first: use WiEventSchedule for DST-correct time formatting.
					$webinarTime = '';
					if ( class_exists( 'WiEventSchedule' ) ) {
						$webinarTime = WiEventSchedule::get_live_time_formatted( $webinar_data );
					}
					// Legacy fallback if kernel unavailable.
					if ( '' === $webinarTime ) {
						$webinarDateObject = DateTime::createFromFormat( 'm-d-Y h:i A', $webinar_data->webinar_date . ' ' . $webinar_data->webinar_start_time, new DateTimeZone( $webinar_data->webinar_timezone ) );
						if ( $webinarDateObject === false ) {
							$webinarDateObject = DateTime::createFromFormat( 'm-d-Y H:i', $webinar_data->webinar_date . ' ' . $webinar_data->webinar_start_time, new DateTimeZone( $webinar_data->webinar_timezone ) );
						}
						if ( $webinarDateObject === false ) {
							$webinarDateObject = DateTime::createFromFormat( 'm-d-Y ' . $webinar_data->time_format, $webinar_data->webinar_date . ' ' . $webinar_data->webinar_start_time, new DateTimeZone( $webinar_data->webinar_timezone ) );
						}
						$webinarTime = ( $webinarDateObject !== false ) ? $webinarDateObject->format( $webinar_data->time_format ) : '';
					}

					$_wi_tz_duration_text = '';
					if ( function_exists( 'wi_participant_campaign_duration_minutes' ) && function_exists( 'webinarignition_format_participant_duration_display' ) ) {
						$_wi_tz_duration_m = wi_participant_campaign_duration_minutes( $webinar_data );
						if ( $_wi_tz_duration_m > 0 ) {
							$_wi_tz_duration_text = webinarignition_format_participant_duration_display( $_wi_tz_duration_m );
						}
					}

					echo esc_html( $webinarTime );
					if ( '' !== $_wi_tz_duration_text ) {
						echo '<span class="wi-registrant-duration-sep" aria-hidden="true"> · </span><span class="wi-registrant-duration">';
						echo esc_html( $_wi_tz_duration_text );
						echo '</span>';
					}
				}
				?>
			</div>
			<?php
			$_wi_tz_live_reg_layout = true;
			$wi_tz_line_path = WEBINARIGNITION_PATH . 'inc/lp/partials/registration_page/wi-registrant-tz-line.php';
			if ( file_exists( $wi_tz_line_path ) ) {
				include $wi_tz_line_path;
			}
			unset( $_wi_tz_live_reg_layout );
			?>
		</div>
</div>
