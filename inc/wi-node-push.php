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
 * JSON body for /cta-updated (includes webinar_id for room-scoped clients).
 *
 * @param int                  $webinar_id Webinar id.
 * @param array<string,mixed> $extra      Extra keys (action, title, …).
 * @return array<string,mixed>
 */
function wi_node_cta_broadcast_body( $webinar_id, $extra = array() ) {
	$wid = absint( $webinar_id );
	return array_merge(
		array(
			'id'         => 'webinarID-' . $wid,
			'webinar_id' => (string) $wid,
			'site'       => site_url(),
			'timestamp'  => current_time( 'c' ),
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
			'ts'         => time(),
		),
		is_array( $extra ) ? $extra : array()
	);
	$body = wp_json_encode( $payload );

	wp_remote_post(
		wi_node_get_wi_signal_url(),
		array(
			'method'      => 'POST',
			'headers'     => array( 'Content-Type' => 'application/json' ),
			'body'        => $body,
			'timeout'     => 3,
			'blocking'    => false,
			'data_format' => 'body',
		)
	);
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
function wi_node_push_live_qa_visibility_signal( $webinar_id, $visible ) {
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
			'headers'     => array( 'Content-Type' => 'application/json' ),
			'body'        => wp_json_encode(
				array(
					'kind'            => 'questions_refresh',
					'webinar_id'      => (string) $wid,
					'live_qa_visible' => (bool) $visible,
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
	wi_node_push_live_qa_visibility_cta_compat_signal( $wid, $visible );
	return true;
}

/**
 * Compatibility path: the current Fly relay reliably broadcasts /cta-updated.
 * Send the same visibility hint there so live-room tabs update without reload.
 *
 * @param int  $webinar_id Webinar campaign id.
 * @param bool $visible    Whether the live Q&A tab should be visible.
 */
function wi_node_push_live_qa_visibility_cta_compat_signal( $webinar_id, $visible ) {
	$wid = absint( $webinar_id );
	if ( $wid < 1 ) {
		return;
	}

	wp_remote_post(
		wi_node_get_cta_updated_url(),
		array(
			'method'      => 'POST',
			'headers'     => array( 'Content-Type' => 'application/json' ),
			'body'        => wp_json_encode(
				wi_node_cta_broadcast_body(
					$wid,
					array(
						'kind'            => 'questions_refresh',
						'live_qa_visible' => (bool) $visible,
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
			'headers'     => array( 'Content-Type' => 'application/json' ),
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

	$response = wp_remote_get(
		wi_node_get_health_url(),
		array(
			'timeout'     => 2,
			'redirection' => 1,
			'headers'     => array(
				'Accept' => 'application/json',
			),
		)
	);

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
	$extra = array();
	if ( ! empty( $data['email'] ) ) {
		$lead_hash = wi_node_get_lead_hash( $data['email'] );
		if ( '' !== $lead_hash ) {
			$extra['scope']     = 'lead';
			$extra['lead_hash'] = $lead_hash;
		}
	}
	wi_node_push_questions_signal( (int) $data['app_id'], $extra );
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
	update_option( 'webinarignition_live_qa_visible_' . $webinar_id, $visible ? 1 : 0, false );

	$result = wi_node_push_live_qa_visibility_signal( $webinar_id, $visible );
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
			'headers'     => array( 'Content-Type' => 'application/json' ),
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
