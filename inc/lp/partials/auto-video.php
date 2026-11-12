<?php
/**
 * @var $webinar_data
 * @var $is_preview
 */
if ( ! defined( 'ABSPATH' ) ) {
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
	if ( webinarignition_fs()->is__premium_only() ) {
		if ( $wi_apply_plan_watch_cap ) {

		wp_enqueue_script( 'limit-custom-video' );
		wp_localize_script(
			'limit-custom-video',
			'lcv_php_var',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'limit-custom-video' ),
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
	}
}//end if
?>

<?php if ( ! $timeover ) : 
$show_controls = ! empty( $webinar_data->webinar_show_videojs_controls ) || ! empty( $is_preview );
?>

<video disablePictureInPicture 
		<?php 
			
				echo $show_controls ? 'controls' : ''; 
			
		?> 
		id="autoReplay" class="video-js vjs-default-skin">
	<source src="<?php echo esc_url( $webinar_data->auto_video_url ); ?>" type='video/mp4'/>
	<source src="<?php echo esc_url( $webinar_data->auto_video_url2 ); ?>" type="video/webm"/>
</video>

<input type="hidden" id="autoVideoTime">
<?php else : ?>
	<h3>
	<?php
		if ( webinarignition_fs()->is__premium_only() ) {
			$watch_time_limit_string = function_exists( 'wi_live_watch_limit_display_string' ) ? wi_live_watch_limit_display_string() : '';
			printf(
				/* translators: %s: Watch time limit (e.g. '45 minutes'). */
				esc_html__( 'You have availed %s view time. Webinar is closed for you.', 'webinar-ignition' ),
				esc_html( $watch_time_limit_string )
			);
		}
	?>
	</h3>
<?php endif; ?>
