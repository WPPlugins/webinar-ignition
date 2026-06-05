<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * YouTube-only live video fields (Integration → YouTube tab).
 *
 * @var $input_get
 * @var $webinar_data
 */
webinarignition_display_field(
	$input_get['id'],
	$webinar_data->webinar_youtube_url,
	esc_html__( 'YouTube URL', 'webinar-ignition' ),
	'webinar_youtube_url',
	esc_html__( 'Enter the full YouTube video URL (e.g., https://www.youtube.com/watch?v=VIDEO_ID)', 'webinar-ignition' ),
	esc_html__( 'https://www.youtube.com/watch?v=...', 'webinar-ignition' )
);

webinarignition_display_option(
	$input_get['id'],
	$webinar_data->webinar_youtube_gdpr,
	esc_html__( 'YouTube GDPR', 'webinar-ignition' ),
	'webinar_youtube_gdpr',
	esc_html__( 'Enable GDPR-compliant YouTube player', 'webinar-ignition' ),
	esc_html__( 'Yes', 'webinar-ignition' ) . ' [yes], ' . esc_html__( 'No', 'webinar-ignition' ) . ' [no]'
);

$wi_yt_resume_value = isset( $webinar_data->webinar_youtube_resume_on_reload )
	&& 'no' === $webinar_data->webinar_youtube_resume_on_reload ? 'no' : 'yes';
webinarignition_display_option(
	$input_get['id'],
	$wi_yt_resume_value,
	esc_html__( 'Resume on Tab Reload', 'webinar-ignition' ),
	'webinar_youtube_resume_on_reload',
	esc_html__( 'When enabled, reloading the tab (F5) continues the video from where the viewer left off. A hard reload (Ctrl/Cmd+Shift+R) or opening a fresh tab always restarts from the beginning.', 'webinar-ignition' ),
	esc_html__( 'Yes', 'webinar-ignition' ) . ' [yes], ' . esc_html__( 'No', 'webinar-ignition' ) . ' [no]'
);
?>
<div id="wi-youtube-video-controls-panel" class="wi-integration-video-controls-panel" data-wi-video-controls-panel="youtube">
<?php
$wi_yt_video_controls_value = isset( $webinar_data->webinar_live_overlay ) && '' !== (string) $webinar_data->webinar_live_overlay
	? (string) $webinar_data->webinar_live_overlay
	: '1';
webinarignition_display_option(
	$input_get['id'],
	$wi_yt_video_controls_value,
	esc_html__( 'Video Controls', 'webinar-ignition' ),
	'webinar_live_overlay',
	esc_html__( "Embedded iframe videos default to enabled controls. YouTube uses the WebinarIgnition mute/unmute play overlay, so controls default to disabled when YouTube is selected. NB: This feature won't work with Zoom since users may need to sign in.", 'webinar-ignition' ),
	esc_html__( 'enabled', 'webinar-ignition' ) . ' [0], ' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [1]'
);
?>
</div>

