<?php
/**
 * HCR YT video partial.
 * Emits a clean data-* container; all YouTube IFrame API logic is in HcrVideoYt JS module.
 *
 * @var object $webinar_data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$yt_url   = ! empty( $webinar_data->webinar_youtube_url ) ? (string) $webinar_data->webinar_youtube_url : '';
$video_id = '';
if ( $yt_url ) {
	if ( strpos( $yt_url, 'v=' ) !== false ) {
		parse_str( wp_parse_url( $yt_url, PHP_URL_QUERY ), $q );
		$video_id = isset( $q['v'] ) ? $q['v'] : '';
	} elseif ( strpos( $yt_url, 'youtu.be/' ) !== false ) {
		$video_id = basename( wp_parse_url( $yt_url, PHP_URL_PATH ) );
	} elseif ( strpos( $yt_url, 'youtube.com/embed/' ) !== false ) {
		$video_id = basename( rtrim( wp_parse_url( $yt_url, PHP_URL_PATH ), '/' ) );
	}
	// YouTube IDs are case-sensitive for the IFrame API; do not use sanitize_key() (lowercases).
	$video_id = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $video_id );
}
// Hard-reload hint for JS resume logic.
$wi_hcr_cc = isset( $_SERVER['HTTP_CACHE_CONTROL'] ) ? strtolower( $_SERVER['HTTP_CACHE_CONTROL'] ) : '';
$wi_hcr_pragma = isset( $_SERVER['HTTP_PRAGMA'] ) ? strtolower( $_SERVER['HTTP_PRAGMA'] ) : '';
$wi_hcr_hard_reload = ( strpos( $wi_hcr_cc, 'no-cache' ) !== false ) || ( strpos( $wi_hcr_pragma, 'no-cache' ) !== false ) ? '1' : '0';
$wi_hcr_resume = ( ! isset( $webinar_data->webinar_youtube_resume_on_reload ) || 'no' !== $webinar_data->webinar_youtube_resume_on_reload ) ? '1' : '0';
$wi_hcr_webinar_id = isset( $webinar_data->id ) ? (int) $webinar_data->id : 0;
?>
<div class="wi-hcr__yt-container" id="vidBox"
     data-wi-hcr-video="yt"
     data-video-id="<?php echo esc_attr( $video_id ); ?>"
     data-gdpr="1"
     data-wi-resume-on-reload="<?php echo esc_attr( $wi_hcr_resume ); ?>"
     data-wi-hard-reload="<?php echo esc_attr( $wi_hcr_hard_reload ); ?>"
     data-wi-webinar-id="<?php echo esc_attr( (string) $wi_hcr_webinar_id ); ?>">
	<div class="wi-hcr__yt-skeleton" data-wi-hcr-yt-skeleton="1" aria-hidden="true">
		<span class="wi-hcr__yt-skeleton-spinner"></span>
	</div>
	<div class="wi-hcr__yt-player-slot" id="wi-hcr-yt-player" data-wi-hcr-yt-slot="1" style="display:none;"></div>
	<div class="wi-hcr__yt-mute-layer" data-wi-hcr-yt-mute="1" style="display:none;">
		<button type="button" class="mute-unmute-btn button addedArrow wiButton wiButton-block wiButton-lg wi-fse-primary-cta wp-block-button__link wi-hcr__yt-audio-btn" data-wi-hcr-yt-audio-btn="1" style="display:none;">
			<span class="mute-icon"><?php esc_html_e( 'Audio On', 'webinar-ignition' ); ?></span>
		</button>
	</div>
</div>
