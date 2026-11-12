<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @var $webinar_data
 * @var $assets
 * @var $statusCheck
 */

if ( function_exists( 'wi_apply_effective_global_streaming_profile' ) && isset( $webinar_data ) && is_object( $webinar_data ) ) {
	wi_apply_effective_global_streaming_profile( $webinar_data );
}

if ( function_exists( 'wi_webinar_100ms_blocked_by_license' ) && isset( $webinar_data ) && wi_webinar_100ms_blocked_by_license( $webinar_data ) ) {
	if ( function_exists( 'wi_render_100ms_license_blocked_live_message' ) ) {
		wi_render_100ms_license_blocked_live_message( $webinar_data );
	}
	return;
}

$wi_teaser_lid = isset( $_GET['lid'] ) ? sanitize_key( (string) wp_unslash( $_GET['lid'] ) ) : '';
$wi_teaser_global = isset( $webinar_data ) && function_exists( 'wi_webinar_uses_100ms_video_integration' ) && wi_webinar_uses_100ms_video_integration( $webinar_data );
if (
	'' !== $wi_teaser_lid
	&& function_exists( 'wi_live_watch_lead_should_hide_video_room' )
	&& wi_live_watch_lead_should_hide_video_room( $wi_teaser_lid, $wi_teaser_global )
) {
	$wi_teaser_lead_id      = $wi_teaser_lid;
	$wi_teaser_quota_global = $wi_teaser_global;
	require WEBINARIGNITION_PATH . 'inc/lp/partials/webinar_page/partials/webinar-live-teaser-cooldown.php';
	return;
}

$hundered_ms_management_token = function_exists( 'wi_get_100ms_streaming_config' )
	? ( wi_get_100ms_streaming_config( $webinar_data )['management_token'] ?? '' )
	: (string) get_option( 'hundered_ms_management_token', '' );
$hundered_ms_template_subdomain = function_exists( 'wi_get_100ms_effective_subdomain' )
	? wi_get_100ms_effective_subdomain( $webinar_data )
	: ( ! empty( $webinar_data->hundered_ms_template_subdomain ) ? esc_html( $webinar_data->hundered_ms_template_subdomain ) : '' );
if ( function_exists( 'wi_100ms_apply_global_room_switcher_defaults' ) ) {
	wi_100ms_apply_global_room_switcher_defaults( $webinar_data );
}
if ( function_exists( 'wi_100ms_hydrate_join_data_for_live' ) ) {
	wi_100ms_hydrate_join_data_for_live( $webinar_data, is_user_logged_in() && current_user_can( 'edit_posts' ) );
}
if ( function_exists( 'wi_100ms_try_create_room_for_editor_preview' ) ) {
	wi_100ms_try_create_room_for_editor_preview( $webinar_data );
	$hundered_ms_template_subdomain = function_exists( 'wi_get_100ms_effective_subdomain' )
		? wi_get_100ms_effective_subdomain( $webinar_data )
		: ( ! empty( $webinar_data->hundered_ms_template_subdomain ) ? esc_html( $webinar_data->hundered_ms_template_subdomain ) : '' );
}
if ( webinarignition_fs()->is__premium_only() ) {

	if ( function_exists( 'wi_webinar_uses_100ms_video_integration' ) && wi_webinar_uses_100ms_video_integration( $webinar_data ) ) {
		if ( function_exists( 'wi_100ms_live_join_ready' ) && ! wi_100ms_live_join_ready( $webinar_data ) ) {
			if ( function_exists( 'wi_render_100ms_room_not_ready_live_message' ) ) {
				wi_render_100ms_room_not_ready_live_message( $webinar_data );
			}
			return;
		}
		$room_id = ! empty( $webinar_data->hunderedms_template_room_id ) ? esc_html( $webinar_data->hunderedms_template_room_id ) : '';
		require WEBINARIGNITION_PATH . 'inc/lp/partials/webinar_page/partials/webinar-live-video-content-hunderedms.php';
		return;
	} 
	if ( function_exists( 'wi_webinar_uses_daily_video_integration' ) && wi_webinar_uses_daily_video_integration( $webinar_data ) ) {
		require WEBINARIGNITION_PATH . 'inc/lp/partials/webinar_page/partials/webinar-live-video-content-daily.php';
		return;
	}
	// Daily is selected on this webinar but the licence does not include the live player: say so
	// honestly. Without this the code fell through to the embed branch and the participant saw an
	// empty video area instead of a message (found in review 17.09.2026).
	if ( isset( $webinar_data->video_integration )
		&& 'daily_integration' === (string) $webinar_data->video_integration
		&& function_exists( 'wi_license_includes_daily_live_player' )
		&& ! wi_license_includes_daily_live_player()
		&& function_exists( 'wi_daily_render_license_blocked' ) ) {
		wi_daily_render_license_blocked( $webinar_data );
		return;
	}
    if (isset($webinar_data->webinar_video_type_toggle) && $webinar_data->webinar_video_type_toggle === 'youtube') {
        $youtube_url = $webinar_data->webinar_youtube_url;
        if ( function_exists( 'wi_youtube_streams_default_url' ) ) {
            $wi_yt_stream_default = wi_youtube_streams_default_url( $webinar_data );
            if ( '' !== $wi_yt_stream_default ) {
                $youtube_url = $wi_yt_stream_default;
            }
        }
        $embed_url = '';
        $gdpr_enabled = true; // Always use youtube-nocookie.com (privacy-enhanced, Firefox-compatible)
        
        // Convert YouTube URL to embed format
        if (strpos($youtube_url, 'youtube.com/watch?v=') !== false) {
            $video_id = substr($youtube_url, strpos($youtube_url, 'v=') + 2);
            $video_id = explode('&', $video_id)[0]; // Remove any additional parameters
            $domain = $gdpr_enabled ? 'www.youtube-nocookie.com' : 'www.youtube.com';
            $embed_url = 'https://' . $domain . '/embed/' . $video_id;
        } elseif (strpos($youtube_url, 'youtu.be/') !== false) {
            $video_id = substr($youtube_url, strpos($youtube_url, 'youtu.be/') + 9);
            $video_id = explode('?', $video_id)[0]; // Remove any additional parameters
            $domain = $gdpr_enabled ? 'www.youtube-nocookie.com' : 'www.youtube.com';
            $embed_url = 'https://' . $domain . '/embed/' . $video_id;
        } elseif (strpos($youtube_url, 'youtube.com/embed/') !== false) {
            // Already in embed format, check if we need to replace domain for GDPR
            if ($gdpr_enabled && strpos($youtube_url, 'youtube-nocookie.com') === false) {
                $embed_url = str_replace('www.youtube.com', 'www.youtube-nocookie.com', $youtube_url);
            } else {
                $embed_url = $youtube_url;
            }
        }
        
        if ($embed_url) {
            $unique_id = 'youtube-player-' . uniqid();
            $gdpr_enabled_str = $gdpr_enabled ? 'true' : 'false';
            // Hard-reload hint: browsers send Cache-Control: no-cache on Ctrl/Cmd+Shift+R.
            // Behind a page cache this header may not reach PHP; the JS fallback covers that case.
            $wi_cc = isset( $_SERVER['HTTP_CACHE_CONTROL'] ) ? strtolower( $_SERVER['HTTP_CACHE_CONTROL'] ) : '';
            $wi_pragma = isset( $_SERVER['HTTP_PRAGMA'] ) ? strtolower( $_SERVER['HTTP_PRAGMA'] ) : '';
            $wi_is_hard_reload = ( strpos( $wi_cc, 'no-cache' ) !== false ) || ( strpos( $wi_pragma, 'no-cache' ) !== false ) ? '1' : '0';
            $wi_resume_on_reload = ( ! isset( $webinar_data->webinar_youtube_resume_on_reload ) || 'no' !== $webinar_data->webinar_youtube_resume_on_reload ) ? '1' : '0';
            $wi_webinar_id_attr = isset( $webinar_data->id ) ? (int) $webinar_data->id : 0;
            $wi_yt_controls_blocked = function_exists( 'wi_webinar_live_video_controls_blocked' ) && wi_webinar_live_video_controls_blocked( $webinar_data );
            
            $webinar_data->webinar_live_video = '
                <div class="youtube-video-container" data-video-id="' . esc_attr($video_id) . '" data-gdpr-enabled="' . $gdpr_enabled_str . '" data-wi-resume-on-reload="' . $wi_resume_on_reload . '" data-wi-hard-reload="' . $wi_is_hard_reload . '" data-wi-webinar-id="' . $wi_webinar_id_attr . '" data-wi-video-controls-blocked="' . ( $wi_yt_controls_blocked ? '1' : '0' ) . '" style="position: relative; width: 100%; height: 100%; overflow: hidden;">
                    <div id="' . $unique_id . '" class="wi-youtube-player-slot" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; z-index: 0;"></div>
                    ' . ( $wi_yt_controls_blocked ? '<div class="youtube-interaction-blocker" aria-hidden="true" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; z-index: 1; background: rgba(0,0,0,0.3); cursor: default; pointer-events: auto;"></div>' : '' ) . '
                    <div class="youtube-mute-controls" data-wi-youtube-player-id="' . esc_attr($unique_id) . '" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; z-index: 2; display: flex; align-items: center; justify-content: center; pointer-events: none;">
                        <div class="loading-indicator" style="display: none; color: white; font-size: 18px; margin-bottom: 20px; pointer-events: none;">Loading...</div>
                        <button type="button" class="mute-unmute-btn button addedArrow wiButton wiButton-block wiButton-lg wi-fse-primary-cta wp-block-button__link" id="btn-' . $unique_id . '" style="display: none; pointer-events: auto;">
                            <span class="mute-icon">' . esc_html__( 'Click for sound', 'webinar-ignition' ) . '</span>
                        </button>
                        <button type="button" class="unmute-btn wi-youtube-mute-fab" id="unmute-btn-' . $unique_id . '" style="display: none; pointer-events: auto;">
                            <span class="unmute-icon"><img src="' . esc_url($assets . 'images/mute.svg') . '" alt="" /></span>
                        </button>
                    </div>
                </div>
            ';

            // #A1214 P118: swap the live YouTube player between rooms when >= 2 streams are configured.
            if ( function_exists( 'wi_youtube_streams_inject_live_switcher' ) ) {
                $webinar_data->webinar_live_video = wi_youtube_streams_inject_live_switcher( $webinar_data, $webinar_data->webinar_live_video );
            }
        }
    }
    // YouTube mode must not be overridden by leftover embed language streams.
    $wi_is_youtube_mode = isset( $webinar_data->webinar_video_type_toggle ) && 'youtube' === (string) $webinar_data->webinar_video_type_toggle;
    $wi_embed_lang_html = ( ! $wi_is_youtube_mode && function_exists( 'wi_get_embed_language_live_video_html' ) )
        ? wi_get_embed_language_live_video_html( $webinar_data )
        : '';
    if ( '' !== $wi_embed_lang_html ) {
        webinarignition_display(
            $wi_embed_lang_html,
            '<img class="img-fluid wi-video-poster" style="width: 85%;max-width: 100%;height: auto;" src="' . $assets . '/images/videoplaceholder.png" />'
        );
    } else {
        webinarignition_display(
            do_shortcode( $webinar_data->webinar_live_video ),
            '<img class="img-fluid wi-video-poster" style="width: 85%;max-width: 100%;height: auto;" src="' . $assets . '/images/videoplaceholder.png" />'
        );
    }
 
}else {
    if (isset($webinar_data->webinar_video_type_toggle) && $webinar_data->webinar_video_type_toggle === 'youtube') {
        $youtube_url = $webinar_data->webinar_youtube_url;
        if ( function_exists( 'wi_youtube_streams_default_url' ) ) {
            $wi_yt_stream_default = wi_youtube_streams_default_url( $webinar_data );
            if ( '' !== $wi_yt_stream_default ) {
                $youtube_url = $wi_yt_stream_default;
            }
        }
        $embed_url = '';
        $gdpr_enabled = true; // Always use youtube-nocookie.com (privacy-enhanced, Firefox-compatible)
        
        // Convert YouTube URL to embed format
        if (strpos($youtube_url, 'youtube.com/watch?v=') !== false) {
            $video_id = substr($youtube_url, strpos($youtube_url, 'v=') + 2);
            $video_id = explode('&', $video_id)[0]; // Remove any additional parameters
            $domain = $gdpr_enabled ? 'www.youtube-nocookie.com' : 'www.youtube.com';
            $embed_url = 'https://' . $domain . '/embed/' . $video_id;
        } elseif (strpos($youtube_url, 'youtu.be/') !== false) {
            $video_id = substr($youtube_url, strpos($youtube_url, 'youtu.be/') + 9);
            $video_id = explode('?', $video_id)[0]; // Remove any additional parameters
            $domain = $gdpr_enabled ? 'www.youtube-nocookie.com' : 'www.youtube.com';
            $embed_url = 'https://' . $domain . '/embed/' . $video_id;
        } elseif (strpos($youtube_url, 'youtube.com/embed/') !== false) {
            // Already in embed format, check if we need to replace domain for GDPR
            if ($gdpr_enabled && strpos($youtube_url, 'youtube-nocookie.com') === false) {
                $embed_url = str_replace('www.youtube.com', 'www.youtube-nocookie.com', $youtube_url);
            } else {
                $embed_url = $youtube_url;
            }
        }
        
        if ($embed_url) {
            $unique_id = 'youtube-player-' . uniqid();
            $gdpr_enabled_str = $gdpr_enabled ? 'true' : 'false';
            // Hard-reload hint: browsers send Cache-Control: no-cache on Ctrl/Cmd+Shift+R.
            // Behind a page cache this header may not reach PHP; the JS fallback covers that case.
            $wi_cc = isset( $_SERVER['HTTP_CACHE_CONTROL'] ) ? strtolower( $_SERVER['HTTP_CACHE_CONTROL'] ) : '';
            $wi_pragma = isset( $_SERVER['HTTP_PRAGMA'] ) ? strtolower( $_SERVER['HTTP_PRAGMA'] ) : '';
            $wi_is_hard_reload = ( strpos( $wi_cc, 'no-cache' ) !== false ) || ( strpos( $wi_pragma, 'no-cache' ) !== false ) ? '1' : '0';
            $wi_resume_on_reload = ( ! isset( $webinar_data->webinar_youtube_resume_on_reload ) || 'no' !== $webinar_data->webinar_youtube_resume_on_reload ) ? '1' : '0';
            $wi_webinar_id_attr = isset( $webinar_data->id ) ? (int) $webinar_data->id : 0;
            $wi_yt_controls_blocked = function_exists( 'wi_webinar_live_video_controls_blocked' ) && wi_webinar_live_video_controls_blocked( $webinar_data );
            
            $webinar_data->webinar_live_video = '
                <div class="youtube-video-container" data-video-id="' . esc_attr($video_id) . '" data-gdpr-enabled="' . $gdpr_enabled_str . '" data-wi-resume-on-reload="' . $wi_resume_on_reload . '" data-wi-hard-reload="' . $wi_is_hard_reload . '" data-wi-webinar-id="' . $wi_webinar_id_attr . '" data-wi-video-controls-blocked="' . ( $wi_yt_controls_blocked ? '1' : '0' ) . '" style="position: relative; width: 100%; height: 100%; overflow: hidden;">
                    <div id="' . $unique_id . '" class="wi-youtube-player-slot" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; z-index: 0;"></div>
                    ' . ( $wi_yt_controls_blocked ? '<div class="youtube-interaction-blocker" aria-hidden="true" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; z-index: 1; background: rgba(0,0,0,0.3); cursor: default; pointer-events: auto;"></div>' : '' ) . '
                    <div class="youtube-mute-controls" data-wi-youtube-player-id="' . esc_attr($unique_id) . '" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; z-index: 2; display: flex; align-items: center; justify-content: center; pointer-events: none;">
                        <div class="loading-indicator" style="display: none; color: white; font-size: 18px; margin-bottom: 20px; pointer-events: none;">Loading...</div>
                        <button type="button" class="mute-unmute-btn button addedArrow wiButton wiButton-block wiButton-lg wi-fse-primary-cta wp-block-button__link" id="btn-' . $unique_id . '" style="display: none; pointer-events: auto;">
                            <span class="mute-icon">' . esc_html__( 'Click for sound', 'webinar-ignition' ) . '</span>
                        </button>
                        <button type="button" class="unmute-btn wi-youtube-mute-fab" id="unmute-btn-' . $unique_id . '" style="display: none; pointer-events: auto;">
                            <span class="unmute-icon"><img src="' . esc_url($assets . 'images/mute.svg') . '" alt="" /></span>
                        </button>
                    </div>
                </div>
            ';

            // #A1214 P118: swap the live YouTube player between rooms when >= 2 streams are configured.
            if ( function_exists( 'wi_youtube_streams_inject_live_switcher' ) ) {
                $webinar_data->webinar_live_video = wi_youtube_streams_inject_live_switcher( $webinar_data, $webinar_data->webinar_live_video );
            }
        }
    }
    // YouTube mode must not be overridden by leftover embed language streams.
    $wi_is_youtube_mode = isset( $webinar_data->webinar_video_type_toggle ) && 'youtube' === (string) $webinar_data->webinar_video_type_toggle;
    $wi_embed_lang_html = ( ! $wi_is_youtube_mode && function_exists( 'wi_get_embed_language_live_video_html' ) )
        ? wi_get_embed_language_live_video_html( $webinar_data )
        : '';
    if ( '' !== $wi_embed_lang_html ) {
        webinarignition_display(
            $wi_embed_lang_html,
            '<img class="img-fluid wi-video-poster" style="width: 85%;max-width: 100%;height: auto;" src="' . $assets . '/images/videoplaceholder.png" />'
        );
    } else {
        webinarignition_display(
            do_shortcode( $webinar_data->webinar_live_video ),
            '<img class="img-fluid wi-video-poster" style="width: 85%;max-width: 100%;height: auto;" src="' . $assets . '/images/videoplaceholder.png" />'
        );
    }


}
?>
