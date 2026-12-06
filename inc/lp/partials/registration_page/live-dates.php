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
<div class="eventDate <?php echo esc_attr( $uid ); ?> wi-live-dates-wrap<?php echo ! empty( $is_compact ) ? ' wi-live-dates-wrap--compact' : ''; ?>" data-wi-type="live" data-wi-webinar-id="<?php echo esc_attr( (string) $webinar_data->id ); ?>" data-wi-webinar-lang="<?php echo esc_attr( $_wi_live_dates_lang ); ?>" data-wi-live-card="1"<?php echo function_exists( 'wi_live_channel_attrs' ) ? wi_live_channel_attrs( $webinar_data ) : ''; ?>

<?php 
		if ( ! empty( $wi_shortcode_background_color ) ) {
			// Border only with a real colour: "1px solid" without one is invalid CSS and left
			// the block without any edge (measured 2026-11-07: the markup carried
			// "1px solid default" because the block was saved without a colour choice).
			$wi_dates_style = (string) $wi_shortcode_background_color;
			if ( ! empty( $wi_shortcode_contrast_color_only ) ) {
				$wi_dates_style .= '; border-top: 1px solid ' . $wi_shortcode_contrast_color_only . '; border-bottom: 1px solid ' . $wi_shortcode_contrast_color_only;
			}
			echo 'style="' . esc_attr( $wi_dates_style ) . '"';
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
			<div class="dateHeadline" data-wi-live-field="date"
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
			// #Startet-in (Tobias 2026-11-12): the same light bar as on the grid card,
			// right under the date line. Lives here and not in a page block, so every
			// live registration page has it, in every language, without the host
			// editing a page. Renders nothing when there is no single start time.
			if ( function_exists( 'webinarignition_render_event_countdown_bar' ) && function_exists( 'webinarignition_wi_event_countdown_anchor' ) ) {
				$wi_reg_cd_anchor = webinarignition_wi_event_countdown_anchor( $webinar_data, null );
				if ( ! empty( $wi_reg_cd_anchor ) ) {
					echo webinarignition_render_event_countdown_bar( array( //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						'target_unix'   => $wi_reg_cd_anchor['target'],
						'server_unix'   => $wi_reg_cd_anchor['server'],
						'surface'       => 'reg',
						'variant'       => 'inline',
						'precision'     => 'minute',
						'label'         => function_exists( 'wi_campaign_text_starts_in' ) ? wi_campaign_text_starts_in() : _x( 'starts in', 'user_journey', 'webinar-ignition' ),
						'started_label' => function_exists( 'wi_campaign_text_started' ) ? wi_campaign_text_started() : _x( 'started', 'user_journey', 'webinar-ignition' ),
						'show_elapsed'  => false,
					) );
				}
			}
			$_wi_tz_live_reg_layout = true;
			$wi_tz_line_path = WEBINARIGNITION_PATH . 'inc/lp/partials/registration_page/wi-registrant-tz-line.php';
			if ( file_exists( $wi_tz_line_path ) ) {
				include $wi_tz_line_path;
			}
			unset( $_wi_tz_live_reg_layout );
			?>
		</div>
</div>
