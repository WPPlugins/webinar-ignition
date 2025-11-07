<?php
/**
 * @var $webinar_data
 * @var $uid
 * @var $liveEventMonth
 * @var $liveEventDateDigit
 * @var $autoDate_format
 * @var $autoTime
 * @var $is_compact
 */

 if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
$wi_use_fse_colors = get_option('webinarignition_use_grid_custom_color', 0); 
?>

<div class="eventDate <?php echo esc_attr( $uid ); ?> wi-live-dates-wrap <?php if($wi_use_fse_colors == 1) { echo "wi-ignore-fsc";} ?>">
	<!-- code location 289 -->
	<div class="dateIcon">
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

	<?php
	if ( ! $is_compact ) {
		if (preg_match('/UTC([+-]\d+(\.\d+)?)/', $webinar_data->webinar_timezone, $matches)) {
			// Convert offset to valid "+HH:MM" format
			$offset = floatval($matches[1]);
			$hours = floor($offset);
			$minutes = ($offset - $hours) * 60;
			$timezone_offset = sprintf('%+03d:%02d', $hours, abs($minutes));
		} else {
	
			// Assume the input is already a valid timezone identifier
			$timezone_offset = $webinar_data->webinar_timezone;
		}
		if (!in_array($timezone_offset, timezone_identifiers_list())) {
			error_log("Invalid timezone: " . $timezone_offset);
			$timezone_offset = 'UTC'; // Fallback to UTC
		}
		$dateTimeZone = new DateTimeZone($timezone_offset);		$dateTime = new DateTime();
		$dateTime->setTimeZone($dateTimeZone);
		$tz_abbr     = $dateTime->format( 'T' );
		$tz_name     = $dateTime->getTimezone()->getName();
		if ( ! empty( $webinar_data->display_tz ) && ( $webinar_data->display_tz == 'yes' ) ) {
			$tz_abbr     = $tz_name.' ('.$tz_abbr.') ';
		}else{
			$tz_abbr     = '';
		}
		
		?>
		<div class="dateInfo wi_date_time_wrap">
			<div class="dateHeadline"><?php  echo esc_html( $localized_date ); ?></div>
			
			<div class="dateSubHeadline">
				<?php
				$webinarDateObject      = DateTime::createFromFormat( 'm-d-Y h:i A', $webinar_data->webinar_date. ' '. $webinar_data->webinar_start_time, new DateTimeZone( $webinar_data->webinar_timezone ) );	
				$webinarTime = $webinarDateObject->format($webinar_data->time_format);

				$webinar_duration =  isset( $webinar_data->webinar_start_duration ) ? sanitize_text_field($webinar_data->webinar_start_duration ) : 60;
				/* translators: %s: Webinar duration in minutes. */	
				echo esc_html($webinarTime) . " | " . esc_html( sprintf( __( 'Duration: %s minutes', 'webinar-ignition' ), $webinar_duration ) );
				?>
			</div>
		</div>
		<?php
	}
	?>
	<br clear="left"/>
</div>
