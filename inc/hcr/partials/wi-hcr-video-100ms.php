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
if ( function_exists( 'wi_100ms_try_create_room_for_editor_preview' ) ) {
	wi_100ms_try_create_room_for_editor_preview( $webinar_data );
}

$wi_hms_is_host = $can_control ?? ( current_user_can( 'manage_options' ) || current_user_can( 'edit_published_pages' ) );
$admin_code     = ! empty( $webinar_data->admin_meeting_code ) ? (string) $webinar_data->admin_meeting_code : '';
$attendee_code  = ! empty( $webinar_data->attendee_meeting_code ) ? (string) $webinar_data->attendee_meeting_code : '';
$meeting_code   = $wi_hms_is_host
	? ( '' !== $admin_code ? $admin_code : $attendee_code )
	: $attendee_code;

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

// Multilingual streams.
$lang_streams = array();
if ( ! empty( $webinar_data->wi_100ms_multilingual_enabled ) && 'yes' === (string) $webinar_data->wi_100ms_multilingual_enabled && is_array( $webinar_data->wi_100ms_language_streams ) ) {
	foreach ( $webinar_data->wi_100ms_language_streams as $ls ) {
		if ( ! is_array( $ls ) || empty( $ls['label'] ) || empty( $ls['hms_attendee_code'] ) ) {
			continue;
		}
		$lang_streams[] = array(
			'label'    => sanitize_text_field( $ls['label'] ),
			'code'     => sanitize_text_field( $ls['hms_attendee_code'] ),
			'isDefault' => ! empty( $ls['is_default'] ),
		);
	}
}
if ( $lang_streams ) {
	foreach ( $lang_streams as $ls ) {
		if ( $ls['isDefault'] ) {
			$meeting_code = $ls['code'];
			break;
		}
	}
	if ( ! $meeting_code ) {
		$meeting_code = $lang_streams[0]['code'];
	}
}

$user_name = '';
if ( is_user_logged_in() ) {
	$user_name = wp_get_current_user()->display_name;
}
if ( ! $user_name ) {
	if ( function_exists( 'wi_webinar_cookie_get_participant' ) ) {
		$cp = wi_webinar_cookie_get_participant( isset( $webinar_data->id ) ? (int) $webinar_data->id : 0 );
		if ( $cp && ! empty( $cp->display_name ) ) {
			$user_name = (string) $cp->display_name;
		}
	}
}
$user_name = $user_name ?: __( 'Guest', 'webinar-ignition' );

$hms_data = array(
	'roomCode'   => $meeting_code,
	'subdomain'  => $subdomain,
	'userName'   => $user_name,
	'isHost'     => (bool) $wi_hms_is_host,
	'sdkUrl'     => $script_url,
	'langStreams' => $lang_streams,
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
