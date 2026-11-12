<?php
/**
 * Free / wp.org build: the Daily module is stripped — safe no-op implementations.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return string[]
 */
function wi_daily_regions() {
	return array( 'eu-central-1', 'us-west-2', 'ap-south-1' );
}

/**
 * @return string
 */
function wi_daily_region() {
	return 'eu-central-1';
}

/**
 * @return string
 */
function wi_daily_domain() {
	return '';
}

/**
 * @return string
 */
function wi_daily_api_key() {
	return '';
}

/**
 * @return array{api_key:string, domain:string, region:string}
 */
function wi_daily_get_config() {
	return array( 'api_key' => '', 'domain' => '', 'region' => 'eu-central-1' );
}

/**
 * @return bool
 */
function wi_daily_is_configured() {
	return false;
}

/**
 * @return string
 */
function wi_daily_dashboard_url() {
	return 'https://dashboard.daily.co/developers';
}

/**
 * @param array $input Raw input.
 * @return bool
 */
function wi_daily_save_global_settings_from_input( $input ) {
	return false;
}

/**
 * @param object|null $webinar_data Webinar option object.
 * @return bool
 */
function wi_webinar_uses_daily_video_integration( $webinar_data ) {
	return false;
}

/**
 * @param object|null $webinar_data Webinar option object.
 * @return bool
 */
function wi_daily_live_join_ready( $webinar_data ) {
	return false;
}

/**
 * @param object|null $webinar_data Webinar option object.
 * @return string
 */
function wi_daily_room_not_ready_reason( $webinar_data ) {
	return '';
}

/**
 * @param object|null $webinar_data Webinar option object.
 * @return bool
 */
function wi_webinar_daily_blocked_by_license( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) {
		return false;
	}
	return 'daily_integration' === ( isset( $webinar_data->video_integration ) ? trim( (string) $webinar_data->video_integration ) : '' );
}

/**
 * @param object|null $webinar_data Webinar option object.
 * @return bool
 */
function wi_webinar_has_saved_daily_room_ready( $webinar_data ) {
	return false;
}

/**
 * @param object       $webinar_data Webinar option object.
 * @param bool         $persist      Persist flag.
 * @return bool
 */
function wi_daily_ensure_room( &$webinar_data, $persist = true ) {
	return false;
}

/**
 * @param object $webinar_data Webinar option object.
 * @return bool
 */
function wi_daily_try_create_room_for_editor_preview( &$webinar_data ) {
	return false;
}

/**
 * @return bool
 */
function wi_daily_is_host_context() {
	return current_user_can( 'manage_options' ) || current_user_can( 'edit_published_pages' );
}

/**
 * Free build: no Daily room API, so the mode is unknown.
 *
 * @param object|null $webinar_data Webinar option object.
 * @return array{mode:string,source:string,owner_only_broadcast:bool}
 */
function wi_daily_room_mode_snapshot( $webinar_data ) {
	return array(
		'mode'                 => 'unknown',
		'source'               => 'none',
		'owner_only_broadcast' => false,
	);
}

/**
 * Free build: no Daily room, so there is nothing to say about the mode.
 *
 * @param object|null $webinar_data Webinar option object.
 * @return array{tone:string,text:string,mode:string,can_publish:bool|null}
 */
function wi_daily_room_mode_verdict( $webinar_data ) {
	return array(
		'tone'        => 'neutral',
		'text'        => __( 'Daily is part of the Pro version. With a room, participants can send and watch.', 'webinar-ignition' ),
		'mode'        => 'unknown',
		'can_publish' => null,
	);
}

/**
 * @param object|null $webinar_data Webinar option object.
 * @return bool
 */
function wi_user_can_see_daily_admin_notice( $webinar_data = null ) {
	return false;
}

/**
 * @param object|null $webinar_data Webinar option object.
 * @return bool
 */
function wi_daily_participant_join_needs_media_preflight( $webinar_data ) {
	return false;
}

/**
 * @param object|null $webinar_data Webinar option object.
 * @return string
 */
function wi_daily_room_not_ready_message( $webinar_data = null ) {
	return __( 'Webinar not available. Please contact the administrator.', 'webinar-ignition' );
}

/**
 * @param object|null $webinar_data Webinar option object.
 * @return void
 */
function wi_daily_render_room_not_ready( $webinar_data = null ) {
	echo '<div class="wi-daily-room-not-ready ticketCDArea" style="display:flex;align-items:center;justify-content:center;min-height:200px;padding:24px;text-align:center;">';
	echo '<p>' . esc_html( wi_daily_room_not_ready_message( $webinar_data ) ) . '</p>';
	echo '</div>';
}

/**
 * @param object|null $webinar_data Webinar option object.
 * @return void
 */
function wi_daily_render_license_blocked( $webinar_data = null ) {
	echo '<div class="wi-daily-license-blocked ticketCDArea" style="display:flex;align-items:center;justify-content:center;min-height:200px;padding:24px;text-align:center;">';
	echo '<p>' . esc_html__( 'Webinar not available. Please contact the administrator.', 'webinar-ignition' ) . '</p>';
	echo '</div>';
}

/**
 * @param object|null $webinar_data Webinar option object.
 * @return array<string, mixed>
 */
function wi_daily_admin_payload( $webinar_data ) {
	return array(
		'configured' => false,
		'room_ready' => false,
		'room_name'  => '',
		'room_url'   => '',
		'domain'     => '',
		'region'     => 'eu-central-1',
		'reason'     => '',
		'message'    => '',
	);
}

/**
 * @param object|null $webinar_data Webinar option object.
 * @return string
 */
function wi_daily_room_url_for_webinar( $webinar_data ) {
	return '';
}

/**
 * @param object|null $webinar_data Webinar option object.
 * @return string
 */
function wi_daily_room_name_for_webinar( $webinar_data ) {
	return '';
}

/**
 * @param int    $campaign_id  Campaign id.
 * @param object $webinar_data Webinar object.
 * @return bool
 */
function wi_daily_persist_room( $campaign_id, $webinar_data ) {
	return false;
}

/**
 * @param int $campaign_id Campaign id.
 * @return string
 */
function wi_daily_consume_last_error( $campaign_id ) {
	return '';
}
