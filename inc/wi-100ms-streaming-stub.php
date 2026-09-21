<?php
/**
 * Free / wp.org build: 100ms module stripped — safe no-op implementations.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @param object|null $webinar_data Webinar option object.
 * @return bool
 */
function wi_webinar_uses_100ms_video_integration( $webinar_data ) {
	return false;
}

/**
 * @param object|null $webinar_data Webinar option object.
 * @return string
 */
function wi_get_effective_video_integration_for_display( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) {
		return '';
	}
	$mode = isset( $webinar_data->video_integration ) ? trim( (string) $webinar_data->video_integration ) : '';
	if ( 'video_sdk' === $mode ) {
		return '100_ms_integration';
	}
	if ( '' === $mode ) {
		return '';
	}
	return $mode;
}

/**
 * @param object $webinar_data Webinar option object.
 * @return bool
 */
function wi_streaming_use_global_100ms( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) {
		return true;
	}
	if ( ! empty( $webinar_data->video_integration ) && 'video_sdk' === (string) $webinar_data->video_integration ) {
		return true;
	}
	$v = isset( $webinar_data->wi_streaming_use_global ) ? strtolower( trim( (string) $webinar_data->wi_streaming_use_global ) ) : '';
	return 'no' !== $v;
}

/**
 * @param object $webinar_data Webinar data object.
 * @return array{ management_token: string, template_id: string, subdomain: string }
 */
function wi_get_100ms_streaming_config( $webinar_data ) {
	return array(
		'management_token' => '',
		'template_id'      => '',
		'subdomain'        => '',
	);
}

/**
 * @param object $webinar_data Webinar data.
 * @return string
 */
function wi_get_100ms_effective_subdomain( $webinar_data ) {
	return '';
}

/**
 * @param object $webinar_data Webinar object.
 * @return bool
 */
function wi_100ms_try_refresh_room_meeting_codes( &$webinar_data ) {
	return false;
}

/**
 * @param object $webinar_data Webinar object.
 * @return bool
 */
function wi_100ms_try_refresh_language_stream_codes( &$webinar_data ) {
	return false;
}

/**
 * @param object|null $webinar_data Webinar row.
 * @return bool
 */
function wi_user_can_100ms_autostart_live_preview( $webinar_data = null ) {
	if ( ! is_user_logged_in() ) {
		return (bool) apply_filters( 'wi_user_can_100ms_autostart_live_preview', false, $webinar_data, 'logged_out' );
	}
	return false;
}


/**
 * @return string
 */
function wi_premium_live_admin_watch_upgrade_url() {
	return '';
}

/**
 * @return bool
 */
function wi_premium_live_admin_watch_countdown_needs_upgrade_style() {
	return false;
}

