<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
/**
 * @var $webinarId
 * @var $webinar_data
 */

$prefix = 'webinarGivaway-';
$uid = wp_unique_id( $prefix );

if ( wi_webinar_giveaway_is_visible( $webinar_data ) ) {
	?>
	<div id="<?php echo esc_attr( $uid ); ?>" class="webinarQA webinarGivaway webinarGivaway-<?php echo esc_attr( $webinarId ); ?>">
		<div class="webinarTopBar">
			<?php echo wi_fa3_icon( 'question-sign' ); ?> <?php webinarignition_display( $webinar_data->webinar_giveaway_title, __( 'Your Special Gift:', 'webinar-ignition' ) ); ?>
		</div>
		<div class="webinarInner">
			<?php webinarignition_get_webinar_giveaway_compact( $webinar_data, true ); ?>
		</div>
	</div>
	<?php
}
?>
