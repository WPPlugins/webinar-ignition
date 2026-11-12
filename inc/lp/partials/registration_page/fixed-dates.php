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
$wi_slot_unix = '';
if ( class_exists( 'WiEventSchedule' ) ) {
	$wi_fixed_slot = WiEventSchedule::parse_fixed_evergreen_submit( $webinar_data );
	if ( $wi_fixed_slot instanceof DateTimeImmutable ) {
		$wi_slot_unix = (string) $wi_fixed_slot->getTimestamp();
	}
}

?>

<div 
	class="eventDate fixed-type wi-fixed-dates-wrap <?php echo esc_attr( $uid ); ?>" data-wi-type="fixed" data-wi-webinar-id="<?php echo esc_attr( (string) $webinar_data->id ); ?>" data-wi-webinar-lang="<?php echo esc_attr( (string) $webinar_data->webinar_lang ); ?>" data-wi-slot-unix="<?php echo esc_attr( $wi_slot_unix ); ?>"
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

	$split_date = !empty($webinar_data->auto_date_fixed) ? explode('-', $webinar_data->auto_date_fixed) : [];
	// B4 (2026-07-27): the hardcoded 'l, F j, Y' fallback bypassed the resolver and
	// printed the LONG weekday, while settings and grid show the short one. One
	// source of truth — the host's stored choice still wins inside the resolver.
	$date_format = class_exists( 'WiEventSchedule' )
		? WiEventSchedule::wi_resolve_display_format( $webinar_data, 'date' )
		: ( ! empty( $webinar_data->date_format ) ? $webinar_data->date_format : 'D, j. F Y' );
	$auto_date   = webinarignition_get_translated_date( $webinar_data->auto_date_fixed, 'Y-m-d', $date_format );
	?>
	
	<div class="wi_fix_wrap">

		<div class="wi_img_wrap">

			<img width="50px" src="<?php echo esc_url( WEBINARIGNITION_URL . 'inc/lp/images/datebgnew.png' ); ?>"/>

		</div>

		<div class="wi_date_and_time_wrap">

			<span 
				class="fixed-web-date"
				<?php 
					if ( ! empty( $wi_shortcode_contrast_color ) ) {
						echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
					}
				?>
			>
				<?php echo esc_html( $auto_date ); ?>
			</span>


		<span 
			class="fixed-web-time" 
			<?php if ( !empty( $wi_shortcode_contrast_color ) ) : ?>
				style="<?php echo esc_attr( $wi_shortcode_contrast_color ); ?>"
			<?php endif; ?>
		>
			<?php echo esc_html( webinarignition_auto_custom_time( $webinar_data, $webinar_data->auto_time_fixed ) ); ?> 
		</span>


			<?php
		$wi_tz_line_path = WEBINARIGNITION_PATH . 'inc/lp/partials/registration_page/wi-registrant-tz-line.php';
		if ( file_exists( $wi_tz_line_path ) ) {
			include $wi_tz_line_path;
		}
		?>
	</div>

		</div>

	</div>

	<input type="hidden" id="webinar_start_date"
			value="<?php echo isset($split_date[2]) ? esc_html($split_date[2]) : ''; ?>-<?php echo isset($split_date[0]) ? esc_html($split_date[0]) : ''; ?>-<?php echo isset($split_date[1]) ? esc_html($split_date[1]) : ''; ?>"/>
	<input type="hidden" id="webinar_start_time" value="<?php echo esc_html( $webinar_data->auto_time_fixed ); ?>"/>
	<input type="hidden" id="timezone_user" value="<?php echo esc_html( $webinar_data->auto_timezone_fixed ); ?>">
	<input type="hidden" id="today_date" value="<?php echo esc_html( wp_date( 'Y-m-d', time() ) ); ?>">
	<br clear="left"/>
</div>
