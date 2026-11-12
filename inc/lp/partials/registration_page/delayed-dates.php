<?php
/**
 * @var $webinar_data
 * @var $uid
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
	$wi_slot_unix = '';
	if ( class_exists( 'WiEventSchedule' ) ) {
		$wi_delayed_tz = isset( $webinar_data->auto_timezone_delayed ) ? (string) $webinar_data->auto_timezone_delayed : 'UTC';
		if ( isset( $webinar_data->delayed_timezone_type ) && 'user_specific' === $webinar_data->delayed_timezone_type && function_exists( 'wp_timezone_string' ) ) {
			$wi_delayed_tz = wp_timezone_string();
		}
		$wi_delayed_slot = WiEventSchedule::evergreen_authoritative_slot_for_lead( $webinar_data, $wi_delayed_tz );
		if ( $wi_delayed_slot instanceof DateTimeImmutable ) {
			$wi_slot_unix = (string) $wi_delayed_slot->getTimestamp();
		}
	}

	$dateTime     = webinarignition_make_delayed_date( $webinar_data );
	$wi_delayed_ts = $dateTime instanceof DateTime ? (string) $dateTime->getTimestamp() : '';
?>
<div class="eventDate fixed-type delayed-type delayed-dates <?php echo esc_attr( $uid ); ?>" data-wi-type="delayed" data-wi-webinar-id="<?php echo esc_attr( (string) $webinar_data->id ); ?>" data-wi-webinar-lang="<?php echo esc_attr( (string) $webinar_data->webinar_lang ); ?>" data-wi-delayed-ts="<?php echo esc_attr( $wi_delayed_ts ); ?>" data-wi-slot-unix="<?php echo esc_attr( $wi_slot_unix ); ?>"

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
	
	>
	<?php
	// B4 (2026-07-27): the hardcoded 'l, F j, Y' fallback bypassed the resolver and
	// printed the LONG weekday, while settings and grid show the short one. One
	// source of truth — the host's stored choice still wins inside the resolver.
	$date_format  = class_exists( 'WiEventSchedule' )
		? WiEventSchedule::wi_resolve_display_format( $webinar_data, 'date' )
		: ( ! empty( $webinar_data->date_format ) ? $webinar_data->date_format : 'D, j. F Y' );
	$delayed_date = wp_date( $date_format, $dateTime->getTimestamp() );
	?>


<div class="wi-datetime-icon-wrap">
	<div class="wi-icon-wrap">
		<img src="<?php echo esc_url( WEBINARIGNITION_URL . 'inc/lp/images/datebgnew.png' ); ?>"/>
	</div>
	<div class="wi-datetime">
		
		<span class="wi-date"
		<?php if ( !empty( $wi_shortcode_contrast_color ) ) : ?>
				style="<?php echo esc_attr( $wi_shortcode_contrast_color ); ?>"
			<?php endif; ?>
			>
			<?php 
				if ( ! empty( $delayed_date ) ) {
					echo esc_html( $delayed_date );
				} else {
					// Example date format (not real date, just sample)
					echo esc_html__( 'No date available', 'webinar-ignition' );
				}
			?>								
		</span>
		<span class="wi-time"
		<?php if ( !empty( $wi_shortcode_contrast_color ) ) : ?>
				style="<?php echo esc_attr( $wi_shortcode_contrast_color ); ?>"
			<?php endif; ?>
			>
		<?php
		echo esc_html( webinarignition_auto_custom_time( $webinar_data, $webinar_data->auto_time_delayed ) );
		?>
	</span>
		<?php
		$wi_tz_line_path = WEBINARIGNITION_PATH . 'inc/lp/partials/registration_page/wi-registrant-tz-line.php';
		if ( file_exists( $wi_tz_line_path ) ) {
			include $wi_tz_line_path;
		}
		?>
	</div>
</div>


	
	
	




	

	<input type="hidden" id="webinar_start_date" value="<?php echo esc_html( $dateTime->format( 'Y-m-d' ) ); ?>"/>
	<input type="hidden" id="webinar_start_time" value="<?php echo esc_html( $webinar_data->auto_time_delayed ); ?>"/>
	<input type="hidden" id="timezone_user"
			value="
			<?php
			if ( 'user_specific' !== $webinar_data->delayed_timezone_type ) {
				echo esc_html( $webinar_data->auto_timezone_delayed );
			}
			?>
					">
	<input type="hidden" id="today_date" value="<?php echo esc_html( wp_date( 'Y-m-d', time() ) ); ?>">
	<br clear="left"/>
</div>
