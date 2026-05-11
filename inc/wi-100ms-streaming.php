<?php
/**
 * 100ms streaming: global defaults vs per-webinar ("current webinar") and resolver.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the webinar uses the 100ms live player path (includes legacy DB value "video_sdk").
 *
 * @param object|null $webinar_data Webinar option object.
 * @return bool
 */
function wi_webinar_uses_100ms_video_integration( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) {
		return false;
	}
	$mode = isset( $webinar_data->video_integration ) ? trim( (string) $webinar_data->video_integration ) : '';
	if ( '100_ms_integration' === $mode || 'video_sdk' === $mode ) {
		return true;
	}
	if ( 'embeded_video' === $mode ) {
		return false;
	}
	// Post–VideoSDK: some rows lost video_integration on save (empty hidden field) but still
	// have an active 100ms room — treat as 100ms so live does not fall back to YouTube.
	if ( '' === $mode ) {
		$room = isset( $webinar_data->hunderedms_template_room_id ) ? trim( (string) $webinar_data->hunderedms_template_room_id ) : '';
		return '' !== $room;
	}
	return false;
}

/**
 * Value for hidden fields / JS: legacy "video_sdk" rows read as 100ms.
 *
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
		$room = isset( $webinar_data->hunderedms_template_room_id ) ? trim( (string) $webinar_data->hunderedms_template_room_id ) : '';
		if ( '' !== $room ) {
			return '100_ms_integration';
		}
		return '';
	}
	return $mode;
}

/**
 * Who may auto-open the 100ms room on ?live (no Join click): site admins/editors, or anyone who can edit this webinar's page.
 *
 * Filter `wi_user_can_100ms_autostart_live_preview` receives (bool) $can, (object|null) $webinar_data, (string) $reason:
 * `site_admin_or_editor`, `webinar_page_editor`, `logged_out`, or empty when denied.
 *
 * @param object|null $webinar_data Webinar row (needs `id` for page lookup).
 * @return bool
 */
function wi_user_can_100ms_autostart_live_preview( $webinar_data = null ) {
	if ( ! is_user_logged_in() ) {
		return (bool) apply_filters( 'wi_user_can_100ms_autostart_live_preview', false, $webinar_data, 'logged_out' );
	}
	$can    = false;
	$reason = '';
	if ( current_user_can( 'manage_options' ) || current_user_can( 'edit_published_pages' ) ) {
		$can    = true;
		$reason = 'site_admin_or_editor';
	} else {
		$page_id = 0;
		if ( is_object( $webinar_data ) && ! empty( $webinar_data->id ) && class_exists( 'WebinarignitionManager' ) ) {
			$page_id = (int) WebinarignitionManager::webinarignition_get_webinar_post_id( (int) $webinar_data->id );
		}
		if ( $page_id > 0 && current_user_can( 'edit_post', $page_id ) ) {
			$can    = true;
			$reason = 'webinar_page_editor';
		}
	}
	return (bool) apply_filters( 'wi_user_can_100ms_autostart_live_preview', $can, $webinar_data, $reason );
}

/**
 * Whether this webinar uses site-wide 100ms defaults for token/template/subdomain.
 *
 * @param object $webinar_data Webinar option object.
 * @return bool
 */
function wi_streaming_use_global_100ms( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) {
		return true;
	}
	// Legacy "VideoSDK" option never shipped reliably; align token/template with site-wide 100ms.
	if ( ! empty( $webinar_data->video_integration ) && 'video_sdk' === (string) $webinar_data->video_integration ) {
		return true;
	}
	$v = isset( $webinar_data->wi_streaming_use_global ) ? strtolower( trim( (string) $webinar_data->wi_streaming_use_global ) ) : '';
	if ( 'no' === $v ) {
		return false;
	}
	return true;
}

/**
 * Effective 100ms settings for admin + room API (token, template id, subdomain).
 * Room id and meeting codes stay on the webinar object.
 *
 * @param object $webinar_data Webinar data object.
 * @return array{ management_token: string, template_id: string, subdomain: string }
 */
function wi_get_100ms_streaming_config( $webinar_data ) {
	$out = array(
		'management_token' => '',
		'template_id'      => '',
		'subdomain'        => '',
	);

	if ( ! is_object( $webinar_data ) ) {
		return $out;
	}

	$global = wi_streaming_use_global_100ms( $webinar_data );

	if ( $global ) {
		$out['management_token'] = (string) get_option( 'hundered_ms_management_token', '' );
		$out['template_id']      = (string) get_option( 'wi_100ms_default_template_id', '' );
		$out['subdomain']        = (string) get_option( 'wi_100ms_default_template_subdomain', '' );
		// Fall back to webinar-stored values if options empty (first setup on this install).
		if ( '' === $out['template_id'] && ! empty( $webinar_data->hunderedms_template ) ) {
			$out['template_id'] = (string) $webinar_data->hunderedms_template;
		}
		if ( '' === $out['subdomain'] && ! empty( $webinar_data->hundered_ms_template_subdomain ) ) {
			$out['subdomain'] = (string) $webinar_data->hundered_ms_template_subdomain;
		}
	} else {
		$out['management_token'] = isset( $webinar_data->hundered_ms_management_token_webinar )
			? (string) $webinar_data->hundered_ms_management_token_webinar
			: '';
		if ( '' === $out['management_token'] ) {
			$out['management_token'] = (string) get_option( 'hundered_ms_management_token', '' );
		}
		$out['template_id'] = ! empty( $webinar_data->hunderedms_template ) ? (string) $webinar_data->hunderedms_template : '';
		$out['subdomain']   = ! empty( $webinar_data->hundered_ms_template_subdomain ) ? (string) $webinar_data->hundered_ms_template_subdomain : '';
	}

	return $out;
}

/**
 * Effective template subdomain for live embed (100ms integration only).
 *
 * @param object $webinar_data Webinar data.
 * @return string
 */
function wi_get_100ms_effective_subdomain( $webinar_data ) {
	$cfg = wi_get_100ms_streaming_config( $webinar_data );
	return $cfg['subdomain'];
}

/**
 * When a 100ms room exists but meeting codes were never stored (e.g. save interrupted),
 * fetch codes from the 100ms API and persist on the campaign option.
 *
 * @param object $webinar_data Webinar object (updated in memory).
 * @return bool True if codes were loaded.
 */
function wi_100ms_try_refresh_room_meeting_codes( &$webinar_data ) {
	if ( ! is_object( $webinar_data ) || ! class_exists( 'WebinarignitionManager' ) || ! function_exists( 'wi_get_100ms_streaming_config' ) ) {
		return false;
	}
	// Avoid anonymous traffic hitting the 100ms management API; hosts reload preview while logged in.
	if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
		return false;
	}
	$admin = isset( $webinar_data->admin_meeting_code ) ? trim( (string) $webinar_data->admin_meeting_code ) : '';
	$att   = isset( $webinar_data->attendee_meeting_code ) ? trim( (string) $webinar_data->attendee_meeting_code ) : '';
	if ( '' !== $admin && '' !== $att ) {
		return false;
	}
	$room_id = isset( $webinar_data->hunderedms_template_room_id ) ? trim( (string) $webinar_data->hunderedms_template_room_id ) : '';
	if ( '' === $room_id ) {
		return false;
	}
	$cfg    = wi_get_100ms_streaming_config( $webinar_data );
	$bearer = isset( $cfg['management_token'] ) ? trim( (string) $cfg['management_token'] ) : '';
	if ( '' === $bearer ) {
		return false;
	}
	$hundered_ms_room_codes = WebinarignitionManager::generate_100ms_room_codes( $bearer, $room_id );
	if ( ! is_array( $hundered_ms_room_codes ) || empty( $hundered_ms_room_codes['data'] ) || ! is_array( $hundered_ms_room_codes['data'] ) ) {
		return false;
	}
	$new_admin = '';
	$new_att   = '';
	foreach ( $hundered_ms_room_codes['data'] as $value ) {
		if ( ! is_array( $value ) || empty( $value['role'] ) || empty( $value['code'] ) ) {
			continue;
		}
		if ( 'host' === $value['role'] || 'broadcaster' === $value['role'] ) {
			$new_admin = (string) $value['code'];
		} elseif ( in_array( $value['role'], array( 'participant', 'viewer', 'guest', 'viewer-realtime' ), true ) ) {
			$new_att = (string) $value['code'];
		}
	}
	if ( '' === $new_admin && '' === $new_att ) {
		return false;
	}
	if ( '' === $new_admin ) {
		$new_admin = $new_att;
	}
	if ( '' === $new_att ) {
		$new_att = $new_admin;
	}
	$webinar_data->admin_meeting_code    = $new_admin;
	$webinar_data->attendee_meeting_code = $new_att;
	$cid = isset( $webinar_data->id ) ? (int) $webinar_data->id : 0;
	if ( $cid > 0 && current_user_can( 'edit_posts' ) ) {
		$stored = get_option( 'webinarignition_campaign_' . $cid );
		if ( is_object( $stored ) ) {
			$stored->admin_meeting_code    = $new_admin;
			$stored->attendee_meeting_code = $new_att;
			update_option( 'webinarignition_campaign_' . $cid, $stored );
		}
	}
	return true;
}

/**
 * Print 100ms live loader as ES module.
 *
 * @param string $tag    Script tag HTML.
 * @param string $handle Script handle.
 * @param string $src    Source URL.
 * @return string
 */
function wi_hms_live_script_loader_tag( $tag, $handle, $src ) {
	if ( 'wi-hms-live' === $handle ) {
		return str_replace( '<script ', '<script type="module" ', $tag, 1 );
	}
	return $tag;
}
add_filter( 'script_loader_tag', 'wi_hms_live_script_loader_tag', 10, 3 );

/**
 * AJAX: list 100ms templates for admin (management token).
 */
function wi_100ms_ajax_fetch_templates() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}
	check_ajax_referer( 'webinarignition_ajax_nonce', 'security' );
	$token = isset( $_POST['management_token'] ) ? sanitize_text_field( wp_unslash( $_POST['management_token'] ) ) : '';
	if ( '' === $token ) {
		$token = (string) get_option( 'hundered_ms_management_token', '' );
	}
	if ( '' === $token ) {
		wp_send_json_error( array( 'message' => 'Missing token' ), 400 );
	}
	if ( ! class_exists( 'WebinarignitionManager' ) ) {
		wp_send_json_error( array( 'message' => 'Server error' ), 500 );
	}
	$templates = WebinarignitionManager::get_100ms_templates( $token );
	if ( false === $templates ) {
		wp_send_json_error( array( 'message' => 'Request failed' ), 502 );
	}
	$out = array();
	if ( is_array( $templates ) ) {
		foreach ( $templates as $t ) {
			if ( ! empty( $t['id'] ) ) {
				$out[] = array(
					'id'   => (string) $t['id'],
					'name' => isset( $t['name'] ) ? (string) $t['name'] : (string) $t['id'],
				);
			}
		}
	}
	wp_send_json_success( array( 'templates' => $out ) );
}
add_action( 'wp_ajax_wi_100ms_fetch_templates', 'wi_100ms_ajax_fetch_templates' );

/**
 * Serve 100ms RoomKit bootstrap as ES module with an explicit JS MIME type.
 * Some hosts map .mjs (and rarely .js) to application/octet-stream, which breaks type="module".
 *
 * @return void
 */
function wi_hms_live_esm_serve() {
	if ( isset( $_SERVER['REQUEST_METHOD'] ) && ! in_array( $_SERVER['REQUEST_METHOD'], array( 'GET', 'HEAD' ), true ) ) {
		status_header( 405 );
		exit;
	}
	$path = defined( 'WEBINARIGNITION_PATH' ) ? WEBINARIGNITION_PATH . 'assets/wi-hms-live.js' : '';
	if ( '' === $path || ! is_readable( $path ) ) {
		status_header( 404 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo '/* wi-hms-live: asset missing */';
		exit;
	}
	header( 'Content-Type: application/javascript; charset=utf-8' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Cache-Control: public, max-age=3600' );
	readfile( $path );
	exit;
}
add_action( 'wp_ajax_nopriv_wi_hms_live_esm', 'wi_hms_live_esm_serve' );
add_action( 'wp_ajax_wi_hms_live_esm', 'wi_hms_live_esm_serve' );
