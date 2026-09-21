<?php

/**
 * @var $webinar_data
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$webinar_cta_by_position = WebinarignitionManager::webinarignition_get_webinar_cta_by_position( $webinar_data );



// "Always Show CTA" (auto_action != time) has no start time — the CTA is permanent, so it must
// render here too. get_webinar_cta_by_position() returns the main action for it under 'overlay'
// when the campaign position is Overlay (timed CTAs keep the hidden off-canvas wrapper that JS
// reveals at their scheduled time).
$wi_cta_always_show = is_array( $webinar_cta_by_position ) && empty( $webinar_cta_by_position['is_time'] );
$wi_cta_wrapper_class = 'Test_Class_HOLA additional_autoaction_item timedUnderArea timedUnderAreaOverlay wi-cta-tab';
$wi_cta_wrapper_style = 'z-index:-1;';
if ( $wi_cta_always_show ) {
	// Permanent CTA: visible immediately, no timed slide-in from the off-canvas position.
	// The marker class tells the room JS/CSS to skip the timed-CTA hide pass (webinar-cta.js
	// hides every .timedUnderAreaOverlay on ready; an always-show CTA has no schedule event).
	$wi_cta_wrapper_class .= ' active wi-cta-always-show';
	$wi_cta_wrapper_style  = 'z-index:100; left:0; right:0;';
}

if (
	empty( $webinar_cta_by_position )
	|| empty( $webinar_cta_by_position['overlay'] )
) {
	$additional_autoactions = array();
} else {
	$additional_autoactions = $webinar_cta_by_position['overlay'];
}


foreach ( $additional_autoactions as $index => $additional_autoaction ) {

	$auto_action_title = __( 'Click here', 'webinar-ignition' );

	if ( ! empty( $additional_autoaction['auto_action_title'] ) ) {
		$auto_action_title = $additional_autoaction['auto_action_title'];
	} elseif ( isset( $additional_autoaction['auto_action_btn_copy'] ) ) {
		$auto_action_title = $additional_autoaction['auto_action_btn_copy'];
	}

	$max_width = isset( $additional_autoaction['auto_action_max_width'] ) ? $additional_autoaction['auto_action_max_width'] : 0;
	if ( ! empty( $max_width ) ) {
		if ( preg_match( '/^\d+$/', $max_width ) ) {
			// Append 'px' to $max_width if it's a pure number
			$max_width = "{$max_width}px; margin: 0 auto;";
		}
		$max_width = "width:{$max_width}; margin: 0 auto;";
	} else {
		$max_width = 'width:60%; margin: 0 auto;';
	}

	$align_class = '';
	$align_style = '';

	if ( ! empty( $additional_autoaction['cta_alignment'] ) ) {
		if ( 'Left' === $additional_autoaction['cta_alignment'] ) {
			$align_style = 'margin:0px !important;';
		} elseif ( 'Center' === $additional_autoaction['cta_alignment'] ) {
			$align_style = 'margin:0px auto;';
		} elseif ( 'Right' === $additional_autoaction['cta_alignment'] ) {
			$align_style = '';
			$align_class = 'right_cta_class';
		} else {
			$align_style = '';
			$align_class = '';
		}
	}

	$cta_transparency_single = absint(isset( $additional_autoaction['auto_action_transparency'] ) ? $additional_autoaction['auto_action_transparency'] : 0);
	if ( $cta_transparency_single > 100 ) {
		$cta_transparency_single = 100;
	}
	$cta_shadow_transparency = 100 - $cta_transparency_single;
	// Alpha, not a colour: the white CTA frame lives in CSS (webinar-modern.css), the campaign only
	// moves its alpha. 100 % transparency = 0 (fully see-through), 0 % = 1 (opaque white).
	$cta_frame_alpha  = $cta_shadow_transparency / 100;
	$alpha_style      = ( $cta_frame_alpha < 1 ) ? '--wi-cta-frame-alpha: ' . floatval( $cta_frame_alpha ) . ';' : '';
	?>
	<style>
		.timedUnderAreaOverlay {
			padding: 15px !important;
		}
		.timedUnderArea.timedUnderAreaOverlay, .additional_autoaction_item{
		}
		#wi-cta-<?php echo absint( $index ); ?>-tab{
			<?php echo esc_html( $alpha_style ); ?>
		}
	</style>
	<div id="wi-cta-<?php echo absint( $index ); ?>-tab" class="<?php echo esc_attr( $wi_cta_wrapper_class . ' ' . $align_class ); ?>" style="<?php echo esc_attr( $wi_cta_wrapper_style ); ?> <?php echo esc_attr( $max_width );?> <?php echo esc_attr( $align_style ); ?>">
		<div class="wig_overlayOrderBTNCopy hola" id="overlayOrderBTNCopy_<?php echo absint( $index ); ?>">
		<?php include WEBINARIGNITION_PATH . 'inc/lp/partials/wi-cta-iframe-loading.php'; ?>
			<?php
			// Advanced Iframe detection for evergreen overlay CTAs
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
 
		<div id="overlayOrderBTNArea_<?php echo absint( $index ); ?>">
			<?php
			if ( ! empty( $additional_autoaction['auto_action_url'] ) ) :
				$btn_id     = wp_unique_id( 'orderBTN_' );
				$bg_color   = empty( $additional_autoaction['replay_order_color'] ) ? '#6BBA40' : $additional_autoaction['replay_order_color'];
				$text_color = webinarignition_get_text_color_from_bg_color( $bg_color );

				$hover_color      = webinarignition_get_hover_color_from_bg_color( $bg_color );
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
				<a href="<?php webinarignition_display( $additional_autoaction['auto_action_url'], '#' ); ?>" id="<?php echo esc_attr( $btn_id ); ?>" target="_blank" class="large radius button success addedArrow replayOrder wiButton wiButton-lg wiButton-block wi-evergreen-btn" style="border: 1px solid rgba(0,0,0,0.20);">
					<?php webinarignition_display( $additional_autoaction['auto_action_btn_copy'], __( 'Click Here To Grab Your Copy Now', 'webinar-ignition' ) ); ?>
				</a>
			<?php endif ?>
		</div>
	</div>
	<?php
}//end foreach
