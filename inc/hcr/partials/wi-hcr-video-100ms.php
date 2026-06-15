<?php
/**
 * HCR 100ms video partial.
 * No white "Click Join" flash: only skeleton + data-* attrs. JS (HcrVideo100ms) handles
 * all SDK loading, permissions, preflight screen, and join flow.
 *
 * @var object $webinar_data
 * @var bool   $can_control
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Refresh meeting codes if needed (mirrors existing logic from webinar-live-video-content-hunderedms.php).
if ( function_exists( 'wi_100ms_try_refresh_room_meeting_codes' ) ) {
	wi_100ms_try_refresh_room_meeting_codes( $webinar_data );
}
if ( function_exists( 'wi_100ms_hydrate_join_data_for_live' ) ) {
	wi_100ms_hydrate_join_data_for_live( $webinar_data, is_user_logged_in() && current_user_can( 'edit_posts' ) );
}
if ( function_exists( 'wi_100ms_try_create_room_for_editor_preview' ) ) {
	wi_100ms_try_create_room_for_editor_preview( $webinar_data );
}

if ( function_exists( 'wi_100ms_live_join_ready' ) && ! wi_100ms_live_join_ready( $webinar_data ) ) {
	if ( function_exists( 'wi_render_100ms_room_not_ready_live_message' ) ) {
		wi_render_100ms_room_not_ready_live_message( $webinar_data );
	}
	return;
}

$wi_hms_is_host = $can_control ?? ( function_exists( 'wi_100ms_is_host_context' )
	? wi_100ms_is_host_context()
	: ( current_user_can( 'manage_options' ) || current_user_can( 'edit_published_pages' ) ) );
$admin_code     = ! empty( $webinar_data->admin_meeting_code ) ? (string) $webinar_data->admin_meeting_code : '';
$attendee_code  = ! empty( $webinar_data->attendee_meeting_code ) ? (string) $webinar_data->attendee_meeting_code : '';
$lang_streams   = function_exists( 'wi_100ms_get_language_streams_for_embed' )
	? wi_100ms_get_language_streams_for_embed( $webinar_data, $admin_code )
	: array();
$meeting_code   = function_exists( 'wi_100ms_resolve_meeting_code' )
	? wi_100ms_resolve_meeting_code( $webinar_data, (bool) $wi_hms_is_host, $lang_streams )
	: ( $wi_hms_is_host && '' !== $admin_code ? $admin_code : $attendee_code );
$host_room_code = '' !== $admin_code ? $admin_code : $attendee_code;

$subdomain = function_exists( 'wi_get_100ms_effective_subdomain' )
	? (string) wi_get_100ms_effective_subdomain( $webinar_data )
	: ( ! empty( $webinar_data->hundered_ms_template_subdomain ) ? (string) $webinar_data->hundered_ms_template_subdomain : '' );

$subdomain = trim( $subdomain );
// Some saves store the full host; HCR JS appends ".app.100ms.live" when building the token endpoint.
$subdomain = preg_replace( '~\.app\.100ms\.live$~i', '', $subdomain );
$subdomain = preg_replace( '~^https?://~i', '', $subdomain );
$subdomain = rtrim( $subdomain, '/' );

// Build the 100ms SDK URL via AJAX (as legacy partial does — avoids nginx/octet-stream issues).
$ver        = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1';
$script_url = add_query_arg(
	array( 'action' => 'wi_hms_live_esm', 'ver' => $ver ),
	admin_url( 'admin-ajax.php' )
);

// HCR langStreams: only when room switcher is enabled (join codes stay on host/guest roles).
$hcr_lang_streams = array();
if ( function_exists( 'wi_100ms_room_switcher_enabled' ) && wi_100ms_room_switcher_enabled( $webinar_data ) ) {
	foreach ( $lang_streams as $ls ) {
		$hcr_lang_streams[] = array(
			'label'        => isset( $ls['label'] ) ? (string) $ls['label'] : '',
			'code'         => isset( $ls['roomCode'] ) ? (string) $ls['roomCode'] : '',
			'hostRoomCode' => isset( $ls['hostRoomCode'] ) ? (string) $ls['hostRoomCode'] : $host_room_code,
			'isDefault'    => ! empty( $ls['isDefault'] ),
		);
	}
}

$user_name = '';
if ( function_exists( 'wi_get_display_participant' ) ) {
	$wi_hms_participant = wi_get_display_participant( isset( $leadinfo ) ? $leadinfo : null, isset( $webinar_data->id ) ? (int) $webinar_data->id : 0 );
	if ( is_object( $wi_hms_participant ) && ! empty( $wi_hms_participant->display_name ) ) {
		$user_name = trim( (string) $wi_hms_participant->display_name );
	}
}
if ( ! $user_name && function_exists( 'wi_get_live_room_actor_display_name' ) ) {
	$user_name = wi_get_live_room_actor_display_name( $webinar_data, isset( $leadinfo ) ? $leadinfo : null );
}
if ( ! $user_name && is_user_logged_in() ) {
	$user_name = function_exists( 'wi_get_wp_user_public_display_name' )
		? wi_get_wp_user_public_display_name( get_current_user_id() )
		: wp_get_current_user()->display_name;
}
$user_name = $user_name ?: __( 'Guest', 'webinar-ignition' );

$hms_data = array(
	'roomCode'      => $meeting_code,
	'hostRoomCode'  => $host_room_code,
	'subdomain'     => $subdomain,
	'userName'      => $user_name,
	'isHost'        => (bool) $wi_hms_is_host,
	'participantNeedsMedia' => function_exists( 'wi_100ms_participant_join_needs_media_preflight' ) ? wi_100ms_participant_join_needs_media_preflight( $webinar_data ) : true,
	'sdkUrl'        => $script_url,
	'langStreams'   => $hcr_lang_streams,
);
?>
<div class="wi-hcr__hms-container wi-hcr-100ms-vidbox" id="vidBox"
     data-wi-hcr-video="100ms"
     data-wi-hcr-hms='<?php echo wp_json_encode( $hms_data ); ?>'>

	<div class="wi-hcr__hms-skeleton" data-wi-hcr-hms-skeleton="1" aria-hidden="true">
		<span class="wi-hcr__hms-skeleton-spinner"></span>
	</div>

	<div class="wi-hcr__hms-preflight" data-wi-hcr-hms-preflight="1" style="display:none;">
		<!--
		  Preflight UI injected by HcrVideo100ms JS:
		  - Camera preview
		  - Device selectors
		  - Mute/unmute toggles
		  - Join button (styled via --wi-hcr-join-bg CSS var from PHP)
		  No white screen, no blue "Click Join" button flash.
		-->
	</div>

	<div class="wi-hcr__hms-room" data-wi-hcr-hms-room="1" style="display:none;" id="wi-hcr-hms-root">
		<!-- 100ms RoomKit mounts here after join -->
	</div>

	<div class="wi-hcr__hms-error" data-wi-hcr-hms-error="1" style="display:none;">
		<p class="wi-hcr__hms-error-msg" data-wi-hcr-hms-error-msg="1"></p>
		<button type="button" class="wi-hcr__hms-retry wiButton" data-wi-hcr-hms-retry="1">
			<?php esc_html_e( 'Retry', 'webinar-ignition' ); ?>
		</button>
	</div>
</div>
