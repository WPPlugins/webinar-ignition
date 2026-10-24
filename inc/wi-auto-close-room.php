<?php
/**
 * Server-side auto-close webinar room (live fixed-date campaigns, after scheduled end).
 *
 * Rule (Tobias 2026-09-08, B2 / 2026-09-29): a live webinar must not stay "on air" forever.
 * Once the planned end (start + duration) has passed, close the room — but never while an
 * admin/host is still in it. When the host heartbeat has been quiet for its whole window, the
 * room closes.
 *
 * ONE presence channel keeps a room open (Tobias 2026-09-29, correcting the fix of the same day):
 *   Admin/host heartbeat (transient): the host's live console / room preview sends a beat to
 *   REST /wi/v1/admin-presence while it is open. wi_admin_presence_maybe_enqueue() ships a tiny
 *   dedicated asset (assets/wi-admin-presence.js) to the live console and the admin room preview
 *   on every install, localized only for logged-in users with live-console access. No 100ms
 *   dependency. Only this holds a room open: "Nur Administratoren und Hosts halten den Raum
 *   offen." A participant who leaves his browser window open does NOT (a webinar ends with its
 *   time).
 *
 * Why there is no participant channel (history of the two channels):
 *   2026-09-08 (B2): only the heartbeat existed, window 120 s = exactly 2 beats of 60 s. One
 *   throttled/missed beat plus tick drift was enough to shut a room under a host who was sitting
 *   in front of it (measured: last beat 14:24:49, tick 14:27:09 = 140 s — 20 s over the window;
 *   live campaign, wi_auto_closed_after_end_77).
 *   2026-09-29 first fix: the window was widened to 360 s AND a second channel was added that
 *   counted EVERY participant/lead row of wp_webinarignition_users_online as presence. That was
 *   too broad — one forgotten participant tab held the room open forever.
 *   2026-09-29 correction (this version): the participant channel is no longer part of any close
 *   decision; the wide 360 s host window stays (it is what saves the room when a single beat is
 *   throttled away).
 *
 * A host row cannot safely be told apart from a participant row in that table (checked, not
 * guessed): wp_webinarignition_users_online has only app_id/dt/IP/lead_id — no role column. Host
 * previews use the sentinel lead_id 11111, but lead ids are AUTO_INCREMENT row ids of
 * webinarignition_leads, so a real registrant can carry the same number; and a host who opens his
 * room through a normal participant link writes an ordinary registrant row. Guessing would risk
 * exactly the wrong close, so the channel is dropped as a guard (AGENTS.md: nicht raten).
 *
 * The participant count is still read at close time FOR THE LOG ONLY: it is evidence of what was
 * on screen, never a reason to keep a room open (the log line is what made the incident
 * searchable).
 *
 * Evergreen/auto, countdown phase, replay and before-end are untouched. Sandbox campaigns
 * are never auto-closed.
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
 * 6 minutes, deliberately longer than the 5-minute tick grid (wi_auto_close_tick) and 6x the
 * 60 s beat of assets/wi-admin-presence.js. The number is the answer to "how long may the beat
 * be silent before we may close?":
 *
 *  - A hidden tab does not stop the beat, but it slows it down: Chrome/Edge intensive
 *    throttling lets hidden timers run at most once per minute, so a 60 s interval stretches
 *    to ~60–120 s. macOS App Nap can swallow a whole beat. So one lost beat is normal, and
 *    the window must never be only 2 beats (that was the 120 s that failed).
 *  - The window must be LARGER than the tick grid: ticks land every 300 s, and a stamp is only
 *    ever as fresh as the last beat. With window > 300 s a beat that lands anywhere inside the
 *    tick cycle is still inside the window at the next tick (plus 60 s of slack for clock
 *    skew and slow cron), so no tick can fall into a gap between two beats.
 *  - Cost of the size: after the host really leaves, the room closes on the first tick after
 *    the window — at most one extra tick (end + ~11 min worst case). Nothing else can keep the
 *    room open: participants do not (see the file header).
 *
 * @return int
 */
function wi_auto_close_admin_presence_ttl() {
	return (int) apply_filters( 'wi_auto_close_admin_presence_ttl', 6 * MINUTE_IN_SECONDS );
}

/**
 * How many seconds back the participant count is measured for the CLOSE LOG (evidence only).
 *
 * #FUND-window (2026-09-29, measured on the demo): the value used to be 3 minutes — a window the
 * presence table can never hold. Two places delete from that table: the room's own presence call
 * (wi_get_webinar_users_online_count(), inc/wi-node-push.php — "last 60s", purges on every call)
 * and the console's participant poll (inc/callback3.php, "strtotime('-10 seconds')"). A row can
 * therefore never be older than 60 s, and after a console poll not older than 10 s. The measured
 * life of a row: written on the participant's tick (throttled to 25 s per lead in the browser,
 * inc/callback.php track_presence), usually deleted by the next console poll.
 *
 * The window is now the WIDEST life a row can have (60 s) — the same number the table's own purge
 * uses — so the count never claims more than what can be in the table. It is still a LOWER BOUND,
 * never a head count: a console poll may have deleted a tick 11 s ago, and nothing in the table
 * tells us it ever existed. The log line says so in words.
 *
 * This number still guards NOTHING — it only decides how much of the presence table the log line
 * looks at when a room closes. Participants never keep a room open (file header).
 *
 * Read-only on purpose: this window is evaluated from cron, and cron must not delete rows out of
 * the presence table.
 *
 * @return int
 */
function wi_auto_close_lead_presence_ttl() {
	return (int) apply_filters( 'wi_auto_close_lead_presence_ttl', 60 );
}

/**
 * How many distinct participants/leads were seen in the room within the log window.
 *
 * EVIDENCE ONLY — the result goes into the close log and is never used to decide whether a room
 * may close. Participants do not hold a room open (Tobias 2026-09-29); only the admin/host
 * heartbeat does. Do not wire this back into a guard: the table has no role column, so a host
 * row and a participant row cannot be told apart safely (file header).
 *
 * Same table, same lead rule and same UTC timestamp format as
 * wi_get_webinar_users_online_count() (inc/wi-node-push.php), but with its own window and
 * without the destructive purge: a cron guard must only read.
 *
 * @param int $webinar_id Campaign id.
 * @return int Distinct leads; 0 when nobody (or no presence table) is there.
 */
function wi_auto_close_lead_presence_count( $webinar_id ) {
	global $wpdb;
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id < 1 ) {
		return 0;
	}
	$table = $wpdb->prefix . 'webinarignition_users_online';
	// One tick walks every campaign, so the table check is done once per request, not once per
	// campaign. A fresh or older install may not have the presence table yet — then the log simply
	// shows 0 and the heartbeat (the only guard) decides, exactly like before.
	static $wi_table_exists = null;
	if ( null === $wi_table_exists ) {
		$wi_table_exists = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	}
	if ( ! $wi_table_exists ) {
		return 0;
	}
	$cutoff = gmdate( 'Y-m-d H:i:s', time() - wi_auto_close_lead_presence_ttl() );
	$count  = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(DISTINCT lead_id) FROM `{$table}` WHERE app_id = %d AND lead_id IS NOT NULL AND lead_id != 0 AND lead_id != '0' AND dt >= %s",
			$webinar_id,
			$cutoff
		)
	);
	return max( 0, (int) $count );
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
	// Store the stamp longer than the window it feeds: the window check compares the stamp
	// against "now" itself, so a longer transient only prevents the evidence from vanishing
	// before the window has run out (a tick just past the boundary must still see it).
	set_transient( wi_auto_close_admin_presence_key( $webinar_id ), time(), wi_auto_close_admin_presence_ttl() + 5 * MINUTE_IN_SECONDS );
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
 * Atomically close a live webinar room once the end has passed and no admin/host is present.
 *
 * "Nobody present" = the host heartbeat is older than its window. Nothing else closes a room,
 * and nothing else keeps it open: a participant who leaves his browser window open does not
 * hold the room (Tobias 2026-09-29).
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

	// Presence guard: admin/host heartbeat (REST /wi/v1/admin-presence, beat every 60 s), gated to
	// logged-in live-console holders. This is the ONLY thing that keeps a room open. As long as a
	// beat was seen within the (wide) window, wait.
	$stamp         = get_transient( wi_auto_close_admin_presence_key( $webinar_id ) );
	$admin_age     = is_numeric( $stamp ) ? ( $now - (int) $stamp ) : -1;
	$admin_window  = wi_auto_close_admin_presence_ttl();
	$admin_present = ( $admin_age >= 0 && $admin_age <= $admin_window );

	if ( $admin_present ) {
		return array(
			'success'             => true,
			'closed'              => false,
			'reason'              => 'admin_present',
			'admin_age'           => $admin_age,
			'admin_online'        => 1,
			'participants_online' => 0,
			'end_unix'            => $end,
		);
	}

	// No admin/host -> the room may close. The line below is measured only so the log can say who
	// was still on screen; it never keeps the room open (participants do not hold a room: a webinar
	// ends with its time). See the file header for why this table cannot tell a host from a
	// participant safely.
	$participants_online = wi_auto_close_lead_presence_count( $webinar_id );

	return wi_auto_close_set_closed(
		$webinar_id,
		$webinar_data,
		$source,
		array(
			'end_unix'            => $end,
			'admin_age'           => $admin_age,
			'participants_online' => $participants_online,
		)
	);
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
 * @param array  $context     Evidence at close time: end_unix, admin_age, participants_online
 *                            (the participant number is logged only — it never guards).
 * @return array
 */
function wi_auto_close_set_closed( $webinar_id, $webinar_data, $source, $context = array() ) {
	$webinar_id = absint( $webinar_id );
	$old_switch = isset( $webinar_data->webinar_switch ) ? (string) $webinar_data->webinar_switch : '';
	$webinar_data->webinar_switch = 'closed';
	update_option( 'webinarignition_campaign_' . $webinar_id, $webinar_data );

	// One line per close, so "why did the room shut down?" is answerable afterwards. Before
	// this the auto-close wrote nothing at all and the incident (live campaign, host sitting in
	// front of it) had to be reconstructed from timestamps. Reason + presence state + planned end
	// are the three things needed to tell a correct close from a wrong one. participants_online is
	// evidence of what was on screen; it is NOT a guard (participants never hold a room open).
	$admin_age           = isset( $context['admin_age'] ) ? (int) $context['admin_age'] : -1;
	$participants_online = isset( $context['participants_online'] ) ? (int) $context['participants_online'] : 0;
	$end_unix            = isset( $context['end_unix'] ) ? (int) $context['end_unix'] : 0;
	$wi_close_detail     = sprintf(
		'auto-close after end | campaign %1$d | source %2$s | planned end %3$s UTC | now %4$s UTC | host heartbeat: %5$s (host window %6$ds, only guard) | participants online: %7$d (a LOWER BOUND, evidence only: the presence table holds no tick older than %8$ds — it is purged at %8$ds by the room\'s own presence call and at 10s by the console poll)',
		$webinar_id,
		(string) $source,
		$end_unix > 0 ? gmdate( 'Y-m-d H:i:s', $end_unix ) : 'unknown',
		gmdate( 'Y-m-d H:i:s', time() ),
		$admin_age >= 0 ? sprintf( '%ds ago', $admin_age ) : 'no beat seen',
		wi_auto_close_admin_presence_ttl(),
		$participants_online,
		wi_auto_close_lead_presence_ttl()
	);
	error_log( '[WI_AUTO_CLOSE] ' . $wi_close_detail ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- deliberate: server-side proof of every automatic room close.
	if ( class_exists( 'WebinarIgnition_Logs' ) ) {
		WebinarIgnition_Logs::add( $wi_close_detail, $webinar_id, WebinarIgnition_Logs::NOTICE );
	}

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

/**
 * Template-independent host beat: enqueue the admin-presence beat on ANY front-end page a
 * logged-in live-console holder opens for a resolvable campaign.
 *
 * WHY THIS EXISTS (#A-HOSTBEAT, Tobias 2026-09-29 — the §4 rest, measured on the staging):
 * The two existing call sites (inc/lp/webinar-modern.php and inc/lp/console/index.php) only run
 * when the ROOM renders through the standalone template. Measured on campaign 99519 / page 10877:
 * wi_page_render_plan() resolved to `pipeline=blocks renderer=theme reason=native_blocks`, i.e. the
 * room was rendered by the THEME (Gutenberg page), and the beat never reached the page — proven by
 * an empty presence transient while a logged-in admin sat in that very room. A room that is due
 * would then have closed under the host (exactly the incident §4 describes).
 *
 * The decision is made by CONTEXT, not by which template happened to render:
 *   - front-end request, not admin, not cron/REST,
 *   - logged in, and wi_user_can_access_live_console() says yes for the resolved campaign
 *     (manage_options / listed webinarignition_host / webinarignition_support),
 *   - the campaign is live, not evergreen/auto, not sandbox — the same guards the close uses,
 *     so the beat is never shipped for a room that can never auto-close.
 * wi_admin_presence_maybe_enqueue() stays authoritative for the host check and localization, so
 * there is still exactly ONE place that registers/localizes the beat (idempotent: wp_enqueue_script
 * and wp_localize_script both overwrite).
 *
 * @return void
 */
function wi_admin_presence_enqueue_for_current_page() {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	if ( ! is_user_logged_in() || ! is_singular() ) {
		return;
	}
	$post_id = get_queried_object_id();
	if ( $post_id < 1 || ! function_exists( 'wi_page_render_plan_resolve_campaign_id' ) ) {
		return;
	}
	$campaign_id = (int) wi_page_render_plan_resolve_campaign_id( $post_id );
	if ( $campaign_id < 1 ) {
		return;
	}
	$webinar_data = get_option( 'webinarignition_campaign_' . $campaign_id );
	if ( ! is_object( $webinar_data ) ) {
		return;
	}
	// Only a live room can ever auto-close; never ship the beat for evergreen/auto/sandbox.
	if ( 'live' !== (string) ( $webinar_data->webinar_switch ?? '' ) ) {
		return;
	}
	if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
		return;
	}
	if ( function_exists( 'wi_webinar_sandbox_is_active' ) && wi_webinar_sandbox_is_active( $webinar_data ) ) {
		return;
	}
	// Idempotent: the room/console templates may already have enqueued it for this request.
	wi_admin_presence_maybe_enqueue( $webinar_data );
}
add_action( 'wp_enqueue_scripts', 'wi_admin_presence_enqueue_for_current_page', 20 );
