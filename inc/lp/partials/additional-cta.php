<?php
/**
 * @var $webinar_data
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$webinar_cta_by_position = WebinarignitionManager::webinarignition_get_webinar_cta_by_position( $webinar_data );

if (
	empty( $webinar_cta_by_position )
	|| empty( $webinar_cta_by_position['is_time'] )
	|| empty( $webinar_cta_by_position['outer'] )
) {
	$additional_autoactions = array();
} else {
	$additional_autoactions = $webinar_cta_by_position['outer'];
}

$cta_border_desktop = '';
$cta_border_mobile = '';

if ( WebinarignitionPowerups::webinarignition_is_multiple_cta_enabled( $webinar_data ) ) {
	if ( isset( $webinar_data->cta_border_desktop ) && 'no' === $webinar_data->cta_border_desktop ) {
		$cta_border_desktop = ' cta_border_hide_desktop';
	}

	if ( isset( $webinar_data->cta_border_mobile ) && 'no' === $webinar_data->cta_border_mobile ) {
		$cta_border_mobile = ' cta_border_hide_mobile';
	}
}

foreach ( $additional_autoactions as $index => $additional_autoaction ) {
	$cta_position = $cta_position_default;

	if ( ! empty( $additional_autoaction['cta_position'] ) ) {
		$cta_position = $additional_autoaction['cta_position'];
	}

	if ( $cta_position !== $cta_position_allowed ) {
		continue;
	}

	$max_width = '';

	if ( ! empty( $additional_autoaction['auto_action_max_width'] ) ) {
		$max_width = $additional_autoaction['auto_action_max_width'];
	}

	$auto_action_title = __( 'Click here', 'webinar-ignition' );

	if ( ! empty( $additional_autoaction['auto_action_title'] ) ) {
		$auto_action_title = $additional_autoaction['auto_action_title'];
	} elseif ( isset($additional_autoaction['auto_action_btn_copy']) && $additional_autoaction['auto_action_btn_copy'] ) {
		$auto_action_title = $additional_autoaction['auto_action_btn_copy'];
	}
	?>
	<div id="wi-cta-<?php echo absint( $index ); ?>-tab" class="timedUnderArea <?php echo esc_attr( $cta_border_desktop ) . esc_attr( $cta_border_mobile ); ?> wi-cta-tab" style="display: none; left:100vw;">
		<div id="orderBTNCopy_<?php echo absint( $index ); ?>">
			<?php
			// Advanced Iframe detection for evergreen sidebar CTAs
			if ( ! function_exists( 'is_plugin_active' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$advanced_iframe_active = ( function_exists( 'is_plugin_active' ) && 
				( is_plugin_active( 'advanced-iframe/advanced-iframe.php' ) || 
				  is_plugin_active( 'advanced-iframe-pro/advanced-iframe-pro.php' ) ) );
			
			$cta_content = isset( $additional_autoaction['auto_action_copy'] ) ? $additional_autoaction['auto_action_copy'] : '';
			$response_has_advanced_iframe = ( strpos( $cta_content, '[advanced_iframe' ) !== false );
			$show_install_advanced_iframe = ( ! $advanced_iframe_active && $response_has_advanced_iframe );
			
			if ( $show_install_advanced_iframe ) {
				$advanced_iframe_install_url = admin_url( 'plugin-install.php?tab=plugin-information&plugin=advanced-iframe' );
				$install_advanced_iframe_text = __( 'Install Advanced Iframe', 'webinar-ignition' );
				$refresh_msg = __( 'After installing and activating, refresh this page to see your content.', 'webinar-ignition' );
				$refresh_btn = __( 'Refresh page', 'webinar-ignition' );
				?>
				<div class="wi-advanced-iframe-install-block" style="text-align: center; padding: 20px; background: #f9f9f9; border: 1px solid #ddd; border-radius: 4px; margin: 10px 0;">
					<a href="<?php echo esc_url( $advanced_iframe_install_url ); ?>" target="_blank" rel="noopener noreferrer" class="wi-advanced-iframe-btn" ><?php echo esc_html( $install_advanced_iframe_text ); ?></a>
					<p class="wi-advanced-iframe-refresh-msg" style="margin: 10px 0; color: #666; font-size: 14px;"><?php echo esc_html( $refresh_msg ); ?></p>
					<button type="button" class="wi-advanced-iframe-refresh-btn" onclick="window.location.reload();" ><?php echo esc_html( $refresh_btn ); ?></button>
				</div>
				<?php
			} else {
				include WEBINARIGNITION_PATH . 'inc/lp/partials/print_cta.php';
			}
			?>
		</div>

		<div id="orderBTNArea_<?php echo absint( $index ); ?>">
			<?php if ( ! empty( $additional_autoaction['auto_action_url'] ) ) :
				$btn_id = wp_unique_id( 'orderBTN_' );
				$bg_color = empty( $additional_autoaction['replay_order_color'] ) ? '#6BBA40' : $additional_autoaction['replay_order_color'];
				$text_color = webinarignition_get_text_color_from_bg_color( $bg_color );

				$hover_color = webinarignition_get_hover_color_from_bg_color( $bg_color );
				$text_hover_color = webinarignition_get_text_color_from_bg_color( $hover_color );
				?>
				<style>
					#<?php echo esc_html( $btn_id ); ?> {
						background-color: <?php echo esc_html( $bg_color ); ?>;
						color: <?php echo esc_html( $text_color ); ?>;
						white-space: normal;
					}
					#<?php echo esc_html( $btn_id ); ?>:hover {
						background-color: <?php echo esc_html( $hover_color ); ?>;
						color: <?php echo esc_html( $text_hover_color ); ?>;
					}
				</style>
				<a href="<?php webinarignition_display( $additional_autoaction['auto_action_url'], '#' ); ?>"
					id="<?php echo esc_html( $btn_id ); ?>"
					target="_blank"
					class="large radius button success addedArrow replayOrder wiButton wiButton-lg wiButton-block"
					style="border: 1px solid rgba(0,0,0,0.20);">
					<?php webinarignition_display( $additional_autoaction['auto_action_btn_copy'], __( 'Click Here To Grab Your Copy Now', 'webinar-ignition' ) ); ?>
				</a>
			<?php endif ?>
		</div>
	</div>
	<?php
}//end foreach

