<?php 

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * @var $webinar_data
 */
	$_wi_part_locale = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_resolve_participant_locale( (string) $webinar_data->webinar_lang ) : (string) $webinar_data->webinar_lang;
	switch_to_locale( $_wi_part_locale );
	unload_textdomain( 'webinar-ignition' );
	$_wi_part_mo = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_mofile_for_locale( $_wi_part_locale ) : WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $_wi_part_locale . '.mo';
	if ( $_wi_part_mo && is_readable( $_wi_part_mo ) ) {
		load_textdomain( 'webinar-ignition', $_wi_part_mo );
	}

	$lp_webinar_host_block = isset($webinar_data->lp_webinar_host_block) ? $webinar_data->lp_webinar_host_block : '';
	$prefix                = 'hostInfoBlock-';
	$uid                   = wp_unique_id( $prefix );

if ( 'hide' !== $lp_webinar_host_block ) {
	?>
	<div class="hostInfoBlock <?php echo esc_attr( $uid ); ?>">
		<div class="hostInfoPhoto">
			<img src="
			<?php
			webinarignition_display(
				isset($webinar_data->lp_host_image) ? $webinar_data->lp_host_image : '',
				WEBINARIGNITION_URL . 'images/generic-headshot-male.jpg'
			);
			?>
			"/>
		</div>

		<div class="hostInfoCopy">
			<?php
			webinarignition_display(
				isset($webinar_data->lp_host_info) ? $webinar_data->lp_host_info : '',
				_x( 'Share a short intro about yourself and what participants can expect — warm, clear, and in your own voice.', 'user_journey', 'webinar-ignition' ) . '<br><b>' . _x( 'Your name', 'user_journey', 'webinar-ignition' ) . '</b>'
			);
			?>
		</div>
	</div>
	<?php
	restore_previous_locale();

}//end if