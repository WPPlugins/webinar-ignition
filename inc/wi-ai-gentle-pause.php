<?php
/**
 * WI AI Gentle Pause (#A1400-ish — content-finding-phase protection).
 *
 * Tobias 2026-07-31, in his own words: a host who keeps hammering the agent for
 * fifteen minutes straight is usually not "using a lot" — he is stuck, the same
 * way Tobias gets stuck himself, and the fix is distance, not a token counter.
 * This is built now, as requested, and stays OFF by default so it changes
 * nothing until someone deliberately switches it on. While off it only WATCHES
 * and writes a dry-run note to the existing rolling turn log
 * (`wi_agent_turn_log`, see inc/wi-agent-rest.php) so a real threshold can be
 * chosen from real numbers instead of a guess.
 *
 * Nothing here ever discards a draft, a fact, or a conversation. The gate only
 * decides whether the next request goes to the AI relay at all; the host's
 * screen, chat history and in-progress webinar are untouched either way — same
 * contract as the existing capacity/license graceful-degrade bubbles in
 * inc/wi-agent-chat.php (wi_ai_relay_capacity_notice()).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Master switch. Default OFF — see file header. Flip via the filter (or later
 * an admin toggle) once the dry-run numbers below say the threshold is right.
 *
 * @return bool
 */
function wi_ai_gentle_pause_enabled() {
	$enabled = (bool) get_option( 'wi_ai_gentle_pause_enabled', false );
	return (bool) apply_filters( 'wi_ai_gentle_pause_enabled', $enabled );
}

/**
 * Rolling window length. Tobias: "alle fünfzehn Minuten".
 *
 * @return int Seconds.
 */
function wi_ai_gentle_pause_window_seconds() {
	return (int) apply_filters( 'wi_ai_gentle_pause_window_seconds', 15 * MINUTE_IN_SECONDS );
}

/**
 * How many agent chat turns inside the window count as "really, really deep in
 * it". Placeholder until wi_ai_gentle_pause_measure_report() has a week of
 * real dry-run data behind it — deliberately generous so switching this on
 * later does not surprise a normal working session.
 *
 * @return int
 */
function wi_ai_gentle_pause_turn_threshold() {
	return max( 1, (int) apply_filters( 'wi_ai_gentle_pause_turn_threshold', 24 ) );
}

/**
 * Count this host's own agent chat turns inside the rolling window. Scoped to
 * the current user (not the whole site) — the person who needs the break is
 * the one at the keyboard, not every admin on the install.
 *
 * @param int $window_seconds Window length.
 * @return int
 */
function wi_ai_gentle_pause_recent_turn_count( $window_seconds ) {
	if ( ! function_exists( 'wi_agent_turn_log_get' ) ) {
		return 0;
	}
	$window_seconds = max( 1, (int) $window_seconds );
	$cutoff         = time() - $window_seconds;
	$uid            = get_current_user_id();
	$rows           = wi_agent_turn_log_get( wi_agent_turn_log_max_lookback(), 'chat_turn' );
	$count          = 0;
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		if ( isset( $row['ts'] ) && (int) $row['ts'] < $cutoff ) {
			continue;
		}
		if ( $uid > 0 && isset( $row['user'] ) && (int) $row['user'] !== $uid ) {
			continue;
		}
		++$count;
	}
	return $count;
}

/**
 * How far back to read from the rolling log before filtering by window —
 * bounded by the log's own cap (wi_agent_turn_log_max()).
 *
 * @return int
 */
function wi_agent_turn_log_max_lookback() {
	return function_exists( 'wi_agent_turn_log_max' ) ? wi_agent_turn_log_max() : 300;
}

/**
 * Decide whether the next request should pause — and, when the gate is still
 * off, record that it WOULD have paused so the real hit rate is visible
 * before anyone commits to a threshold (Tobias: "sichtbar machen, wen sie
 * getroffen hätte").
 *
 * @return array{would_trigger:bool,active:bool,count:int,threshold:int,window_seconds:int}
 */
function wi_ai_gentle_pause_check() {
	$window    = wi_ai_gentle_pause_window_seconds();
	$threshold = wi_ai_gentle_pause_turn_threshold();
	$count     = wi_ai_gentle_pause_recent_turn_count( $window );
	$would     = ( $count >= $threshold );
	$active    = wi_ai_gentle_pause_enabled();

	if ( $would && function_exists( 'wi_agent_turn_log_add' ) ) {
		// Dedupe: only note once per window per user, so the log does not fill
		// up with the same finding on every following turn.
		$already_noted = wi_ai_gentle_pause_already_noted_this_window( $window );
		if ( ! $already_noted ) {
			wi_agent_turn_log_add(
				$active ? 'gentle_pause_active' : 'gentle_pause_dryrun',
				array(
					'count'          => $count,
					'threshold'      => $threshold,
					'window_seconds' => $window,
				)
			);
		}
	}

	return array(
		'would_trigger'  => $would,
		'active'         => $active,
		'count'          => $count,
		'threshold'      => $threshold,
		'window_seconds' => $window,
	);
}

/**
 * Has this window already produced a gentle-pause note for the current user?
 * Keeps the dry-run log to one entry per fifteen-minute stretch instead of one
 * per turn.
 *
 * @param int $window_seconds Window length.
 * @return bool
 */
function wi_ai_gentle_pause_already_noted_this_window( $window_seconds ) {
	if ( ! function_exists( 'wi_agent_turn_log_get' ) ) {
		return false;
	}
	$cutoff = time() - max( 1, (int) $window_seconds );
	$uid    = get_current_user_id();
	$rows   = array_merge(
		wi_agent_turn_log_get( 10, 'gentle_pause_active' ),
		wi_agent_turn_log_get( 10, 'gentle_pause_dryrun' )
	);
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		if ( isset( $row['ts'] ) && (int) $row['ts'] < $cutoff ) {
			continue;
		}
		if ( $uid > 0 && isset( $row['user'] ) && (int) $row['user'] === $uid ) {
			return true;
		}
	}
	return false;
}

/**
 * The bubble text. English source, warm, no jargon, no token/quota numbers —
 * only the one number the host actually needs (the wait, spelled out, not
 * digits). Wrapped for Loco (webinar-ignition domain), msgctxt admin_marketing
 * per wi-i18n-msgctxt.mdc: this speaks to the host, not a neutral settings row.
 *
 * @return string
 */
function wi_ai_gentle_pause_message() {
	$msg = function_exists( 'wi_i18n_admin_marketing' )
		? wi_i18n_admin_marketing(
			"You've been deep in this a while. That's exactly when a short break helps more than one more try. Step away for fifteen minutes: coffee, fresh air, a stretch. Nothing you've written is lost. When you're back, we'll pick up right where we left off."
		)
		: _x(
			"You've been deep in this a while. That's exactly when a short break helps more than one more try. Step away for fifteen minutes: coffee, fresh air, a stretch. Nothing you've written is lost. When you're back, we'll pick up right where we left off.",
			'admin_marketing',
			'webinar-ignition'
		);
	return (string) apply_filters( 'wi_ai_gentle_pause_message', $msg );
}

/**
 * Read-only summary for Tobias: how often the dry-run (or, once switched on,
 * the real gate) has fired recently, and — separately — a rough shape of what
 * a webinar actually costs to finish, built from the same rolling log. Meant
 * to be called from `wp eval-file` or a debug shell, not rendered in wp-admin
 * yet; the threshold above should move only once these numbers say so.
 *
 * @param int $days Lookback window for the pause-trigger tally.
 * @return array<string,mixed>
 */
function wi_ai_gentle_pause_measure_report( $days = 7 ) {
	$out = array(
		'pause_dryrun_hits' => 0,
		'pause_active_hits' => 0,
		'webinars'          => array(
			'note' => 'grouped by session_id; discovery = turns before the first build/webinar_id',
		),
	);
	if ( ! function_exists( 'wi_agent_turn_log_get' ) ) {
		return $out;
	}
	$cutoff = time() - ( max( 1, (int) $days ) * DAY_IN_SECONDS );

	foreach ( wi_agent_turn_log_get( wi_agent_turn_log_max_lookback(), 'gentle_pause_dryrun' ) as $row ) {
		if ( is_array( $row ) && isset( $row['ts'] ) && (int) $row['ts'] >= $cutoff ) {
			++$out['pause_dryrun_hits'];
		}
	}
	foreach ( wi_agent_turn_log_get( wi_agent_turn_log_max_lookback(), 'gentle_pause_active' ) as $row ) {
		if ( is_array( $row ) && isset( $row['ts'] ) && (int) $row['ts'] >= $cutoff ) {
			++$out['pause_active_hits'];
		}
	}

	// Content-finding-phase shape: group chat_turn rows by session_id, and for
	// each session count the turns before the first one that either has a
	// non-empty 'build' action or an 'webinar_id' > 0 — i.e. before the
	// conversation actually attaches to a webinar. Tobias's "Inhaltsfindungsphase".
	$sessions = array();
	foreach ( wi_agent_turn_log_get( wi_agent_turn_log_max_lookback(), 'chat_turn' ) as $row ) {
		if ( ! is_array( $row ) || empty( $row['session_id'] ) || empty( $row['ts'] ) || (int) $row['ts'] < $cutoff ) {
			continue;
		}
		$sid = (string) $row['session_id'];
		if ( ! isset( $sessions[ $sid ] ) ) {
			$sessions[ $sid ] = array(
				'turns'            => 0,
				'discovery_turns'  => 0,
				'discovery_closed' => false,
				'in_tok'           => 0,
				'out_tok'          => 0,
			);
		}
		$data                             = isset( $row['data'] ) && is_array( $row['data'] ) ? $row['data'] : array();
		++$sessions[ $sid ]['turns'];
		$sessions[ $sid ]['in_tok']      += isset( $data['in_tok'] ) ? (int) $data['in_tok'] : 0;
		$sessions[ $sid ]['out_tok']     += isset( $data['out_tok'] ) ? (int) $data['out_tok'] : 0;
		$attached = ( ! empty( $data['build'] ) ) || ( ! empty( $data['webinar_id'] ) );
		if ( ! $sessions[ $sid ]['discovery_closed'] ) {
			if ( $attached ) {
				$sessions[ $sid ]['discovery_closed'] = true;
			} else {
				++$sessions[ $sid ]['discovery_turns'];
			}
		}
	}
	$out['webinars']['sessions_seen'] = count( $sessions );
	$out['webinars']['detail']        = array_slice( $sessions, 0, 50, true );
	return $out;
}
