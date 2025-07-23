<?php 

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
switch_to_locale( $webinar_data->webinar_lang );
unload_textdomain( 'webinar-ignition' );
load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $webinar_data->webinar_lang . '.mo' );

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
$webinar_type = 'AUTO' === $webinar_data->webinar_date ? 'evergreen' : 'live';
if($webinar_type == 'live'){
	$webinar_duration =  isset( $webinar_data->webinar_start_duration ) ? sanitize_text_field($webinar_data->webinar_start_duration ) : 60;
}

?>

<div class="eventDate ticketSectionNew ts" <?php echo esc_attr( $instantTest ); ?>>
	<div class="dateIcon">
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
			<?php echo esc_html( webinarignition_get_localized_week_day( $webinar_data, $lead ) ).", ". esc_html( webinarignition_get_localized_date( $webinar_data, $lead ) ); ?>
		</div>
		<div class="dateSubHeadline test1">
			<?php echo esc_html( $webinar_data->lp_webinar_subheadline ? $webinar_data->lp_webinar_subheadline : esc_html__( 'At', 'webinar-ignition' ) . ' ' . esc_html( $autoTime ) ); ?>
		</div>
		<?php if($webinar_type == 'live'){ ?>
			<div class="dateSubHeadline test1">
				<?php echo esc_html__( 'Duration:', 'webinar-ignition' ) ." ". esc_html( $webinar_duration ) . esc_html__( 'minutes', 'webinar-ignition' ); ?>
			</div>
		<?php } ?>
	</div>

	<br clear="left">
</div>
