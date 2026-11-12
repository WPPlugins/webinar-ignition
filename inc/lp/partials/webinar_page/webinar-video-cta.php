<?php 

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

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

if(webinarignition_fs()->is__premium_only()){
	$statusCheck = WebinarignitionLicense::webinarignition_get_license_level(); // Added premium check
	$site_url = get_site_url(); 
	$statusCheck = new stdClass();

	$statusCheck->switch = 'free';
	$statusCheck->slug = 'free';
	$statusCheck->licensor = '';
	$statusCheck->is_free = 1;
	$statusCheck->is_dev = '';
	$statusCheck->is_registered = '';
	$statusCheck->title = 'Free';
	$statusCheck->member_area = '';
	$statusCheck->is_pending_activation = 1;
	$statusCheck->upgrade_url = WEBINARIGNITION_UPGRADE_LINK;
	$statusCheck->trial_url = WEBINARIGNITION_UPGRADE_LINK;
	$statusCheck->reconnect_url = $site_url.'/wp-admin/admin.php?nonce=fc5eb326b0&fs_action=webinar-ignition_reconnect&page=webinarignition-dashboard';
	$statusCheck->account_url = $site_url.'/wp-admin/admin.php?page=webinarignition-dashboard-account';
	$statusCheck->name = '';
	$statusCheck = WebinarignitionLicense::webinarignition_get_license_level(); //initialed the license checks

}
else{
	$site_url = get_site_url(); 
	$statusCheck = new stdClass();

	$statusCheck->switch = 'free';
	$statusCheck->slug = 'free';
	$statusCheck->licensor = '';
	$statusCheck->is_free = 1;
	$statusCheck->is_dev = '';
	$statusCheck->is_registered = '';
	$statusCheck->title = 'Free';
	$statusCheck->member_area = '';
	$statusCheck->is_pending_activation = 1;
	$statusCheck->upgrade_url = WEBINARIGNITION_UPGRADE_LINK;
	$statusCheck->trial_url = WEBINARIGNITION_UPGRADE_LINK;
	$statusCheck->reconnect_url = $site_url.'/wp-admin/admin.php?nonce=fc5eb326b0&fs_action=webinar-ignition_reconnect&page=webinarignition-dashboard';
	$statusCheck->account_url = $site_url.'/wp-admin/admin.php?page=webinarignition-dashboard-account';
	$statusCheck->name = '';
}
$is_preview = WebinarignitionManager::webinarignition_url_is_preview_page();
$wi_cvc_class = 'webinarVideoCtaCombined';
$wi_cvc_embedded = function_exists( 'wi_webinar_uses_embedded_live_vidbox' ) && wi_webinar_uses_embedded_live_vidbox( $webinar_data );
if ( ! $wi_cvc_embedded && function_exists( 'wi_webinar_uses_100ms_video_integration' ) && wi_webinar_uses_100ms_video_integration( $webinar_data ) ) {
	$wi_cvc_class .= ' wi-100ms-layout';
}
if ( ! $wi_cvc_embedded && function_exists( 'wi_webinar_uses_daily_video_integration' ) && wi_webinar_uses_daily_video_integration( $webinar_data ) ) {
	// Same shared native-room marker as 100ms: the frontend layout keys on it (see partial).
	$wi_cvc_class .= ' wi-100ms-layout';
}
if ( function_exists( 'wi_webinar_live_video_controls_blocked' ) && ! wi_webinar_live_video_controls_blocked( $webinar_data, $is_preview ) ) {
	$wi_cvc_class .= ' wi-live-video-controls-enabled';
}
?>

<div class="<?php echo esc_attr( $wi_cvc_class ); ?>">
	<div class="webinarVideo wi_position_relative">
		<?php
		if (
			webinarignition_fs()->is__premium_only()
			&& function_exists( 'wi_live_admin_countdown_partial_enabled' )
			&& wi_live_admin_countdown_partial_enabled()
			&& function_exists( 'wi_webinar_uses_100ms_video_integration' )
			&& wi_webinar_uses_100ms_video_integration( $webinar_data )
		) {
			require wi_premium_path('inc/lp/partials/timeout_page/timeout-countdown-five-minutes.php');
		}

		$wi_live_controls_blocked = function_exists( 'wi_webinar_live_video_controls_blocked' )
			? wi_webinar_live_video_controls_blocked( $webinar_data, $is_preview )
			: ( ! $is_preview && wp_validate_boolean( $webinar_data->webinar_live_overlay ) );
		if ( $wi_live_controls_blocked && ( ! isset( $webinar_data->webinar_live_video ) || ! strpos( $webinar_data->webinar_live_video, 'zoom' ) ) ) :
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
			// YouTube as evergreen video source: the modern room must render the same responsive
			// live-style YouTube player the classic template uses (P121). Without this branch a
			// YouTube source left #vidBox empty (black room) because webinarignition_should_use_videojs()
			// is false for 'youtube' and webinar_iframe_source stays empty.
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
			<div id="vidBox" class="<?php echo esc_attr( function_exists( 'wi_get_webinar_vidbox_css_classes' ) ? wi_get_webinar_vidbox_css_classes( $webinar_data ) : '' ); ?>">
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
					<?php else : ?>
						<?php
						if ( $wi_auto_yt_expected && function_exists( 'wi_youtube_unplayable_source_html' ) ) {
							// YouTube selected but no playable id (playlist / invalid / empty URL): clean
							// empty state instead of an empty black player.
							echo wi_youtube_unplayable_source_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes.
						} else {
							echo do_shortcode( $webinar_data->webinar_iframe_source );
						}
						?>
					<?php endif ?>

					<?php
				} else {
					if ( isset( $_GET['lid'] ) ) {
						$lead_id = sanitize_text_field( $_GET['lid'] );
						// Hash-gate: a numeric ?lid must not touch another lead's watch counters.
						if ( function_exists( 'wi_external_lid_lookup_is_denied' ) && wi_external_lid_lookup_is_denied( $lead_id ) ) {
							$lead_id = '';
						}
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

	<?php
	$wi_has_overlay_cta = ! empty( $webinar_cta_by_position['overlay'] );
	if ( ! $is_replay ) {
		if ( 'live' === $webinar_type ) {
			webinarignition_get_webinar_video_under_cta( $webinar_data, true );
		}
		if ( $wi_has_overlay_cta || 'live' !== $webinar_type ) {
			webinarignition_get_webinar_video_under_overlay_cta( $webinar_data, true );
		}
	} elseif ( webinarignition_is_auto( $webinar_data ) ) {
		if ( 'live' === $webinar_type ) {
			webinarignition_get_webinar_video_under_cta( $webinar_data, true );
		}
		if ( $wi_has_overlay_cta || 'live' !== $webinar_type ) {
			webinarignition_get_webinar_video_under_overlay_cta( $webinar_data, true );
		}
	}
	?>
	<div class="wi-youtube-mute-top-layer" aria-hidden="true"></div>
</div>
