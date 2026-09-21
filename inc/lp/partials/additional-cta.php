<?php
/**
 * @var $webinar_data
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$webinar_cta_by_position = WebinarignitionManager::webinarignition_get_webinar_cta_by_position( $webinar_data );

// "Always Show CTA" (auto_action != time) has no start time — the CTA is permanent, so it must
// render here too. get_webinar_cta_by_position() now returns the main action for it with a 0:00
// default. Timed CTAs keep their hidden wrapper (JS reveals them at their scheduled time).
$wi_cta_always_show = is_array( $webinar_cta_by_position ) && empty( $webinar_cta_by_position['is_time'] );
$wi_cta_wrapper_style = $wi_cta_always_show ? '' : 'display: none; left:100vw;';

if (
	empty( $webinar_cta_by_position )
	|| empty( $webinar_cta_by_position['outer'] )
) {
	$additional_autoactions = array();
} else {
	$additional_autoactions = $webinar_cta_by_position['outer'];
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
	<div id="wi-cta-<?php echo absint( $index ); ?>-tab" class="timedUnderArea wi-cta-tab" style="<?php echo esc_attr( $wi_cta_wrapper_style ); ?>">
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
				$fallback_content = $cta_content;
				if ( function_exists( 'webinarignition_cta_replace_placeholders' ) ) {
					$wi_cta_lead = isset( $lead ) ? $lead : null;
					$fallback_content = webinarignition_cta_replace_placeholders( $fallback_content, $webinar_data, $wi_cta_lead, array(), true );
				}
				if ( function_exists( 'webinarignition_cta_native_iframe_fallback_html' ) ) {
					echo webinarignition_cta_native_iframe_fallback_html( $fallback_content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes.
				}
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

