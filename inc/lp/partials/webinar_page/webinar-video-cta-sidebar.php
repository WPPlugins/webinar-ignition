<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
/**
 * @var $webinar_data
 * @var $assets
 */

$webinarignition_modern_page = get_query_var( 'webinarignition_modern_page' );

$is_replay = false;

if ( $webinarignition_modern_page && 'replay_page' === $webinarignition_modern_page ) {
	$is_replay = true;
}

$webinar_type = 'live';

$is_cta_aside   = false;
$is_cta_overlay = false;
$is_cta_timed   = false;

$webinar_cta_by_position = WebinarignitionManager::webinarignition_get_webinar_cta_by_position( $webinar_data );

if ( ! empty( $webinar_cta_by_position ) ) {
	$webinar_type = 'evergreen';
	if ( ! empty( $webinar_cta_by_position['is_time'] ) ) {
		$is_cta_timed = true;
	}
	if ( ! empty( $webinar_cta_by_position['outer'] ) ) {
		$is_cta_aside = true;
	}
	if ( ! empty( $webinar_cta_by_position['overlay'] ) ) {
		$is_cta_overlay = true;
	}
}
?>
<div class="webinarVideo">
	<?php
	$is_preview = WebinarignitionManager::webinarignition_url_is_preview_page();
	if ( function_exists( 'wi_webinar_live_video_controls_blocked' ) ? wi_webinar_live_video_controls_blocked( $webinar_data, $is_preview ) : ( ! $is_preview && wp_validate_boolean( $webinar_data->webinar_live_overlay ) ) && ( ! isset( $webinar_data->webinar_live_video ) || ! strpos( $webinar_data->webinar_live_video, 'zoom' ) ) ) :
		?>
		<!-- disable video controls -->
		<div id="vidOvl" style="display:none;"></div>
	<?php endif ?>
	<div class="ctaArea">
		<?php
		if ( ! empty( $webinar_data->webinar_iframe_source ) ) :
			if ( ( has_shortcode( $webinar_data->webinar_iframe_source, 'video' ) ) ) :
				$GLOBALS['content_width'] = 1225;
endif;
		endif;
		?>

		<?php
		if ( ! empty( $webinar_data->webinar_live_video ) ) :
			if ( ( has_shortcode( $webinar_data->webinar_live_video, 'video' ) ) ) :
				$GLOBALS['content_width'] = 1225;
endif;
		endif;
		?>

		<?php
		// YouTube as evergreen video source: same branch as webinar-video-cta.php so the block
		// shortcode room renders the YouTube player instead of an empty #vidBox.
		// Toggle='iframe' is the host's own embed — never replaced by the WI player (keeps its
		// rel/si/start parameters).
		$wi_auto_yt_video_id = '';
		$wi_auto_yt_expected = false;
		if ( webinarignition_is_auto( $webinar_data ) && function_exists( 'wi_youtube_extract_video_id' ) ) {
			$wi_auto_yt_source_toggle = isset( $webinar_data->webinar_source_toggle ) ? (string) $webinar_data->webinar_source_toggle : 'default';
			$wi_auto_yt_candidate_url = '';
			if ( 'youtube' === $wi_auto_yt_source_toggle ) {
				// YouTube selected: even without a usable URL this must become a clean empty
				// state, never an empty black player.
				$wi_auto_yt_expected = true;
				if ( ! empty( $webinar_data->webinar_youtube_url ) ) {
					$wi_auto_yt_candidate_url = (string) $webinar_data->webinar_youtube_url;
				}
			} elseif ( 'default' === $wi_auto_yt_source_toggle && ! empty( $webinar_data->auto_video_url ) ) {
				$wi_auto_yt_candidate_url = (string) $webinar_data->auto_video_url;
			}
			if ( '' !== $wi_auto_yt_candidate_url ) {
				$wi_auto_yt_video_id = wi_youtube_extract_video_id( $wi_auto_yt_candidate_url );
			}
		}
		?>
		<div id="vidBox" class="<?php echo esc_attr( function_exists( 'wi_get_webinar_vidbox_css_classes' ) ? wi_get_webinar_vidbox_css_classes( $webinar_data ) : ( webinarignition_should_use_videojs( $webinar_data ) ? 'vidBoxjs' : '' ) ); ?>">
			<?php
			if ( webinarignition_is_auto( $webinar_data ) ) {
				?>
				<?php if ( '' !== $wi_auto_yt_video_id ) : ?>
					<?php require WEBINARIGNITION_PATH . 'inc/lp/partials/webinar_page/partials/webinar-auto-youtube-video-content.php'; ?>
				<?php elseif ( webinarignition_should_use_videojs( $webinar_data ) ) : ?>
					<div id="video-loading-block">
						<div id="video-loading-overlay" type="button" name="button"></div>
						<div id="video-loading-content-container">
							<img id="video-loading-spinner"
								src="<?php echo esc_url( WEBINARIGNITION_URL . 'images/ajax-loader.gif' ); ?>"/>
							<div id="video-loading-text">
								<?php echo $is_replay ? esc_html__( 'Starting replay', 'webinar-ignition' ) : esc_html__( 'Joining Webinar', 'webinar-ignition' ); ?>
							</div>
						</div>
					</div>

					<div id="no-autoplay-block" style="display: none;">
						<div id="mobile-overlay" type="button" name="button"></div>
						<img id="mobile-play-button" src="<?php echo esc_url( WEBINARIGNITION_URL . 'images/play-button.svg' ); ?>"
							alt=""/>
						<span id="mobile-play-button-text">
							<?php echo $is_replay ? esc_html__( 'Watch Replay', 'webinar-ignition' ) : esc_html__( 'Join Webinar', 'webinar-ignition' ); ?>
						</span>
					</div>

					<div id="muted-autoplay-block" style="display: none;">
						<div id="muted-overlay" type="button" name="button"></div>
						<div id="unmute-button">
							<img id="unmute-icon" src="<?php echo esc_url( WEBINARIGNITION_URL . 'images/unmute.png' ); ?>"
								alt=""/>
							<?php echo esc_html__( 'Click for sound', 'webinar-ignition' ); ?>

						</div>
					</div>
					<button type="button" id="wi-videojs-mute-toggle" class="wi-videojs-mute-toggle" style="display:none;" aria-pressed="false" aria-label="<?php echo esc_attr__( 'Mute webinar audio', 'webinar-ignition' ); ?>"></button>
					<div class="autoWebinarLoading"
						style="z-index: 888888; background-color: rgba(0, 0, 0, 0.8); width: 100%; position:absolute; display: none">

						<div class="autoWebinarLoadingCopy">
							<?php echo wi_fa3_icon( 'spinner', array( 'class' => 'icon-spin icon-large autoWebinarLoader' ) ); ?>
							<br/>
							<p>
								<b><?php webinarignition_display( $webinar_data->auto_video_load, __( 'Please Wait - The Webinar Is Loading...', 'webinar-ignition' ) ); ?></b>
							</p>
						</div>
					</div>

					<?php include WEBINARIGNITION_PATH . 'inc/lp/partials/auto-video.php'; ?>
					<?php
				else :

					$timeover = false;

					if ( isset( $_GET['lid'] ) ) {

						$lead_id = sanitize_text_field( wp_unslash( $_GET['lid'] ) );
						// Hash-gate: a numeric ?lid must not touch another lead's watch counters.
						if ( function_exists( 'wi_external_lid_lookup_is_denied' ) && wi_external_lid_lookup_is_denied( $lead_id ) ) {
							$lead_id = '';
						}

						if ( webinarignition_fs()->is__premium_only() ) {
							wp_enqueue_script( 'limit-iframe-video' );
							wp_localize_script(
								'limit-iframe-video',
								'lcv_php_var',
								array(
									'ajax_url' => admin_url( 'admin-ajax.php' ),
									'nonce'    => wp_create_nonce( 'limit-iframe-video' ),
									'lead_id'  => $lead_id,
								)
							);

							// Central one-watch-policy: reset the daily accumulator, then compare against the effective cap.
							if ( function_exists( 'wi_live_watch_lead_counter_reset_if_new_day' ) ) {
								wi_live_watch_lead_counter_reset_if_new_day( $lead_id );
							}
							$watch_time  = function_exists( 'wi_live_watch_get_used_seconds' ) ? wi_live_watch_get_used_seconds( $lead_id ) : (int) get_option( 'wi_lead_watch_time_' . $lead_id, 0 );
							$watch_limit = function_exists( 'wi_live_watch_limit_effective_seconds' ) ? (int) wi_live_watch_limit_effective_seconds() : 0;

							// $watch_limit === 0 means uncapped (Unlimited Plus / Plus VIP) — never force timeover here.
							if ( $watch_limit > 0 && $watch_time >= $watch_limit ) {
								$timeover = true;
							}
						}
					}//end if

					if ( ! $timeover ) {
						if ( $wi_auto_yt_expected && function_exists( 'wi_youtube_unplayable_source_html' ) ) {
							// YouTube selected but no playable id (playlist / invalid / empty URL): clean
							// empty state instead of an empty black player.
							echo wi_youtube_unplayable_source_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes.
						} else {
							echo do_shortcode( $webinar_data->webinar_iframe_source );
						}
					} else {
						if ( webinarignition_fs()->is__premium_only() ) {
							$watch_time_limit_string = function_exists( 'wi_live_watch_limit_display_string' ) ? wi_live_watch_limit_display_string() : '';
						?>
						<h3>
							<?php
							printf(
								/* translators: %s: Watch time limit */
								esc_html__( 'You have availed %s view time. Webinar is closed for you.', 'webinar-ignition' ),
								esc_html( $watch_time_limit_string )
							);
							?>
						</h3>
						<?php
						}

					}
				endif;
			} else {

				if ( isset( $_GET['lid'] ) ) {

					$lead_id = sanitize_text_field( $_GET['lid'] );
					if(webinarignition_fs()->is__premium_only()){

					wp_enqueue_script( 'limit-iframe-video' );
						wp_localize_script(
							'limit-iframe-video',
							'lcv_php_var',
							array(
								'ajax_url' => admin_url( 'admin-ajax.php' ),
								'nonce'    => wp_create_nonce( 'limit-iframe-video' ),
								'lead_id'  => $lead_id,
							)
						);
					}
				}

				if ( $is_replay ) {
					$wi_r_lid          = isset( $_GET['lid'] ) ? sanitize_key( (string) wp_unslash( $_GET['lid'] ) ) : '';
					$wi_r_quota_global = isset( $webinar_data ) && function_exists( 'wi_webinar_uses_100ms_video_integration' ) && wi_webinar_uses_100ms_video_integration( $webinar_data );
					if (
						'' !== $wi_r_lid
						&& function_exists( 'wi_live_watch_lead_should_hide_video_room' )
						&& wi_live_watch_lead_should_hide_video_room( $wi_r_lid, $wi_r_quota_global )
					) {
						$wi_teaser_lead_id      = $wi_r_lid;
						$wi_teaser_quota_global = $wi_r_quota_global;
						require WEBINARIGNITION_PATH . 'inc/lp/partials/webinar_page/partials/webinar-live-teaser-cooldown.php';
					} else {
						webinarignition_display( do_shortcode( $webinar_data->replay_video ), '<img class="wi-video-poster" src="' . $assets . '/images/videoplaceholder.png" />' );
					}
				} else {
                    require wi_premium_path('inc/lp/partials/webinar_page/partials/webinar-live-video-content.php');
				}
			}//end if
			?>
		</div>
		<div id="vidOvlSpc" style="width:100%; height: 100%;"></div>
	</div>
	<!--/.ctaArea-->
</div>
