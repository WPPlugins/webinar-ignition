<?php
if (! defined('ABSPATH')) exit; // Exit if accessed directly
/**
 * @var $webinar_data
 * @var $is_list
 */

$webinarId = $webinar_data->id;
global $wi_ty_countdown_in_required_callout;
$wi_ty_in_required_callout = ! empty( $wi_ty_countdown_in_required_callout );
?>
<div class="wi-code-example-wrap">
	<?php if ( ! empty( $is_list ) && ! $wi_ty_in_required_callout ) { ?>
		<p class="wi-desc-top"><?php esc_html_e( 'Countdown section', 'webinar-ignition' ); ?> <strong style="color:#d63638;"><?php esc_html_e( 'Required', 'webinar-ignition' ); ?></strong></p>
	<?php } ?>
	<p class="code-example">
		<span class="code-example-value">[wi_webinar_block id="<?php echo esc_html( $webinarId ); ?>" block="ty_countdown"]</span><!--
	--><span class="code-example-copy"><?php esc_html_e( 'copy', 'webinar-ignition' ); ?></span><!--
	--><span class="code-example-copied"><?php esc_html_e( 'Copied. Input into your content!', 'webinar-ignition' ); ?></span>
	</p>
	<?php if ( ! empty( $is_list ) ) { ?>
		<p class="wi-desc-bottom text-light text-base"><?php esc_html_e( 'Countdown section', 'webinar-ignition' ); ?></p>
	<?php } ?>
</div>
