<?php 

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * @var $webinarId
 * @var $webinar_data
 */
$prefix = 'webinarInfo-';
$uid = wp_unique_id( $prefix );
?>

<div id="<?php echo esc_attr( $uid ); ?>" class="webinarInfo webinarInfo-<?php echo esc_attr( $webinarId ); ?>">
	<div class="webinarTopBar">
		<?php echo wi_fa3_icon( 'exclamation-sign' ); ?>
		<?php webinarignition_display( $webinar_data->webinar_info_block_title, _x( 'About this session', 'user_journey', 'webinar-ignition' ) ); ?>
	</div>

	<div class="webinarInner">
		<div class="webinarTitleBar"><?php echo wi_fa3_icon( 'microphone' ); ?>
			<?php webinarignition_display( $webinar_data->webinar_info_block_host, _x( 'Your host', 'user_journey', 'webinar-ignition' ) ); ?>
		</div>
		<div class="webinarInfoCopy">
			<?php webinarignition_display( $webinar_data->webinar_host, _x( 'Your host name', 'user_journey', 'webinar-ignition' ) ); ?>
		</div>
		<div class="webinarTitleBar webinarTitleBarAdded"><?php echo wi_fa3_icon( 'info' ); ?>
			<?php webinarignition_display( $webinar_data->webinar_info_block_desc, _x( 'What you will take away', 'user_journey', 'webinar-ignition' ) ); ?>
		</div>
		<div class="webinarInfoCopy">
			<?php webinarignition_display( $webinar_data->webinarURLName2, _x( 'A live session with your host. Practical, interactive, and easy to join from your browser.', 'user_journey', 'webinar-ignition' ) ); ?>
		</div>
	</div>
</div>
