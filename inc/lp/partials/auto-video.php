<?php

/**
 * @var $webinar_data
 * @var $is_preview
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$main = false;
$timeover = false;
if ( isset( $_GET['lid'] ) ) {
    $lead_id = sanitize_text_field( wp_unslash( $_GET['lid'] ) );
    // Hash-gate: a numeric ?lid must not touch another lead's watch counters.
    if ( function_exists( 'wi_external_lid_lookup_is_denied' ) && wi_external_lid_lookup_is_denied( $lead_id ) ) {
        $lead_id = '';
    }
    // Plan watch caps (Essential/Ultimate) apply only to 100ms rooms — not evergreen MP4 embeds.
    $wi_apply_plan_watch_cap = function_exists( 'wi_webinar_uses_100ms_video_integration' ) && wi_webinar_uses_100ms_video_integration( $webinar_data );
}
//end if
?>

<?php 
if ( !$timeover ) {
    $show_controls = !empty( $webinar_data->webinar_show_videojs_controls ) || !empty( $is_preview );
    ?>

<video disablePictureInPicture 
		<?php 
    echo ( $show_controls ? 'controls' : '' );
    ?> 
		id="autoReplay" class="video-js vjs-default-skin">
	<source src="<?php 
    echo esc_url( $webinar_data->auto_video_url );
    ?>" type='video/mp4'/>
	<source src="<?php 
    echo esc_url( $webinar_data->auto_video_url2 );
    ?>" type="video/webm"/>
</video>

<input type="hidden" id="autoVideoTime">
<?php 
} else {
    ?>
	<h3>
	<?php 
    ?>
	</h3>
<?php 
}