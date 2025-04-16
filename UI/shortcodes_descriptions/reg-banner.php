<?php
if (! defined('ABSPATH')) exit; // Exit if accessed directly
/**
 * @var $webinar_data
 * @var $is_list
 */
?>
<div class="wi-code-example-wrap">
	<?php
	$webinarId = esc_attr($webinar_data->id);
	if (! empty($is_list)) { ?>
		<p class="wi-desc-top"><?php echo esc_html__('This shortcode display webinar banner image', 'webinar-ignition'); ?> </p>
	<?php }	?>
	<p class="code-example">
		<span class="code-example-value">[wi_webinar_block id="<?php echo esc_attr($webinarId); ?>" block="reg_banner"]</span><!--
	--><span class="code-example-copy"><?php echo esc_html__('Copy', 'webinar-ignition'); ?></span><!--
	--><span class="code-example-copied"><?php echo esc_html__('Copied!', 'webinar-ignition'); ?></span>
	</p>
	<?php if (! empty($is_list)) { ?>
		<p class="wi-desc-bottom text-light text-base"><?php echo esc_html__('For display of webinar banner image', 'webinar-ignition'); ?> </p>
	<?php }	?>
	<?php if (! empty($is_list)) { ?>
		<hr>
	<?php } ?>
</div>