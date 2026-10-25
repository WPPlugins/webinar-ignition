<?php
/**
 * WebinarIgnition usage insights — session queue, idle flush, early flush.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether session batching is active (default on).
 *
 * @return bool
 */
function wi_usage_insights_session_batch_enabled() {
	if ( defined( 'WI_USAGE_INSIGHTS_SESSION_BATCH' ) && ! WI_USAGE_INSIGHTS_SESSION_BATCH ) {
		return false;
	}

	return true;
}

/**
 * Sliding idle seconds before session flush (default 45 min).
 *
 * @return int
 */
function wi_usage_insights_session_idle_seconds() {
	$seconds = 45 * MINUTE_IN_SECONDS;
	return (int) apply_filters( 'wi_usage_insights_session_idle_seconds', $seconds );
}

/**
 * Events that trigger immediate session flush.
 *
 * @return string[]
 */
function wi_usage_insights_early_flush_events() {
	$events = array(
		'live_started',
		'evergreen_activated',
		'checklist_completed',
	);

	return (array) apply_filters( 'wi_usage_insights_early_flush_events', $events );
}

/**
 * Checklist step id to display number (GH statistics).
 *
 * @param string $step_id Step key.
 * @return int
 */
function wi_usage_insights_checklist_step_number( $step_id ) {
	$map = array(
		'registration'        => 1,
		'thankyou'            => 2,
		'video'               => 3,
		'emails'              => 4,
		'lead_transfer'       => 5,
		'preflight'           => 6,
		'participant_journey' => 7,
	);

	$step_id = sanitize_key( (string) $step_id );

	return isset( $map[ $step_id ] ) ? (int) $map[ $step_id ] : 0;
}

/**
 * Required checklist step ids (excludes optional lead_transfer).
 *
 * @return string[]
 */
function wi_usage_insights_checklist_required_step_ids() {
	$ids = array(
		'registration',
		'thankyou',
		'video',
		'emails',
		'preflight',
		'participant_journey',
	);

	if ( ! function_exists( 'wi_preflight_enabled' ) || ! wi_preflight_enabled() ) {
		$ids = array_values( array_diff( $ids, array( 'preflight' ) ) );
	}

	return $ids;
}

/**
 * Checklist progress snapshot for a campaign.
 *
 * @param int $campaign_id Campaign ID.
 * @return array<string, mixed>
 */
function wi_usage_insights_checklist_snapshot( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	$snapshot    = array(
		'campaign_id'          => $campaign_id,
		'webinar_sequence'     => 0,
		'required_done'        => 0,
		'required_total'       => 0,
		'done_step_numbers'    => array(),
		'missing_step_numbers' => array(),
		'done_step_ids'        => array(),
		'missing_step_ids'     => array(),
		'preflight_score'      => null,
		'is_complete'          => false,
	);

	if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
		return $snapshot;
	}

	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
	if ( ! is_object( $webinar_data ) || ! function_exists( 'wi_setup_checklist_get_items' ) ) {
		return $snapshot;
	}

	$manual_done = function_exists( 'wi_setup_checklist_get_manual_done' )
		? wi_setup_checklist_get_manual_done( $campaign_id )
		: array();
	$required    = wi_usage_insights_checklist_required_step_ids();

	$snapshot['required_total']   = count( $required );
	$snapshot['webinar_sequence'] = (int) get_option( 'wi_usage_insights_webinar_count', 0 );

	if ( function_exists( 'wi_setup_checklist_preflight_score' ) ) {
		$snapshot['preflight_score'] = wi_setup_checklist_preflight_score( $campaign_id );
	}

	foreach ( $required as $step_id ) {
		$done = function_exists( 'wi_setup_checklist_item_is_done' )
			&& wi_setup_checklist_item_is_done( $step_id, $manual_done, $webinar_data );
		$num  = wi_usage_insights_checklist_step_number( $step_id );
		if ( $done ) {
			++$snapshot['required_done'];
			if ( $num > 0 ) {
				$snapshot['done_step_numbers'][] = $num;
			}
			$snapshot['done_step_ids'][] = $step_id;
		} else {
			if ( $num > 0 ) {
				$snapshot['missing_step_numbers'][] = $num;
			}
			$snapshot['missing_step_ids'][] = $step_id;
		}
	}

	$snapshot['is_complete'] = $snapshot['required_total'] > 0
		&& $snapshot['required_done'] >= $snapshot['required_total'];

	return $snapshot;
}

/**
 * Session option key for a user.
 *
 * @param int $user_id User ID.
 * @return string
 */
function wi_usage_insights_session_option_key( $user_id ) {
	return 'wi_usage_insights_session_' . absint( $user_id );
}

/**
 * Load session queue for user.
 *
 * @param int $user_id User ID.
 * @return array<string, mixed>
 */
function wi_usage_insights_session_load( $user_id ) {
	$user_id = absint( $user_id );
	if ( $user_id < 1 ) {
		return array();
	}

	$data = get_option( wi_usage_insights_session_option_key( $user_id ), array() );

	return is_array( $data ) ? $data : array();
}

/**
 * Persist session queue.
 *
 * @param int                  $user_id User ID.
 * @param array<string, mixed> $data    Session data.
 */
function wi_usage_insights_session_save( $user_id, array $data ) {
	$user_id = absint( $user_id );
	if ( $user_id < 1 ) {
		return;
	}

	update_option( wi_usage_insights_session_option_key( $user_id ), $data, false );
}

/**
 * Clear session queue and idle timer.
 *
 * @param int $user_id User ID.
 */
function wi_usage_insights_session_clear( $user_id ) {
	$user_id = absint( $user_id );
	if ( $user_id < 1 ) {
		return;
	}

	delete_option( wi_usage_insights_session_option_key( $user_id ) );

	$timestamp = wp_next_scheduled( 'wi_usage_insights_flush_session', array( $user_id ) );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'wi_usage_insights_flush_session', array( $user_id ) );
	}
}

/**
 * Dedupe key for a queued event.
 *
 * @param string               $event Event type.
 * @param array<string, mixed> $props Event props.
 * @return string
 */
function wi_usage_insights_session_dedupe_key( $event, array $props ) {
	if ( 'dashboard_opened' === $event ) {
		return 'dashboard_opened';
	}

	$campaign_id = isset( $props['campaign_id'] ) ? absint( $props['campaign_id'] ) : 0;
	if ( 'checklist_step_done' === $event && ! empty( $props['step_id'] ) ) {
		return 'checklist_step_done:' . $campaign_id . ':' . sanitize_key( (string) $props['step_id'] );
	}

	return sanitize_key( $event ) . ':' . $campaign_id;
}

/**
 * Whether event already exists in session.
 *
 * @param array<int, array<string, mixed>> $events Queued events.
 * @param string                           $key    Dedupe key.
 * @return bool
 */
function wi_usage_insights_session_has_key( array $events, $key ) {
	foreach ( $events as $row ) {
		if ( isset( $row['dedupe_key'] ) && $key === $row['dedupe_key'] ) {
			return true;
		}
	}

	return false;
}

/**
 * Increment lifetime webinar counter on create.
 *
 * @return int
 */
function wi_usage_insights_bump_webinar_sequence() {
	$count = (int) get_option( 'wi_usage_insights_webinar_count', 0 );
	++$count;
	update_option( 'wi_usage_insights_webinar_count', $count, false );

	return $count;
}

/**
 * Schedule or reset sliding idle flush.
 *
 * @param int $user_id User ID.
 */
function wi_usage_insights_session_schedule_idle( $user_id ) {
	$user_id = absint( $user_id );
	if ( $user_id < 1 ) {
		return;
	}

	$timestamp = wp_next_scheduled( 'wi_usage_insights_flush_session', array( $user_id ) );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'wi_usage_insights_flush_session', array( $user_id ) );
	}

	wp_schedule_single_event(
		time() + wi_usage_insights_session_idle_seconds(),
		'wi_usage_insights_flush_session',
		array( $user_id )
	);
}

/**
 * Highest builder signal from queued events.
 *
 * @param array<int, array<string, mixed>> $events Events.
 * @return string
 */
function wi_usage_insights_session_highest_signal( array $events ) {
	$signal = 'weak';
	foreach ( $events as $row ) {
		$type = isset( $row['type'] ) ? (string) $row['type'] : '';
		if ( in_array( $type, array( 'live_started', 'evergreen_activated' ), true ) ) {
			return 'launched';
		}
		if ( 'webinar_created' === $type ) {
			$signal = 'strong';
		}
	}

	return $signal;
}

/**
 * Whether session warrants a help offer.
 *
 * @param array<int, array<string, mixed>> $events Events.
 * @return bool
 */
function wi_usage_insights_session_needs_help( array $events ) {
	$filtered = apply_filters( 'wi_usage_insights_needs_help', null, $events );
	if ( null !== $filtered ) {
		return (bool) $filtered;
	}

	$types = array();
	foreach ( $events as $row ) {
		if ( ! empty( $row['type'] ) ) {
			$types[] = (string) $row['type'];
		}
	}

	if ( in_array( 'live_started', $types, true )
		|| in_array( 'evergreen_activated', $types, true )
		|| in_array( 'checklist_completed', $types, true ) ) {
		return false;
	}

	return ! empty( $types );
}

/**
 * Resolve flush reason from terminal event.
 *
 * @param string $event Event type.
 * @return string
 */
function wi_usage_insights_session_flush_reason_for_event( $event ) {
	if ( in_array( $event, array( 'live_started', 'evergreen_activated' ), true ) ) {
		return 'terminal_launched';
	}
	if ( 'checklist_completed' === $event ) {
		return 'checklist_completed';
	}

	return 'idle_timeout';
}

/**
 * POST session summary payload to Groundhogg.
 *
 * @param int                  $user_id      User ID.
 * @param array<string, mixed> $session      Session data.
 * @param string               $flush_reason Flush reason.
 */
function wi_usage_insights_session_flush( $user_id, array $session, $flush_reason = 'idle_timeout' ) {
	if ( ! function_exists( 'wi_usage_insights_is_enabled' ) || ! wi_usage_insights_is_enabled() ) {
		wi_usage_insights_session_clear( $user_id );
		return;
	}

	$events = isset( $session['events'] ) && is_array( $session['events'] ) ? $session['events'] : array();
	if ( empty( $events ) ) {
		wi_usage_insights_session_clear( $user_id );
		return;
	}

	$url = function_exists( 'wi_usage_insights_webhook_url' ) ? wi_usage_insights_webhook_url() : '';
	if ( '' === $url ) {
		return;
	}

	$campaign_ids = array();
	foreach ( $events as $row ) {
		if ( ! empty( $row['campaign_id'] ) ) {
			$campaign_ids[] = absint( $row['campaign_id'] );
		}
	}
	$campaign_ids = array_values( array_unique( array_filter( $campaign_ids ) ) );

	$checklist = array();
	if ( ! empty( $session['checklist_snapshots'] ) && is_array( $session['checklist_snapshots'] ) ) {
		$primary_id = ! empty( $campaign_ids ) ? (int) end( $campaign_ids ) : 0;
		if ( $primary_id > 0 && isset( $session['checklist_snapshots'][ $primary_id ] ) ) {
			$checklist = $session['checklist_snapshots'][ $primary_id ];
		}
	}

	$started_at = isset( $session['started_at'] ) ? (string) $session['started_at'] : gmdate( 'c' );
	$ended_at   = gmdate( 'c' );

	$payload_events = array();
	foreach ( $events as $row ) {
		$payload_events[] = array(
			'type'             => isset( $row['type'] ) ? (string) $row['type'] : '',
			'at'               => isset( $row['at'] ) ? (string) $row['at'] : '',
			'context'          => isset( $row['context'] ) ? (string) $row['context'] : '',
			'campaign_id'      => isset( $row['campaign_id'] ) ? absint( $row['campaign_id'] ) : 0,
			'webinar_sequence' => isset( $row['webinar_sequence'] ) ? absint( $row['webinar_sequence'] ) : 0,
			'step_id'          => isset( $row['step_id'] ) ? (string) $row['step_id'] : '',
			'step_number'      => isset( $row['step_number'] ) ? absint( $row['step_number'] ) : 0,
		);
	}

	$needs_help     = wi_usage_insights_session_needs_help( $events );
	$highest_signal = wi_usage_insights_session_highest_signal( $events );
	$done_steps     = isset( $checklist['done_step_numbers'] ) ? $checklist['done_step_numbers'] : array();
	$missing_steps  = isset( $checklist['missing_step_numbers'] ) ? $checklist['missing_step_numbers'] : array();

	$primary_campaign_id = 0;
	if ( ! empty( $checklist['campaign_id'] ) ) {
		$primary_campaign_id = absint( $checklist['campaign_id'] );
	} elseif ( ! empty( $campaign_ids ) ) {
		$primary_campaign_id = (int) end( $campaign_ids );
	}

	$preflight_score = '';
	if ( isset( $checklist['preflight_score'] ) && null !== $checklist['preflight_score'] ) {
		$preflight_score = absint( $checklist['preflight_score'] );
	}

	$payload = array(
		'email'                   => sanitize_email( get_option( 'admin_email' ) ),
		'wi_event_type'           => 'session_summary',
		'wi_last_event'          => sanitize_key( $flush_reason ),
		'wi_last_activity_at'    => $ended_at,
		'wi_session_started_at'  => $started_at,
		'wi_site_url'            => home_url(),
		'wi_plugin_version'      => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '',
		'wi_license_plan'        => function_exists( 'wi_usage_insights_license_plan' ) ? wi_usage_insights_license_plan() : 'free',
		'wi_webinar_sequence'    => (int) get_option( 'wi_usage_insights_webinar_count', 0 ),
		'wi_highest_signal'      => $highest_signal,
		'wi_needs_help'           => $needs_help ? 1 : 0,
		'wi_done_steps'           => implode( ',', array_map( 'strval', (array) $done_steps ) ),
		'wi_missing_steps'        => implode( ',', array_map( 'strval', (array) $missing_steps ) ),
		'wi_checklist_complete'   => ! empty( $checklist['is_complete'] ) ? 1 : 0,
		// Kanon Help-Mail: {wi_site_url}/wp-admin/admin.php?page=webinarignition-dashboard&id={wi_campaign_id}
		'wi_campaign_id'          => $primary_campaign_id,
		'wi_preflight_score'      => $preflight_score,
		'events'                  => $payload_events,
		'campaigns_in_session'    => $campaign_ids,
		'checklist'               => $checklist,
	);

	if ( $primary_campaign_id > 0 && function_exists( 'wi_usage_insights_campaign_profile' ) ) {
		$payload = array_merge( $payload, wi_usage_insights_campaign_profile( $primary_campaign_id ) );
	}

	// Etappe 10: derselbe Kanal wie in wi-usage-insights.php, damit auch der Session-Summary
	// (der eigentliche Kauf-/Nutzungsbeleg) sagt, ueber welchen Weg der Gastgeber kam.
	$wi_channel = function_exists( 'wi_usage_insights_channel' )
		? wi_usage_insights_channel()
		: sanitize_key( (string) get_option( 'wi_mcp_channel', '' ) );
	if ( '' !== $wi_channel ) {
		$payload['wi_channel'] = $wi_channel;
	}

	wp_remote_post(
		$url,
		array(
			'timeout'  => 3,
			'blocking' => false,
			'headers'  => array( 'Content-Type' => 'application/json' ),
			'body'     => wp_json_encode( $payload ),
		)
	);

	wi_usage_insights_session_clear( $user_id );
}

/**
 * Cron: flush session after idle timeout.
 *
 * @param int $user_id User ID.
 */
function wi_usage_insights_flush_session_cron( $user_id ) {
	$user_id = absint( $user_id );
	if ( $user_id < 1 ) {
		return;
	}

	$session = wi_usage_insights_session_load( $user_id );
	if ( empty( $session['events'] ) ) {
		wi_usage_insights_session_clear( $user_id );
		return;
	}

	wi_usage_insights_session_flush( $user_id, $session, 'idle_timeout' );
}

add_action( 'wi_usage_insights_flush_session', 'wi_usage_insights_flush_session_cron', 10, 1 );

/**
 * Queue an insight event into the current admin session.
 *
 * @param string               $event Event type.
 * @param array<string, mixed> $props Optional props.
 */
function wi_usage_insights_queue_event( $event, array $props = array() ) {
	if ( ! wi_usage_insights_session_batch_enabled() ) {
		if ( function_exists( 'wi_usage_insights_send_immediate' ) ) {
			wi_usage_insights_send_immediate( $event, $props );
		}
		return;
	}

	if ( ! function_exists( 'wi_usage_insights_is_enabled' ) || ! wi_usage_insights_is_enabled() ) {
		return;
	}

	$user_id = get_current_user_id();
	if ( $user_id < 1 ) {
		return;
	}

	if ( 'webinar_created' === $event ) {
		$props['webinar_sequence'] = wi_usage_insights_bump_webinar_sequence();
	}

	$dedupe_key = wi_usage_insights_session_dedupe_key( $event, $props );
	$session    = wi_usage_insights_session_load( $user_id );
	$events     = isset( $session['events'] ) && is_array( $session['events'] ) ? $session['events'] : array();

	if ( wi_usage_insights_session_has_key( $events, $dedupe_key ) ) {
		return;
	}

	if ( empty( $session['started_at'] ) ) {
		$session['started_at'] = gmdate( 'c' );
	}

	$row = array(
		'type'             => sanitize_key( $event ),
		'at'               => gmdate( 'c' ),
		'dedupe_key'       => $dedupe_key,
		'context'          => isset( $props['context'] ) ? sanitize_key( (string) $props['context'] ) : '',
		'campaign_id'      => isset( $props['campaign_id'] ) ? absint( $props['campaign_id'] ) : 0,
		'webinar_sequence' => isset( $props['webinar_sequence'] ) ? absint( $props['webinar_sequence'] ) : 0,
		'step_id'          => isset( $props['step_id'] ) ? sanitize_key( (string) $props['step_id'] ) : '',
		'step_number'      => isset( $props['step_number'] ) ? absint( $props['step_number'] ) : 0,
	);

	if ( 0 === $row['step_number'] && '' !== $row['step_id'] ) {
		$row['step_number'] = wi_usage_insights_checklist_step_number( $row['step_id'] );
	}

	$events[]          = $row;
	$session['events'] = $events;

	$campaign_id = $row['campaign_id'];
	if ( $campaign_id > 0 && in_array( $event, array( 'checklist_step_done', 'checklist_completed', 'webinar_created' ), true ) ) {
		if ( ! isset( $session['checklist_snapshots'] ) || ! is_array( $session['checklist_snapshots'] ) ) {
			$session['checklist_snapshots'] = array();
		}
		$session['checklist_snapshots'][ $campaign_id ] = wi_usage_insights_checklist_snapshot( $campaign_id );
	}

	wi_usage_insights_session_save( $user_id, $session );

	if ( in_array( $event, wi_usage_insights_early_flush_events(), true ) ) {
		wi_usage_insights_session_flush( $user_id, $session, wi_usage_insights_session_flush_reason_for_event( $event ) );
		return;
	}

	wi_usage_insights_session_schedule_idle( $user_id );
}
