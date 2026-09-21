<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * P121: Evergreen (AUTO) YouTube video — same responsive live-style YouTube player
 * (autoplay, mute/unmute overlay, blocked controls) as webinar-live-video-content.php,
 * but the participant JS seeks to the simulated-live position instead of always
 * starting at 0 (see WebinarIgnitionYouTubePlayer.createPlayer() evergreen branch).
 *
 * @var $webinar_data
 * @var $assets
 * @var $wi_auto_yt_video_id
 */

$wi_auto_yt_gdpr_str    = 'true'; // Always use youtube-nocookie.com (privacy-enhanced, Firefox-compatible)
$wi_cc                  = isset( $_SERVER['HTTP_CACHE_CONTROL'] ) ? strtolower( $_SERVER['HTTP_CACHE_CONTROL'] ) : '';
$wi_pragma              = isset( $_SERVER['HTTP_PRAGMA'] ) ? strtolower( $_SERVER['HTTP_PRAGMA'] ) : '';
$wi_is_hard_reload      = ( strpos( $wi_cc, 'no-cache' ) !== false ) || ( strpos( $wi_pragma, 'no-cache' ) !== false ) ? '1' : '0';
$wi_resume_on_reload    = ( ! isset( $webinar_data->webinar_youtube_resume_on_reload ) || 'no' !== $webinar_data->webinar_youtube_resume_on_reload ) ? '1' : '0';
$wi_webinar_id_attr     = isset( $webinar_data->id ) ? (int) $webinar_data->id : 0;
$wi_yt_controls_blocked = function_exists( 'wi_webinar_live_video_controls_blocked' ) && wi_webinar_live_video_controls_blocked( $webinar_data );
$wi_auto_yt_unique_id   = 'youtube-player-' . uniqid();
?>
<div class="youtube-video-container" data-video-id="<?php echo esc_attr( $wi_auto_yt_video_id ); ?>" data-gdpr-enabled="<?php echo esc_attr( $wi_auto_yt_gdpr_str ); ?>" data-wi-resume-on-reload="<?php echo esc_attr( $wi_resume_on_reload ); ?>" data-wi-hard-reload="<?php echo esc_attr( $wi_is_hard_reload ); ?>" data-wi-webinar-id="<?php echo esc_attr( (string) $wi_webinar_id_attr ); ?>" data-wi-video-controls-blocked="<?php echo esc_attr( $wi_yt_controls_blocked ? '1' : '0' ); ?>" data-wi-evergreen="1" style="position: relative; width: 100%; height: 100%; overflow: hidden;">
	<div id="<?php echo esc_attr( $wi_auto_yt_unique_id ); ?>" class="wi-youtube-player-slot" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; z-index: 0;"></div>
	<?php if ( $wi_yt_controls_blocked ) : ?>
	<div class="youtube-interaction-blocker" aria-hidden="true" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; z-index: 1; background: rgba(0,0,0,0.3); cursor: default; pointer-events: auto;"></div>
	<?php endif; ?>
	<div class="youtube-mute-controls" data-wi-youtube-player-id="<?php echo esc_attr( $wi_auto_yt_unique_id ); ?>" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; z-index: 2; display: flex; align-items: center; justify-content: center; pointer-events: none;">
		<div class="loading-indicator" style="display: none; color: white; font-size: 18px; margin-bottom: 20px; pointer-events: none;"><?php esc_html_e( 'Loading...', 'webinar-ignition' ); ?></div>
		<button type="button" class="mute-unmute-btn button addedArrow wiButton wiButton-block wiButton-lg wi-fse-primary-cta wp-block-button__link" id="btn-<?php echo esc_attr( $wi_auto_yt_unique_id ); ?>" style="display: none; pointer-events: auto;">
			<span class="mute-icon"><?php esc_html_e( 'Click for sound', 'webinar-ignition' ); ?></span>
		</button>
		<button type="button" class="unmute-btn wi-youtube-mute-fab" id="unmute-btn-<?php echo esc_attr( $wi_auto_yt_unique_id ); ?>" style="display: none; pointer-events: auto;">
			<span class="unmute-icon"><img src="<?php echo esc_url( $assets . 'images/mute.svg' ); ?>" alt="" /></span>
		</button>
	</div>
</div>
