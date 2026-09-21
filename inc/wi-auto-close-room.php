<?php
/**
 * Server-side auto-close webinar room (live fixed-date campaigns, after scheduled end).
 *
 * Rule (Tobias 2026-09-08, B2): a live webinar must not stay "on air" forever. Once the
 * planned end (start + duration) has passed, close the room — but never while an admin/host
 * is still in it. When the last admin signal disappears, close 2 minutes later.
 *
 * Admin presence = WI-owned signals only (Option A): the host's live console / room preview
 * sends a heartbeat to REST /wi/v1/admin-presence while it is open. The beat is independent
 * of the staging-only interactive prompter gate: wi_admin_presence_maybe_enqueue() ships a
 * tiny dedicated asset (assets/wi-admin-presence.js) to the live console and the admin room
 * preview on every install, localized only for logged-in users with live-console access.
 * No 100ms dependency. Evergreen/auto, countdown phase, replay and before-end are
 * untouched. Sandbox campaigns are never auto-closed.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Transient key holding the last unix time an admin/host was in the live room.
 *
 * @param int $webinar_id Campaign id.
 * @return string
 */
function wi_auto_close_admin_presence_key( $webinar_id ) {
	$site_key = function_exists( 'wi_node_get_site_key' ) ? wi_node_get_site_key() : '';
	return 'wi_admin_presence_' . $site_key . '_' . absint( $webinar_id );
}

/**
 * How many seconds a fresh admin-presence stamp keeps the room open after the end.
 *
 * @return int
 */
function wi_auto_close_admin_presence_ttl() {
	return (int) apply_filters( 'wi_auto_close_admin_presence_ttl', 2 * MINUTE_IN_SECONDS );
}

/**
 * REST callback: stamp admin presence while the host console / room preview is open.
 *
 * @param WP_REST_Request $request Request (webinar_id + _wpnonce=wp_rest).
 * @return WP_REST_Response
 */
function wi_auto_close_rest_admin_presence( $request ) {
	$webinar_id = absint( $request->get_param( 'webinar_id' ) );
	if ( $webinar_id < 1 ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'webinar_id required' ), 400 );
	}
	$nonce = (string) $request->get_param( '_wpnonce' );
	if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'invalid nonce' ), 403 );
	}
	// Same beat, second job: the host is demonstrably still here, so extend his login
	// instead of letting it expire in the middle of his own live webinar. The permission
	// callback already limited this to logged-in live-console holders.
	if ( function_exists( 'wi_session_keepalive_touch' ) ) {
		wi_session_keepalive_touch();
	}
	set_transient( wi_auto_close_admin_presence_key( $webinar_id ), time(), 5 * MINUTE_IN_SECONDS );
	return new WP_REST_Response( array( 'ok' => true ), 200 );
}

/**
 * REST permission: only the live-console audience may hold a room open.
 *
 * Mirrors wi_user_can_access_live_console() (inc/wi-frontend-functions.php): WP admins
 * (manage_options), the webinarignition_host role listed for this campaign and the
 * webinarignition_support role. A plain editor (edit_published_pages alone) can never
 * keep a room from closing (B2 R2, Pruefer Punkt 3: "NUR user_role=admin"). When the
 * campaign cannot be resolved the strictest gate applies (manage_options only).
 *
 * @param WP_REST_Request $request Request (webinar_id).
 * @return bool
 */
function wi_auto_close_rest_admin_presence_permission( $request ) {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	$webinar_id = absint( $request->get_param( 'webinar_id' ) );
	if ( $webinar_id > 0 && function_exists( 'wi_user_can_access_live_console' ) ) {
		$webinar_data = get_option( 'webinarignition_campaign_' . $webinar_id );
		if ( is_object( $webinar_data ) ) {
			return (bool) wi_user_can_access_live_console( $webinar_data );
		}
	}
	return current_user_can( 'manage_options' );
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'wi/v1',
			'/admin-presence',
			array(
				'methods'             => 'POST',
				'callback'            => 'wi_auto_close_rest_admin_presence',
				'permission_callback' => 'wi_auto_close_rest_admin_presence_permission',
			)
		);
	}
);

/**
 * Planned end (start + duration) of a live fixed-date webinar, in unix seconds.
 *
 * Uses the same authoritative schedule as the countdown/elapsed logic
 * (WiEventSchedule::from_campaign_live) plus the campaign's stored duration in minutes.
 *
 * @param object $webinar_data Campaign option object.
 * @return int End unix timestamp, or 0 when it cannot be determined.
 */
function wi_auto_close_live_end_unix( $webinar_data ) {
	if ( ! is_object( $webinar_data ) || ! class_exists( 'WiEventSchedule' ) ) {
		return 0;
	}
	$start = WiEventSchedule::from_campaign_live( $webinar_data );
	if ( ! $start ) {
		return 0;
	}
	$duration = isset( $webinar_data->webinar_start_duration ) ? absint( $webinar_data->webinar_start_duration ) : 0;
	if ( $duration < 1 ) {
		$duration = 60; // Same default as WiEventSchedule::prepare_live_event().
	}
	return (int) $start->getTimestamp() + ( $duration * 60 );
}

/**
 * Atomically close a live webinar room once the end has passed and no admin is present.
 *
 * @param int    $webinar_id Campaign id.
 * @param string $source     wp_cron|rest|inline.
 * @return array{success:bool,closed:bool,reason?:string,current?:string,source?:string}
 */
function wi_maybe_auto_close_webinar_room( $webinar_id, $source = 'wp_cron' ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id < 1 ) {
		return array( 'success' => false, 'closed' => false );
	}
	$webinar_data = get_option( 'webinarignition_campaign_' . $webinar_id );
	if ( ! is_object( $webinar_data ) ) {
		return array( 'success' => false, 'closed' => false );
	}

	// Only a live room is eligible.
	if ( 'live' !== (string) ( $webinar_data->webinar_switch ?? '' ) ) {
		return array( 'success' => true, 'closed' => false, 'reason' => 'not_live', 'current' => (string) ( $webinar_data->webinar_switch ?? '' ) );
	}

	// Evergreen/auto rooms are never auto-closed.
	if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
		return array( 'success' => true, 'closed' => false, 'reason' => 'auto' );
	}

	// Sandbox = staging test artefact; never auto-close (and never collide with its rewound timing).
	if ( function_exists( 'wi_webinar_sandbox_is_active' ) && wi_webinar_sandbox_is_active( $webinar_data ) ) {
		return array( 'success' => true, 'closed' => false, 'reason' => 'sandbox' );
	}

	$end = wi_auto_close_live_end_unix( $webinar_data );
	if ( $end < 1 ) {
		return array( 'success' => true, 'closed' => false, 'reason' => 'no_end_time' );
	}

	$now = time();
	if ( $now < $end ) {
		return array( 'success' => true, 'closed' => false, 'reason' => 'not_due', 'end_unix' => $end );
	}

	// Presence guard: as long as an admin/host signal was seen within the TTL, wait.
	$stamp = get_transient( wi_auto_close_admin_presence_key( $webinar_id ) );
	if ( is_numeric( $stamp ) && ( $now - (int) $stamp ) <= wi_auto_close_admin_presence_ttl() ) {
		return array( 'success' => true, 'closed' => false, 'reason' => 'admin_present' );
	}

	return wi_auto_close_set_closed( $webinar_id, $webinar_data, $source );
}

/**
 * Apply the "closed" master switch so the existing over/closed participant paths fire.
 *
 * Mirrors the master-switch AJAX (inc/callback.php) without imposing the watch-limit
 * two-hour reopen lock — this is a scheduled end, not a plan budget.
 *
 * @param int    $webinar_id Campaign id.
 * @param object $webinar_data Campaign option object.
 * @param string $source      Trigger source.
 * @return array
 */
function wi_auto_close_set_closed( $webinar_id, $webinar_data, $source ) {
	$webinar_id = absint( $webinar_id );
	$old_switch = isset( $webinar_data->webinar_switch ) ? (string) $webinar_data->webinar_switch : '';
	$webinar_data->webinar_switch = 'closed';
	update_option( 'webinarignition_campaign_' . $webinar_id, $webinar_data );

	// Keep the room clock bookkeeping consistent (watch-limit plans stop counting on close;
	// plans without a room clock no-op here, exactly like the master-switch AJAX).
	if ( function_exists( 'wi_live_room_clock_on_switch' ) ) {
		wi_live_room_clock_on_switch( $webinar_id, 'closed', $old_switch );
	}

	// Tell the realtime relay / participants that the broadcast ended.
	if ( function_exists( 'wi_node_push_master_switch_signal' ) ) {
		wi_node_push_master_switch_signal( $webinar_id, 'closed' );
	}
	if ( function_exists( 'wi_webinar_broadcast_status_to_node' ) ) {
		wi_webinar_broadcast_status_to_node( (string) $webinar_id, 'closed', $webinar_data );
	}

	update_option( 'wi_auto_closed_after_end_' . $webinar_id, time(), false );

	return array( 'success' => true, 'closed' => true, 'source' => $source );
}

/**
 * All campaign ids present in the options table.
 *
 * @return int[]
 */
function wi_auto_close_campaign_ids() {
	global $wpdb;
	$rows = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", 'webinarignition_campaign_%' ) );
	$ids  = array();
	foreach ( (array) $rows as $option_name ) {
		if ( preg_match( '/^webinarignition_campaign_(\d+)$/', (string) $option_name, $m ) ) {
			$ids[] = (int) $m[1];
		}
	}
	return array_values( array_unique( array_filter( $ids ) ) );
}

/**
 * Recurring tick: scan live campaigns once per interval and close any that are due.
 *
 * @return void
 */
function wi_auto_close_room_tick() {
	foreach ( wi_auto_close_campaign_ids() as $webinar_id ) {
		wi_maybe_auto_close_webinar_room( $webinar_id, 'wp_cron' );
	}
}
add_action( 'wi_auto_close_room_tick', 'wi_auto_close_room_tick' );

add_filter(
	'cron_schedules',
	function ( $schedules ) {
		if ( ! isset( $schedules['wi_auto_close_tick'] ) ) {
			$schedules['wi_auto_close_tick'] = array(
				'interval' => 5 * MINUTE_IN_SECONDS,
				'display'  => 'Every 5 minutes (WI live auto-close)',
			);
		}
		return $schedules;
	}
);

add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'wi_auto_close_room_tick' ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'wi_auto_close_tick', 'wi_auto_close_room_tick' );
		}
	},
	20
);

/**
 * Enqueue the tiny admin-presence heartbeat for host surfaces of a campaign.
 *
 * B2 R2 (Pruefer-Blocker): the auto-close cron runs on every install, so the
 * "never close while an admin/host is still in the room" signal must work there too —
 * it must NOT depend on the staging-only interactive prompter gate
 * (wi_interactive_webinar_enabled()/wi_interactive_prompter_prepare()).
 *
 * This enqueues a prompter-independent beat (assets/wi-admin-presence.js, open + every 60s)
 * on the two surfaces a host operates from: the live console and the admin room preview.
 * Localized only for logged-in users who may open the live console for this campaign
 * (wi_user_can_access_live_console, same audience the REST permission above accepts) —
 * participants, visitors and plain editors never receive the URL/nonce.
 *
 * @param object $webinar_data Campaign object.
 * @return void
 */
function wi_admin_presence_maybe_enqueue( $webinar_data ) {
	if ( ! is_user_logged_in() ) {
		return;
	}
	if ( ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
		return;
	}
	if ( function_exists( 'wi_user_can_access_live_console' ) ) {
		if ( ! wi_user_can_access_live_console( $webinar_data ) ) {
			return;
		}
	} elseif ( ! current_user_can( 'manage_options' ) ) {
		// Defensive fallback when the frontend console-access helper is not loaded yet.
		return;
	}

	// This function only runs on the two host surfaces (room + console) and only for a
	// logged-in live-console holder, so this is the right moment to also extend the login
	// before the host settles in. The 60 s beat repeats it while the surface stays open.
	if ( function_exists( 'wi_session_keepalive_touch' ) ) {
		wi_session_keepalive_touch();
	}

	$wi_handle = 'wi-admin-presence';
	if ( ! wp_script_is( $wi_handle, 'registered' ) ) {
		wp_register_script(
			$wi_handle,
			WEBINARIGNITION_URL . 'assets/wi-admin-presence.js',
			array(),
			defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1',
			true
		);
	}
	wp_enqueue_script( $wi_handle );
	wp_localize_script(
		$wi_handle,
		'WI_ADMIN_PRESENCE',
		array(
			'url'        => esc_url_raw( rest_url( 'wi/v1/admin-presence' ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'webinar_id' => (int) $webinar_data->id,
		)
	);
}
