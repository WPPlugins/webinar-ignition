<?php
/**
 * HCR Renderer — builds the isolated room HTML.
 *
 * Called from the shortcode callback in WebinarignitionPowerupsShortcodes when the new room is active,
 * or directly from the Gutenberg block template.
 *
 * @package WebinarIgnition\HCR
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WI_HCR_Renderer' ) ) {

	class WI_HCR_Renderer {

		/**
		 * Render the complete HCR room HTML.
		 *
		 * @param  object $webinar_data The webinar campaign object.
		 * @param  bool   $display      Echo or return.
		 * @return string|void
		 */
		public static function render( $webinar_data, $display = false ) {
			if ( empty( $webinar_data ) ) {
				return $display ? '' : null;
			}

			$webinar_id   = isset( $webinar_data->id ) ? (int) $webinar_data->id : 0;
			$can_control  = WI_HCR_Router::$active
				? WI_HCR_Router::$can_control
				: ( current_user_can( 'manage_options' ) || current_user_can( 'edit_published_pages' ) );
			$video_mode   = WI_HCR_Router::$active
				? WI_HCR_Router::$video_mode
				: ( function_exists( 'wi_get_effective_video_integration_for_display' )
					? wi_get_effective_video_integration_for_display( $webinar_data )
					: ( isset( $webinar_data->video_integration ) ? (string) $webinar_data->video_integration : '' ) );

			$webinar_title = ! empty( $webinar_data->webinarURLName2 )
				? (string) $webinar_data->webinarURLName2
				: ( ! empty( $webinar_data->webinar_desc )
					? (string) $webinar_data->webinar_desc
					: __( 'Webinar', 'webinar-ignition' ) );
			$host_name     = ! empty( $webinar_data->webinar_host ) ? (string) $webinar_data->webinar_host : '';
			$hide_admin_bar = get_option( 'webinarignition_hide_top_admin_bar', 1 );

			// Button colour CSS custom property (replaces inline <style> tag).
			// Scope join colours to .wi-hcr (not :root): webinar-hcr.css sets the same vars on .wi-hcr and would override inherited :root values.
			$btn_bg        = self::resolve_btn_color( $webinar_data );
			$btn_text      = ( '' !== $btn_bg && function_exists( 'webinarignition_get_text_color_from_bg_color' ) )
				? webinarignition_get_text_color_from_bg_color( $btn_bg )
				: '#ffffff';
			$btn_css_vars  = '' !== $btn_bg
				? '.wi-hcr{--wi-hcr-join-bg:' . esc_attr( $btn_bg ) . ';--wi-hcr-join-color:' . esc_attr( $btn_text ) . ';}'
				: '';

			// Q&A / Chat tab visibility.
			$qa_stored         = get_option( 'webinarignition_live_qa_visible_' . $webinar_id, null );
			$qa_prerender_hidden = ( null !== $qa_stored && 0 === (int) $qa_stored );
			$qa_available      = function_exists( 'webinarignition_get_webinar_qa' )
				&& isset( $webinar_data->webinar_qa )
				&& 'hide' !== trim( (string) $webinar_data->webinar_qa );

			$is_100ms = function_exists( 'wi_webinar_uses_100ms_video_integration' ) && wi_webinar_uses_100ms_video_integration( $webinar_data );
			$ar_w      = 16;
			$ar_h      = 9;
			if ( ! $is_100ms && function_exists( 'wi_hcr_parse_youtube_video_id' ) && function_exists( 'wi_hcr_get_youtube_oembed_aspect' ) ) {
				$yt_url = ! empty( $webinar_data->webinar_youtube_url ) ? (string) $webinar_data->webinar_youtube_url : '';
				$yt_id  = wi_hcr_parse_youtube_video_id( $yt_url );
				if ( '' !== $yt_id ) {
					$ar = wi_hcr_get_youtube_oembed_aspect( $yt_id );
					$ar_w = isset( $ar['w'] ) ? (int) $ar['w'] : 16;
					$ar_h = isset( $ar['h'] ) ? (int) $ar['h'] : 9;
				}
			}
			$video_kind  = $is_100ms ? '100ms' : 'youtube';
			$video_class = 'wi-hcr__video wi-hcr__video--' . $video_kind;

			global $leadinfo;
			$leadinfo = null;
			$wi_hcr_lid = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : '';
			if ( '' !== $wi_hcr_lid && function_exists( 'wi_resolve_participant_lead' ) ) {
				$leadinfo = wi_resolve_participant_lead( $wi_hcr_lid, $webinar_data, true );
			}

			ob_start();
			if ( '' !== $btn_css_vars ) {
				echo '<style id="wi-hcr-btn-vars">' . $btn_css_vars . '</style>'; // phpcs:ignore
			}
			?>
			<div class="wi-hcr"
			     data-video-integration="<?php echo esc_attr( $video_mode ); ?>"
			     data-can-control="<?php echo esc_attr( $can_control ? '1' : '0' ); ?>"
			     data-webinar-id="<?php echo esc_attr( $webinar_id ); ?>"
			     data-webinar-switch="<?php echo esc_attr( isset( $webinar_data->webinar_switch ) ? (string) $webinar_data->webinar_switch : 'live' ); ?>"
			     data-admin-bar-hidden="<?php echo esc_attr( $hide_admin_bar ); ?>">

			    <?php // phpcs:ignore -- Header (PHP partial). ?>
				<?php require __DIR__ . '/partials/wi-hcr-shell.php'; ?>

				<div class="wi-hcr__body">
					<main class="wi-hcr__stage">
						<div class="<?php echo esc_attr( $video_class ); ?>"
						     data-wi-hcr-video-kind="<?php echo esc_attr( $video_kind ); ?>"
						     <?php if ( ! $is_100ms ) : ?>
						     data-wi-hcr-aspect-w="<?php echo esc_attr( (string) $ar_w ); ?>"
						     data-wi-hcr-aspect-h="<?php echo esc_attr( (string) $ar_h ); ?>"
						     style="<?php echo esc_attr( sprintf( '--wi-hcr-ar-w:%d;--wi-hcr-ar-h:%d;', $ar_w, $ar_h ) ); ?>"
						     <?php endif; ?>>
							<?php
							if ( function_exists( 'wi_webinar_100ms_blocked_by_license' ) && wi_webinar_100ms_blocked_by_license( $webinar_data ) ) {
								if ( function_exists( 'wi_render_100ms_license_blocked_live_message' ) ) {
									wi_render_100ms_license_blocked_live_message( $webinar_data );
								}
							} elseif ( function_exists( 'wi_webinar_uses_100ms_video_integration' ) && wi_webinar_uses_100ms_video_integration( $webinar_data ) ) {
								require __DIR__ . '/partials/wi-hcr-video-100ms.php';
							} else {
								require __DIR__ . '/partials/wi-hcr-video-yt.php';
							}
							?>
						</div>
						<div class="wi-hcr__overlay-cta-host" data-wi-hcr-overlay-host="1"></div>
					</main>

					<aside class="wi-hcr__sidebar<?php echo $qa_prerender_hidden ? ' wi-hcr__sidebar--qa-hidden' : ''; echo ! $qa_available ? ' wi-hcr__sidebar--empty' : ''; ?>"
				      id="webinarSidebar" data-wi-hcr-sidebar="1">
						<?php if ( $qa_available ) : ?>
						<?php require __DIR__ . '/partials/wi-hcr-sidebar.php'; ?>
						<?php endif; ?>
					</aside>
				</div>
			</div>
			<?php

			$html = ob_get_clean();
			if ( $display ) {
				echo $html; // phpcs:ignore
				return;
			}
			return $html;
		}

		private static function resolve_btn_color( $webinar_data ) {
			$modern = ! empty( $webinar_data->webinar_modern_background_color )
				? trim( (string) $webinar_data->webinar_modern_background_color ) : '';
			$live   = ! empty( $webinar_data->webinar_live_bgcolor )
				? trim( (string) $webinar_data->webinar_live_bgcolor ) : '';
			if ( '' !== $modern && '#ced4da' !== strtolower( $modern ) ) {
				return $modern;
			}
			return '' !== $live ? $live : '';
		}
	}
}
