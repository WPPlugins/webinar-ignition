<?php
/**
 * @var $input_get
 * @var $webinar_data
 */
$wi_video_type_toggle = function_exists( 'wi_resolve_webinar_video_type_toggle_for_display' )
	? wi_resolve_webinar_video_type_toggle_for_display( $webinar_data )
	: ( isset( $webinar_data->webinar_video_type_toggle ) ? $webinar_data->webinar_video_type_toggle : 'iframe' );
$wi_video_controls_value = isset( $webinar_data->webinar_live_overlay ) && '' !== (string) $webinar_data->webinar_live_overlay
	? (string) $webinar_data->webinar_live_overlay
	: ( 'youtube' === $wi_video_type_toggle ? '1' : '0' );
webinarignition_display_option(
    $input_get['id'],
    $wi_video_type_toggle,
    esc_html__( 'Video Type', 'webinar-ignition' ),
    'webinar_video_type_toggle',
    esc_html__( 'Choose between YouTube URL or embedded iframe code for live video.', 'webinar-ignition' ),
    esc_html__( 'YouTube Link', 'webinar-ignition' ) . ' [youtube], ' . esc_html__( 'Embedded Code', 'webinar-ignition' ) . ' [iframe]'
);
?>

<div id="youtube-url-container" >
    <?php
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
</div>

<div id="iframe-embed-container">
    <?php
    webinarignition_display_textarea(
        $input_get['id'],
        $webinar_data->webinar_live_video,
        esc_html__( 'Live Video Embed Code', 'webinar-ignition' ),
        'webinar_live_video',
        esc_html__( 'This is the embed code for the live streaming for the webinar, can be Youtube, Vimeo, YouStream, etc...', 'webinar-ignition' ),
        esc_html__( 'Live video embed code...', 'webinar-ignition' )
    );
    ?>
</div>

<?php
webinarignition_display_option(
    $input_get['id'],
    $wi_video_controls_value,
    esc_html__( 'Video Controls', 'webinar-ignition' ),
    'webinar_live_overlay',
    esc_html__( "Embedded iframe videos default to enabled controls. YouTube uses the WebinarIgnition mute/unmute play overlay, so controls default to disabled when YouTube is selected. NB: This feature won't work with Zoom since users may need to sign in.", 'webinar-ignition' ),
    esc_html__( 'enabled', 'webinar-ignition' ) . ' [0], ' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [1]' );
webinarignition_display_color(
    $input_get['id'],
    $webinar_data->webinar_live_bgcolor,
    esc_html__( 'Live Video Background Color', 'webinar-ignition' ),
    'webinar_live_bgcolor',
    esc_html__( 'This is the color for the area around the video...', 'webinar-ignition' ),
    '#000000' );
webinarignition_display_info(
    esc_html__( 'Note: Live Embed Code', 'webinar-ignition' ),
    esc_html__( 'This is the embed code the live streaming service gives you, it is automatically resized to fit: 920px by 518px...', 'webinar-ignition' )
);
?>
<script>
jQuery(document).ready(function($) {
    function setVideoControlsDefault(value) {
        var input = $('#webinar_live_overlay');
        if (!input.length) {
            return;
        }
        input.val(value);
        $('.opts-grp-webinar_live_overlay').removeClass('optionSelectorSelected');
        $('.opts-grp-webinar_live_overlay .iconOpts').removeClass('icon-circle').addClass('icon-circle-blank');
        $('.opts-grp-webinar_live_overlay[data-value="' + value + '"]').addClass('optionSelectorSelected')
            .find('.iconOpts').removeClass('icon-circle-blank').addClass('icon-circle');
    }

    function toggleVideoFields(applyControlsDefault) {
        var videoType = $('#webinar_video_type_toggle').val() || $('input[name="webinar_video_type_toggle"]:checked').val() || 'iframe';
        var youtubeContainer = $('#youtube-url-container');
        var iframeContainer = $('#iframe-embed-container');
        
        if (videoType === 'youtube') {
            youtubeContainer.show();
            iframeContainer.hide();
            if (applyControlsDefault) {
                setVideoControlsDefault('1');
            }
        } else {
            youtubeContainer.hide();
            iframeContainer.show();
            if (applyControlsDefault) {
                setVideoControlsDefault('0');
            }
        }
    }
    
    // Initial toggle only reflects saved data; it does not overwrite existing control settings.
    setTimeout(function() {
        toggleVideoFields(false);
    }, 100);
    
    // When changing type, choose the safer default for that type.
    $('.opts-grp-webinar_video_type_toggle').on('click', function() {
        setTimeout(function() {
            toggleVideoFields(true);
        }, 0);
    });
    $('input[name="webinar_video_type_toggle"]').on('change', function() {
        toggleVideoFields(true);
    });
});
</script>

