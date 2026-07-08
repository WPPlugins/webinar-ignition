<?php
/**
 * Minimal Node.js realtime helpers (CTA notify URL, Q&A tick — no PII in payloads).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default WI public relay base (no trailing slash). Override via option or filter.
 *
 * @return string
 */
function wi_node_service_default_base_url() {
	return 'https://nodejs-small-wildflower-8030.fly.dev';
}

/**
 * Shared WI Node relay API key (all installs — Free + Premium). Used when no site-specific override is set.
 *
 * @return string
 */
function wi_node_default_api_key() {
	$key = '6e49a201c86e11e7c54352ba805204fcb05085250b6569adaec4ea35e943ba5a';
	return (string) apply_filters( 'wi_node_default_api_key', $key );
}

/**
 * Base URL for Node relay (no trailing slash).
 *
 * @return string
 */
function wi_node_get_base_url() {
	$url = get_option( 'webinarignition_node_service_base_url', '' );
	if ( is_string( $url ) ) {
		$url = trim( $url );
	}
	if ( '' !== $url ) {
		return rtrim( esc_url_raw( $url ), '/' );
	}

	return rtrim( (string) apply_filters( 'wi_node_service_default_base_url', wi_node_service_default_base_url() ), '/' );
}

/**
 * Full URL for legacy CTA broadcast endpoint.
 *
 * @return string
 */
function wi_node_get_cta_updated_url() {
	return wi_node_get_base_url() . '/cta-updated';
}

/**
 * Full URL for generic WI signal (e.g. questions_refresh). Node must implement /wi-signal.
 *
 * Override via filter when your relay uses a different path until Fly is redeployed.
 *
 * @return string
 */
function wi_node_get_wi_signal_url() {
	$url = wi_node_get_base_url() . '/wi-signal';

	return (string) apply_filters( 'wi_node_wi_signal_url', $url );
}

/**
 * API key for Node relay authentication. Set via WP option or constant.
 *
 * @return string
 */
function wi_node_get_api_key() {
	if ( defined( 'WI_NODE_API_KEY' ) && '' !== WI_NODE_API_KEY ) {
		return WI_NODE_API_KEY;
	}
	$key = get_option( 'webinarignition_node_api_key', '' );
	$key = is_string( $key ) ? trim( $key ) : '';
	if ( '' === $key ) {
		$key = wi_node_default_api_key();
	}
	return $key;
}

/**
 * Standard headers for WP → Node JSON POST calls (Content-Type + API key).
 *
 * @return array<string,string>
 */
function wi_node_json_headers() {
	$headers = array( 'Content-Type' => 'application/json' );
	$key     = wi_node_get_api_key();
	if ( '' !== $key ) {
		$headers['X-WI-API-Key'] = $key;
	}
	return $headers;
}

/**
 * Socket token for browser Socket.IO auth (shared with Node).
 * Falls back to API key if no dedicated socket token is defined.
 *
 * @return string
 */
function wi_node_get_socket_token() {
	if ( defined( 'WI_NODE_SOCKET_TOKEN' ) && '' !== WI_NODE_SOCKET_TOKEN ) {
		return WI_NODE_SOCKET_TOKEN;
	}
	return wi_node_get_api_key();
}

/**
 * Stable per-WP-install key for Node relay room isolation (cloned sites / same webinar id).
 *
 * @return string Alphanumeric site key (max 32 chars).
 */
function wi_node_get_site_key() {
	$home = untrailingslashit( strtolower( (string) home_url() ) );
	if ( is_multisite() ) {
		$home .= ':' . (int) get_current_blog_id();
	}
	$key = substr( hash( 'sha256', $home ), 0, 16 );
	return (string) apply_filters( 'wi_node_site_key', $key );
}


/**
 * JSON body for /cta-updated (includes webinar_id for room-scoped clients).
 *
 * @param int                  $webinar_id Webinar id.
 * @param array<string,mixed> $extra      Extra keys (action, title, …).
 * @return array<string,mixed>
 */

/**
 * Compute a single global hash for a webinar that changes only on admin actions.
 * Covers: CTA states, master switch, Q&A visibility, language switch.
 * Used by Node relay (in-memory cache) and WP fallback endpoint.
 *
 * @param int $webinar_id
 * @return string MD5 hash (32 chars)
 */
function wi_compute_global_hash( $webinar_id ) {
	$wid = absint( $webinar_id );
	$data = get_option( 'webinarignition_campaign_' . $wid );
	$arr  = is_object( $data ) ? (array) $data : (array) $data;

	$hash_input = wp_json_encode( array(
		isset( $arr['live_ctas'] )      ? $arr['live_ctas']      : array(),
		isset( $arr['webinar_switch'] ) ? $arr['webinar_switch'] : '',
		get_option( 'webinarignition_live_qa_visible_' . $wid, '' ),
		get_option( 'webinarignition_100ms_language_switch_visible_' . $wid, '' ),
	) );

	return md5( $hash_input );
}

function wi_node_cta_broadcast_body( $webinar_id, $extra = array() ) {
	$wid = absint( $webinar_id );
	wi_invalidate_global_hash_cache( $wid );
	return array_merge(
		array(
			'id'         => 'webinarID-' . $wid,
			'webinar_id' => (string) $wid,
			'site'       => site_url(),
			'site_key'   => wi_node_get_site_key(),
			'timestamp'  => current_time( 'c' ),
			'hash'       => wi_compute_global_hash( $wid ),
		),
		$extra
	);
}

/**
 * Whether global third-party realtime is enabled.
 *
 * @return bool
 */
function wi_node_third_party_enabled() {
	return 1 === (int) get_option( 'webinarignition_enable_third_party_server', 1 );
}

/**
 * Whether to POST a minimal tick after Q&A changes (no question text / lead ids).
 *
 * @return bool
 */
function wi_node_push_questions_enabled() {
	return 1 === (int) get_option( 'webinarignition_node_push_questions', 1 );
}

/**
 * Hash a lead email for relay targeting without sending the email through Node.
 *
 * @param string $email Lead email address.
 * @return string
 */
function wi_node_get_lead_hash( $email ) {
	$email = sanitize_email( strtolower( trim( (string) $email ) ) );
	if ( '' === $email ) {
		return '';
	}
	return hash( 'sha256', $email );
}

/**
 * Notify Node to nudge browsers to refetch Q&A via WordPress only (payload: webinar id + kind).
 *
 * @param int                  $webinar_id Webinar campaign id.
 * @param array<string,mixed> $extra      Optional non-PII scoping data.
 */
function wi_node_push_questions_signal( $webinar_id, $extra = array() ) {
	if ( ! wi_node_third_party_enabled() || ! wi_node_push_questions_enabled() ) {
		return;
	}
	$wid = absint( $webinar_id );
	if ( $wid < 1 ) {
		return;
	}

	$payload = array_merge(
		array(
			'kind'       => 'questions_refresh',
			'webinar_id' => (string) $wid,
			'site_key'   => wi_node_get_site_key(),
			'ts'         => time(),
		),
		is_array( $extra ) ? $extra : array()
	);
	$body = wp_json_encode( $payload );

	$request_args = array(
		'method'      => 'POST',
		'headers'     => wi_node_json_headers(),
		'body'        => $body,
		'timeout'     => 3,
		'blocking'    => false,
		'data_format' => 'body',
	);
	$response = wp_remote_post( wi_node_get_wi_signal_url(), $request_args );
	if ( is_wp_error( $response ) ) {
		wp_remote_post( wi_node_get_wi_signal_url(), $request_args );
	}
	wi_node_record_questions_outbound_tick();
}

/**
 * Notify Node that the live Q&A/chat tab visibility changed.
 *
 * Uses the existing /wi-signal questions_refresh socket event so browsers refetch/update
 * via WordPress and no chat text or lead identifiers are sent through Node.
 *
 * @param int  $webinar_id Webinar campaign id.
 * @param bool $visible    Whether the live Q&A tab should be visible.
 * @return true|\WP_Error
 */
function wi_node_push_live_qa_visibility_signal( $webinar_id, $visible, $front = false ) {
	if ( ! wi_node_third_party_enabled() || ! wi_node_push_questions_enabled() ) {
		return new WP_Error( 'wi_node_disabled', __( 'Node relay is disabled.', 'webinar-ignition' ) );
	}
	$wid = absint( $webinar_id );
	if ( $wid < 1 ) {
		return new WP_Error( 'wi_node_invalid_webinar', __( 'Invalid webinar id.', 'webinar-ignition' ) );
	}

	$response = wp_remote_post(
		wi_node_get_wi_signal_url(),
		array(
			'method'      => 'POST',
			'headers'     => wi_node_json_headers(),
			'body'        => wp_json_encode(
				array(
					'kind'            => 'questions_refresh',
					'webinar_id'      => (string) $wid,
					'site_key'        => wi_node_get_site_key(),
					'live_qa_visible' => (bool) $visible,
					'live_qa_front'   => (bool) $front,
					'ts'              => time(),
				)
			),
			'timeout'     => 5,
			'blocking'    => true,
			'data_format' => 'body',
		)
	);

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( $code < 200 || $code >= 300 ) {
		return new WP_Error(
			'wi_node_http_error',
			sprintf(
				/* translators: %d: HTTP response code. */
				__( 'Node relay returned HTTP %d.', 'webinar-ignition' ),
				$code
			)
		);
	}

	wi_node_record_questions_outbound_tick();
	wi_node_push_live_qa_visibility_cta_compat_signal( $wid, $visible, $front );
	return true;
}

/**
 * Compatibility path: the current Fly relay reliably broadcasts /cta-updated.
 * Send the same visibility hint there so live-room tabs update without reload.
 *
 * @param int  $webinar_id Webinar campaign id.
 * @param bool $visible    Whether the live Q&A tab should be visible.
 */
function wi_node_push_live_qa_visibility_cta_compat_signal( $webinar_id, $visible, $front = false ) {
	$wid = absint( $webinar_id );
	if ( $wid < 1 ) {
		return;
	}

	wp_remote_post(
		wi_node_get_cta_updated_url(),
		array(
			'method'      => 'POST',
			'headers'     => wi_node_json_headers(),
			'body'        => wp_json_encode(
				wi_node_cta_broadcast_body(
					$wid,
					array(
						'kind'            => 'questions_refresh',
						'live_qa_visible' => (bool) $visible,
						'live_qa_front'   => (bool) $front,
					)
				)
			),
			'timeout'     => 3,
			'blocking'    => false,
			'data_format' => 'body',
		)
	);
}

/**
 * Broadcast master-switch changes through the same reliable CTA socket channel.
 *
 * @param int    $webinar_id Webinar campaign id.
 * @param string $status     countdown|live|replay|closed.
 */
function wi_node_push_master_switch_signal( $webinar_id, $status ) {
	if ( ! wi_node_third_party_enabled() ) {
		return;
	}
	$wid = absint( $webinar_id );
	$status = sanitize_key( (string) $status );
	if ( $wid < 1 || ! in_array( $status, array( 'countdown', 'live', 'replay', 'closed' ), true ) ) {
		return;
	}

	wp_remote_post(
		wi_node_get_cta_updated_url(),
		array(
			'method'      => 'POST',
			'headers'     => wi_node_json_headers(),
			'body'        => wp_json_encode(
				wi_node_cta_broadcast_body(
					$wid,
					array(
						'action'                => 'webinar_status_updated',
						'kind'                  => 'webinar_status_updated',
						'webinar_switch_status' => $status,
					)
				)
			),
			'timeout'     => 3,
			'blocking'    => false,
			'data_format' => 'body',
		)
	);
	wi_node_record_cta_outbound_tick();
}

/**
 * Record last time this site POSTed a Q&A tick to Node (for admin HUD).
 */
function wi_node_record_questions_outbound_tick() {
	update_option( 'webinarignition_node_last_questions_outbound_ts', time(), false );
}

/**
 * Record last time this site POSTed a CTA notify to Node (for admin HUD).
 */
function wi_node_record_cta_outbound_tick() {
	update_option( 'webinarignition_node_last_cta_outbound_ts', time(), false );
}

/**
 * wp_remote_post for Node JSON calls — records CTA outbound tick (attempt, not response body).
 *
 * @param string               $url  Full URL.
 * @param array<string,mixed> $args Request args.
 * @return array|\WP_Error
 */
function wi_node_wp_remote_post_json_logged( $url, $args ) {
	wi_node_record_cta_outbound_tick();
	return wp_remote_post( $url, $args );
}

/**
 * Datetime in current user's timezone preference (fallback: site timezone).
 *
 * @param int $ts Unix timestamp (GMT).
 * @return string
 */
function wi_node_format_ts_for_current_user( $ts ) {
	$ts = (int) $ts;
	if ( $ts < 1 ) {
		return '';
	}
	$tz_string = get_user_meta( get_current_user_id(), 'timezone_string', true );
	if ( ! is_string( $tz_string ) || '' === $tz_string ) {
		$tz_string = wp_timezone_string();
	}
	if ( ! is_string( $tz_string ) || '' === $tz_string ) {
		$tz_string = 'UTC';
	}
	try {
		$tz = new DateTimeZone( $tz_string );
	} catch ( Exception $e ) {
		$tz = new DateTimeZone( 'UTC' );
	}
	$fmt = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

	return wp_date( $fmt, $ts, $tz );
}


/**
 * Public health URL for the Node realtime relay.
 *
 * @return string
 */
function wi_node_get_health_url() {
	return wi_node_get_base_url() . '/health';
}

/**
 * GET Node /health with one retry on slow DNS (common on some VPS hosts).
 *
 * @param int $timeout Request timeout in seconds.
 * @return array|\WP_Error
 */
function wi_node_remote_health_get( $timeout = 5 ) {
	$timeout = max( 1, (int) $timeout );
	$args    = array(
		'timeout'     => $timeout,
		'redirection' => 1,
		'headers'     => array_merge(
			array( 'Accept' => 'application/json' ),
			wi_node_get_api_key() ? array( 'X-WI-API-Key' => wi_node_get_api_key() ) : array()
		),
	);
	$url      = wi_node_get_health_url();
	$response = wp_remote_get( $url, $args );
	if ( is_wp_error( $response ) ) {
		$msg = strtolower( $response->get_error_message() );
		if ( false !== strpos( $msg, 'resolve' ) || false !== strpos( $msg, 'curl error 28' ) ) {
			$args['timeout'] = max( 8, $timeout + 3 );
			$response        = wp_remote_get( $url, $args );
		}
	}
	return $response;
}

/**
 * Cached server-side Node health check.
 *
 * WordPress checks Node once per short TTL and passes the result to browsers. Browsers should
 * not ask WordPress repeatedly whether Node is alive; they simply use the localized decision
 * and fall back to WordPress polling if their socket cannot connect.
 *
 * @param bool $force Whether to bypass the transient cache.
 * @return array<string,mixed>
 */
function wi_node_get_cached_health_status( $force = false ) {
	$enabled = wi_node_third_party_enabled();
	$base    = wi_node_get_base_url();
	$ttl     = (int) apply_filters( 'wi_node_health_cache_ttl', 45 );
	$key     = 'wi_node_health_status_v1';

	if ( ! $enabled ) {
		return array(
			'enabled'    => false,
			'available'  => false,
			'cached'     => false,
			'checked_at' => 0,
			'http_code'  => 0,
			'ttl'        => $ttl,
			'base_url'   => esc_url_raw( $base ),
			'message'    => __( 'Realtime relay is disabled.', 'webinar-ignition' ),
		);
	}

	if ( ! $force ) {
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			$cached['cached'] = true;
			return $cached;
		}
	}

	$status = array(
		'enabled'    => true,
		'available'  => false,
		'cached'     => false,
		'checked_at' => time(),
		'http_code'  => 0,
		'ttl'        => $ttl,
		'base_url'   => esc_url_raw( $base ),
		'message'    => __( 'Realtime relay did not answer yet.', 'webinar-ignition' ),
	);

	$response = wi_node_remote_health_get( 3 );

	if ( is_wp_error( $response ) ) {
		$status['message'] = $response->get_error_message();
		set_transient( $key, $status, max( 10, $ttl ) );
		return $status;
	}

	$code                = (int) wp_remote_retrieve_response_code( $response );
	$status['http_code'] = $code;
	$status['available'] = ( $code >= 200 && $code < 300 );
	$status['message']   = $status['available']
		? __( 'Realtime relay is reachable from WordPress.', 'webinar-ignition' )
		: sprintf(
			/* translators: %d: HTTP status code. */
			__( 'Realtime relay returned HTTP %d.', 'webinar-ignition' ),
			$code
		);

	set_transient( $key, $status, max( 10, $ttl ) );
	return $status;
}

/**
 * Capacity guidance for admins. Keep this conservative and tied to measured WI relay behavior.
 *
 * @return array<string,mixed>
 */

/**
 * Compute a safe WP fallback polling interval in milliseconds.
 *
 * Based on measured staging capacity (~5 rps via admin-ajax), this ensures
 * the fallback poll frequency stays within server limits even at high participant counts.
 * Node-first browsers should rarely hit this; it is the safety net.
 *
 * @param int $expected_participants 0 = use wp_options fallback (default 100).
 * @return int Interval in milliseconds (minimum 15000, capped at 300000 / 5 min).
 */
function wi_get_safe_polling_interval_ms( $expected_participants = 0 ) {
	$max_rps = (float) apply_filters( 'wi_server_max_rps', 5.0 );
	if ( $max_rps < 0.5 ) {
		$max_rps = 0.5;
	}

	$participants = absint( $expected_participants );
	if ( $participants < 1 ) {
		$participants = 100;
	}

	$interval_sec = ceil( $participants / $max_rps );
	$interval_ms  = (int) max( 15000, min( $interval_sec * 1000, 300000 ) );

	return (int) apply_filters( 'wi_safe_polling_interval_ms', $interval_ms, $participants, $max_rps );
}

function wi_node_get_capacity_guidance() {
	$health = wi_node_get_cached_health_status();
	if ( empty( $health['enabled'] ) ) {
		$tier    = __( 'WordPress polling mode', 'webinar-ignition' );
		$summary = __( 'Recommended for small rooms only. Turn on the realtime relay before large live webinars.', 'webinar-ignition' );
	} elseif ( empty( $health['available'] ) ) {
		$tier    = __( 'Relay configured, currently not reachable', 'webinar-ignition' );
		$summary = __( 'Participants will fall back to WordPress polling. Fix the relay before high-attendance webinars.', 'webinar-ignition' );
	} else {
		$tier    = __( 'Node-first live room', 'webinar-ignition' );
		$summary = __( 'Good for high-attendance rooms when browsers stay on the Node socket and WordPress polling is fallback only.', 'webinar-ignition' );
	}

	return array(
		'tier'              => $tier,
		'summary'           => $summary,
		'node_health'       => $health,
		'measured_node'     => __( 'Relay validation: 1,400 socket clients across 2 Fly machines with Redis delivered 1,400/1,400 test ticks.', 'webinar-ignition' ),
		'wordpress_warning' => __( 'WordPress admin-ajax polling every 4 seconds remains the limiting path. Use Node-first mode for 600+ rooms.', 'webinar-ignition' ),
	);
}

/**
 * Payload for live-room admin relay tooltip (manage_options only).
 *
 * @return array<string,mixed>|null
 */
function wi_node_get_relay_tip_for_js() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return null;
	}
	$tz_string = get_user_meta( get_current_user_id(), 'timezone_string', true );
	if ( ! is_string( $tz_string ) || '' === $tz_string ) {
		$tz_string = wp_timezone_string();
	}
	if ( ! is_string( $tz_string ) || '' === $tz_string ) {
		$tz_string = 'UTC';
	}
	$q_ts = (int) get_option( 'webinarignition_node_last_questions_outbound_ts', 0 );
	$c_ts = (int) get_option( 'webinarignition_node_last_cta_outbound_ts', 0 );

	return array(
		'tz_label'                => $tz_string,
		'last_questions_outbound' => wi_node_format_ts_for_current_user( $q_ts ),
		'last_cta_outbound'       => wi_node_format_ts_for_current_user( $c_ts ),
		'node_health'             => wi_node_get_cached_health_status(),
		'capacity_guidance'       => wi_node_get_capacity_guidance(),
		'strings'                 => array(
			'tip_title'        => __( 'Realtime relay (Node)', 'webinar-ignition' ),
			'relay_path_label' => __( 'Site → Node push', 'webinar-ignition' ),
			'relay_path_node_socket' => __( 'Active (socket + HTTP tick to Node)', 'webinar-ignition' ),
			'relay_path_node_poll'   => __( 'Active (HTTP tick to Node; socket not connected)', 'webinar-ignition' ),
			'relay_path_off'         => __( 'Off (no HTTP tick to Node)', 'webinar-ignition' ),
			'connection'       => __( 'Browser connection', 'webinar-ignition' ),
			'last_wp_questions' => __( 'Last Q&A tick sent to Node (this site)', 'webinar-ignition' ),
			'last_wp_cta'      => __( 'Last CTA notify sent to Node (this site)', 'webinar-ignition' ),
			'last_inbound'     => __( 'Last push received in this tab', 'webinar-ignition' ),
			'relay_off'        => __( 'Third-party relay disabled — WordPress polling only.', 'webinar-ignition' ),
			'none'             => __( '—', 'webinar-ignition' ),
			'state_socket'     => __( 'Socket active', 'webinar-ignition' ),
			'state_polling'    => __( 'Polling (no socket)', 'webinar-ignition' ),
			'state_disconnected' => __( 'Disconnected', 'webinar-ignition' ),
			'state_connecting' => __( 'Connecting…', 'webinar-ignition' ),
			'state_reconnecting' => __( 'Reconnecting…', 'webinar-ignition' ),
			'state_failed'     => __( 'Connection failed', 'webinar-ignition' ),
			'state_other'      => __( 'Idle', 'webinar-ignition' ),
			'btn_aria'         => __( 'Relay status', 'webinar-ignition' ),
			'relay_state_ok'   => __( 'Node relay active', 'webinar-ignition' ),
			'relay_state_bad'  => __( 'Node relay problem', 'webinar-ignition' ),
		),
	);
}

/**
 * Pass persisted live Q&A visibility to the browser so hard-refreshes do not
 * revert 100ms webinar rooms to the default hidden state.
 *
 * @param array<string,mixed> $data Localized frontend data.
 * @return array<string,mixed>
 */
function wi_node_add_live_qa_visibility_to_js( $data ) {
	if ( ! is_array( $data ) ) {
		return $data;
	}

	$webinar_id = 0;
	if ( ! empty( $data['webinar'] ) && is_array( $data['webinar'] ) && ! empty( $data['webinar']['id'] ) ) {
		$webinar_id = absint( $data['webinar']['id'] );
	} elseif ( ! empty( $data['webinar'] ) && is_object( $data['webinar'] ) && ! empty( $data['webinar']->id ) ) {
		$webinar_id = absint( $data['webinar']->id );
	} elseif ( ! empty( $data['webinar_record']['ID'] ) ) {
		$webinar_id = absint( $data['webinar_record']['ID'] );
	}

	if ( $webinar_id < 1 ) {
		return $data;
	}

	$stored = get_option( 'webinarignition_live_qa_visible_' . $webinar_id, null );
	if ( null === $stored ) {
		$data['wi_live_qa_visibility_set'] = '0';
		return $data;
	}

	$data['wi_live_qa_visibility_set'] = '1';
	$data['wi_live_qa_visible']        = ( 1 === (int) $stored ) ? '1' : '0';

	return $data;
}
add_filter( 'webinarignition_frontend_localizeable_scripts', 'wi_node_add_live_qa_visibility_to_js', 20 );

/**
 * @param array $data Question payload from webinarignition_question_asked.
 */
function wi_node_push_questions_refresh_on_question( $data ) {
	if ( empty( $data['app_id'] ) ) {
		return;
	}
	// Webinar-wide refresh: live console + all room clients. Private Q&A filtering stays client-side (lead_hash on answers).
	wi_node_push_questions_signal( (int) $data['app_id'], array() );
}
add_action( 'webinarignition_question_asked', 'wi_node_push_questions_refresh_on_question', 5 );

/**
 * AJAX: fresh relay timestamps for live-room admin tooltip (manage_options).
 */
function wi_node_ajax_relay_status_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => 'Invalid security token' ), 403 );
	}
	$tip = function_exists( 'wi_node_get_relay_tip_for_js' ) ? wi_node_get_relay_tip_for_js() : null;
	wp_send_json_success(
		array(
			'tip' => $tip,
		)
	);
}
add_action( 'wp_ajax_webinarignition_wi_node_relay_status', 'wi_node_ajax_relay_status_callback' );

/**
 * AJAX: admin toggles in-room Q&A/chat visibility and broadcasts the same impulse via Node.
 */
function wi_node_ajax_live_qa_visibility_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => 'Invalid security token' ), 403 );
	}

	$webinar_id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
	if ( $webinar_id < 1 ) {
		wp_send_json_error( array( 'message' => 'Invalid webinar id' ), 400 );
	}

	$visible = isset( $_POST['visible'] ) && '1' === (string) wp_unslash( $_POST['visible'] );
	$front   = isset( $_POST['front'] ) && '1' === (string) wp_unslash( $_POST['front'] );
	update_option( 'webinarignition_live_qa_visible_' . $webinar_id, $visible ? 1 : 0, false );

	$result = wi_node_push_live_qa_visibility_signal( $webinar_id, $visible, $front );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error(
			array(
				'message' => $result->get_error_message(),
			),
			502
		);
	}

	wp_send_json_success(
		array(
			'message'         => 'Live Q&A visibility updated via Node',
			'live_qa_visible' => $visible,
			'live_qa_front'   => $front,
			'tip'             => wi_node_get_relay_tip_for_js(),
		)
	);
}
add_action( 'wp_ajax_webinarignition_live_qa_visibility', 'wi_node_ajax_live_qa_visibility_callback' );

/**
 * Broadcast language-switch visibility changes through the reliable CTA socket channel.
 *
 * @param int  $webinar_id Webinar campaign id.
 * @param bool $visible    Whether the language switch should be visible.
 */
function wi_node_push_100ms_language_switch_signal( $webinar_id, $visible ) {
	$wid = absint( $webinar_id );
	if ( $wid < 1 ) {
		return;
	}

	wi_node_push_questions_signal(
		$wid,
		array(
			'wi_100ms_language_switch_visible' => (bool) $visible,
		)
	);

	wp_remote_post(
		wi_node_get_cta_updated_url(),
		array(
			'method'      => 'POST',
			'headers'     => wi_node_json_headers(),
			'body'        => wp_json_encode(
				wi_node_cta_broadcast_body(
					$wid,
					array(
						'kind'                             => 'questions_refresh',
						'wi_100ms_language_switch_visible' => (bool) $visible,
					)
				)
			),
			'timeout'     => 3,
			'blocking'    => false,
			'data_format' => 'body',
		)
	);
}

/**
 * AJAX: admin toggles 100ms language-switch visibility and resets participants to default when off.
 */
function wi_node_ajax_100ms_language_switch_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => 'Invalid security token' ), 403 );
	}
	$webinar_id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
	if ( $webinar_id < 1 ) {
		wp_send_json_error( array( 'message' => 'Invalid webinar id' ), 400 );
	}
	$visible = isset( $_POST['visible'] ) && '1' === (string) wp_unslash( $_POST['visible'] );
	update_option( 'webinarignition_100ms_language_switch_visible_' . $webinar_id, $visible ? 1 : 0, false );
	wi_node_push_100ms_language_switch_signal( $webinar_id, $visible );
	wp_send_json_success(
		array(
			'message'                          => '100ms language switch updated',
			'wi_100ms_language_switch_visible' => $visible,
			'tip'                              => wi_node_get_relay_tip_for_js(),
		)
	);
}
add_action( 'wp_ajax_webinarignition_100ms_language_switch', 'wi_node_ajax_100ms_language_switch_callback' );

/**
 * Lightweight AJAX endpoint: return only the global hash for a webinar.
 * Used as WP fallback when Node relay is unreachable.
 * No nonce required (public, read-only, no PII).
 * Cached via Transient (5 min TTL, invalidated on admin actions).
 */
function wi_ajax_poll_hash_callback() {
	$webinar_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	if ( ! $webinar_id ) {
		$webinar_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	}
	if ( $webinar_id < 1 ) {
		wp_send_json_error( array( 'message' => 'Missing webinar id' ), 400 );
	}

	$transient_key = 'wi_global_hash_' . $webinar_id;
	$hash = get_transient( $transient_key );
	if ( false === $hash ) {
		$hash = wi_compute_global_hash( $webinar_id );
		set_transient( $transient_key, $hash, 5 * MINUTE_IN_SECONDS );
	}

	wp_send_json( array( 'hash' => $hash ) );
}
add_action( 'wp_ajax_wi_poll_hash', 'wi_ajax_poll_hash_callback' );
add_action( 'wp_ajax_nopriv_wi_poll_hash', 'wi_ajax_poll_hash_callback' );

/**
 * Invalidate the global hash transient when admin changes something.
 * Call this after any admin action that changes CTA/switch/QA/language state.
 *
 * @param int $webinar_id
 */

/**
 * Bust per-lead CTA poll transients (wi_cta_resp_{id}_*) after toggle/save.
 *
 * @param int $webinar_id Campaign id.
 */
function wi_invalidate_cta_poll_response_cache( $webinar_id ) {
	global $wpdb;
	$wid = absint( $webinar_id );
	if ( $wid < 1 ) {
		return;
	}
	$like_transient = $wpdb->esc_like( '_transient_wi_cta_resp_' . $wid . '_' ) . '%';
	$like_timeout   = $wpdb->esc_like( '_transient_timeout_wi_cta_resp_' . $wid . '_' ) . '%';
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$like_transient,
			$like_timeout
		)
	);
	$like_shared = $wpdb->esc_like( '_transient_wi_cta_shared_' . $wid . '_' ) . '%';
	$like_shared_timeout = $wpdb->esc_like( '_transient_timeout_wi_cta_shared_' . $wid . '_' ) . '%';
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$like_shared,
			$like_shared_timeout
		)
	);
}

/**
 * @param int $webinar_id Campaign id.
 * @return int
 */
function wi_get_cta_toggle_revision( $webinar_id ) {
	return (int) get_option( 'webinarignition_cta_toggle_revision_' . absint( $webinar_id ), 0 );
}

function wi_invalidate_global_hash_cache( $webinar_id ) {
	$wid = absint( $webinar_id );
	delete_transient( 'wi_global_hash_' . $wid );
	if ( function_exists( 'wi_invalidate_cta_poll_response_cache' ) ) {
		wi_invalidate_cta_poll_response_cache( $wid );
	} else {
		delete_transient( 'wi_cta_resp_' . $wid );
	}
}

/**
 * Auto-invalidate the global hash transient whenever any webinar campaign option is updated.
 * Covers all admin actions in callback.php without touching individual call sites.
 */
function wi_auto_invalidate_hash_on_option_update( $option, $old, $new ) {
	if ( 0 === strpos( $option, 'webinarignition_campaign_' ) ) {
		$webinar_id = absint( str_replace( 'webinarignition_campaign_', '', $option ) );
		if ( $webinar_id > 0 ) {
			wi_invalidate_global_hash_cache( $webinar_id );
		}
	}
	if ( 0 === strpos( $option, 'webinarignition_live_qa_visible_' )
		|| 0 === strpos( $option, 'webinarignition_100ms_language_switch_visible_' ) ) {
		$parts = explode( '_', $option );
		$webinar_id = absint( end( $parts ) );
		if ( $webinar_id > 0 ) {
			wi_invalidate_global_hash_cache( $webinar_id );
		}
	}
}
add_action( 'updated_option', 'wi_auto_invalidate_hash_on_option_update', 10, 3 );

/**
 * REST endpoint: receive batched watch-time heartbeats from Node relay.
 * POST /wp-json/wi/v1/watch-heartbeat-batch
 * Body: { heartbeats: [ { webinar_id, lead_id, seconds }, ... ] }
 * Protected by shared secret (X-WI-Secret header).
 */
function wi_rest_register_heartbeat_batch() {
	register_rest_route( 'wi/v1', '/watch-heartbeat-batch', array(
		'methods'             => 'POST',
		'callback'            => 'wi_rest_heartbeat_batch_callback',
		'permission_callback' => 'wi_rest_verify_node_secret',
	) );
}
add_action( 'rest_api_init', 'wi_rest_register_heartbeat_batch' );

function wi_rest_verify_node_secret( $request ) {
	$expected = defined( 'WI_NODE_HEARTBEAT_SECRET' ) ? WI_NODE_HEARTBEAT_SECRET : '';
	if ( '' === $expected ) {
		return false;
	}
	$header = $request->get_header( 'X-WI-Secret' );
	return is_string( $header ) && hash_equals( $expected, $header );
}

function wi_rest_heartbeat_batch_callback( $request ) {
	$heartbeats = $request->get_param( 'heartbeats' );
	if ( ! is_array( $heartbeats ) || empty( $heartbeats ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'empty batch' ), 400 );
	}

	global $wpdb;
	$table = $wpdb->prefix . 'wi_watch_time';
	$updated = 0;

	foreach ( $heartbeats as $hb ) {
		$hb = (array) $hb;
		$wid     = absint( isset( $hb['webinar_id'] ) ? $hb['webinar_id'] : 0 );
		$lead_id = sanitize_text_field( isset( $hb['lead_id'] ) ? $hb['lead_id'] : '' );
		$seconds = absint( isset( $hb['seconds'] ) ? $hb['seconds'] : 0 );
		if ( $wid < 1 || '' === $lead_id || $seconds < 1 ) {
			continue;
		}

		$wpdb->query( $wpdb->prepare(
			"INSERT INTO {$table} (webinar_id, lead_id, seconds_watched, updated_at)
			 VALUES (%d, %s, %d, NOW())
			 ON DUPLICATE KEY UPDATE seconds_watched = seconds_watched + %d, updated_at = NOW()",
			$wid, $lead_id, $seconds, $seconds
		) );
		$updated++;
	}

	return new WP_REST_Response( array( 'ok' => true, 'updated' => $updated ), 200 );
}


/**
 * Live attendees in DB presence table (polling track_presence), last 60s.
 *
 * @param int $webinar_id Campaign id.
 * @return int Distinct lead rows.
 */
function wi_get_webinar_users_online_count( $webinar_id ) {
	global $wpdb;
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id < 1 ) {
		return 0;
	}
	$table_db_name = $wpdb->prefix . 'webinarignition_users_online';
	$cutoff        = gmdate( 'Y-m-d H:i:s', time() - 60 );
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM `{$table_db_name}` WHERE dt < %s",
			$cutoff
		)
	);
	$count = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(DISTINCT lead_id) FROM `{$table_db_name}` WHERE app_id = %d AND lead_id IS NOT NULL AND lead_id != 0 AND lead_id != '0'",
			$webinar_id
		)
	);
	return max( 0, (int) $count );
}

/**
 * REST endpoint: proxy presence count from Node relay.
 * GET /wp-json/wi/v1/presence?webinar_id=X
 * Falls back to DB count if Node is unreachable.
 */
function wi_rest_register_presence() {
	register_rest_route( 'wi/v1', '/presence', array(
		'methods'             => 'GET',
		'callback'            => 'wi_rest_presence_callback',
		'permission_callback' => '__return_true',
	) );
}
add_action( 'rest_api_init', 'wi_rest_register_presence' );

function wi_rest_presence_callback( $request ) {
	$wid = absint( $request->get_param( 'webinar_id' ) );
	if ( $wid < 1 ) {
		return new WP_REST_Response( array( 'count' => 0, 'error' => 'webinar_id required' ), 400 );
	}

	$site_key = wi_node_get_site_key();
	$transient_key = 'wi_presence_' . $site_key . '_' . $wid;
	$cached = get_transient( $transient_key );
	if ( false !== $cached ) {
		return new WP_REST_Response( array(
			'count'      => (int) $cached,
			'source'     => 'cache',
			'webinar_id' => $wid,
		), 200 );
	}

	$node_url = wi_node_get_base_url() . '/presence?webinar_id=' . $wid . '&site_key=' . rawurlencode( $site_key );
	$response = wp_remote_get(
		$node_url,
		array(
			'timeout' => 3,
			'headers' => wi_node_json_headers(),
		)
	);

	if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		$count = isset( $body['count'] ) ? absint( $body['count'] ) : 0;
		set_transient( $transient_key, $count, 15 );
		return new WP_REST_Response( array(
			'count'      => $count,
			'source'     => 'node',
			'webinar_id' => $wid,
		), 200 );
	}

	$db_attendees = wi_get_webinar_users_online_count( $wid );
	$count        = $db_attendees > 0 ? ( $db_attendees + 1 ) : 0;
	set_transient( $transient_key, $count, 15 );
	return new WP_REST_Response( array(
		'count'      => $count,
		'viewers'    => $db_attendees,
		'source'     => 'db',
		'webinar_id' => $wid,
		'note'       => 'Node unreachable',
	), 200 );
}



/**
 * Phase 2f: Prefetch hint for the live room page on TY pages.
 * Helps browsers pre-load the room page so the redirect at countdown=0 feels instant.
 */
function wi_ty_prefetch_room_link() {
	if ( ! isset( $_GET['confirmed'] ) && ! isset( $_GET['thankyou'] ) ) {
		return;
	}
	$lead_id = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '';
	if ( '' === $lead_id ) {
		return;
	}

	$webinar_id = (int) get_query_var( 'webinar_id', 0 );
	if ( $webinar_id < 1 ) {
		$post_id = get_the_ID();
		if ( $post_id > 0 ) {
			$webinar_id = function_exists( 'wi_ty_resolve_campaign_id_for_post' )
				? wi_ty_resolve_campaign_id_for_post( (int) $post_id )
				: absint( get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true ) );
		}
	}
	if ( $webinar_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
		return;
	}

	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	if ( ! is_object( $webinar_data ) ) {
		return;
	}

	$lead = null;
	if ( function_exists( 'webinarignition_get_lead_info' ) ) {
		$lead = webinarignition_get_lead_info( $lead_id, $webinar_data, true );
	}

	$anchor = null;
	if ( class_exists( 'WiEventSchedule' ) && method_exists( 'WiEventSchedule', 'ty_countdown_anchor_unix' ) ) {
		$anchor = WiEventSchedule::ty_countdown_anchor_unix( $webinar_data, $lead );
	}
	if ( ! is_array( $anchor ) || ! isset( $anchor['target'] ) ) {
		return;
	}

	$lead_seconds = (int) apply_filters( 'wi_ty_prefetch_lead_seconds', 30 * MINUTE_IN_SECONDS, $webinar_data, (string) $lead_id );
	if ( $lead_seconds < 60 ) {
		$lead_seconds = 60;
	}

	$seconds_until_start = (int) $anchor['target'] - time();
	if ( $seconds_until_start <= 0 || $seconds_until_start > $lead_seconds ) {
		return;
	}

	$room_url = function_exists( 'wi_url_live_join' )
		? wi_url_live_join( $webinar_data, $lead_id, 'live' )
		: ( function_exists( 'wi_ty_build_live_join_url' ) ? wi_ty_build_live_join_url( $webinar_data, $lead_id ) : '' );
	if ( '' === $room_url ) {
		return;
	}

	echo '<link rel="prefetch" href="' . esc_url( $room_url ) . '" as="document">' . "\n";
}
add_action( 'wp_head', 'wi_ty_prefetch_room_link', 5 );
